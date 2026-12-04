<?php
declare(strict_types=1);
namespace App\Controllers;

use App\{ApiException, Auth, Db, Env, Http, Jwt};

final class AuthController
{
    private const COOKIE = 'refresh_token';

    public static function register(): never
    {
        $in = Http::body();
        $errors = [];
        $name = is_string($in['name'] ?? null) ? trim($in['name']) : '';
        $email = is_string($in['email'] ?? null) ? strtolower(trim($in['email'])) : '';
        $password = $in['password'] ?? '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Name must be 2–100 characters';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors['email'] = 'Enter a valid email address';
        // bcrypt silently truncates at 72 bytes, so cap there instead of letting users believe more is used
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72
            || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be 8–72 characters and include a letter and a number';
        }
        if ($errors) throw new ApiException(422, 'Validation failed', $errors);

        $pdo = Db::pdo();
        try {
            // Self-registration can only ever create a plain "user"; admins are created via bin/create_admin.php
            $pdo->prepare("INSERT INTO users (name, email, password_hash, role_id)
                           VALUES (?, ?, ?, (SELECT id FROM roles WHERE name = 'user'))")
                ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') throw new ApiException(409, 'That email is already registered', ['email' => 'Already registered']);
            throw $e;
        }
        self::issueSession((int) $pdo->lastInsertId(), 201);
    }

    public static function login(): never
    {
        $in = Http::body();
        $email = is_string($in['email'] ?? null) ? strtolower(trim($in['email'])) : '';
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        if ($email === '' || $password === '') throw new ApiException(422, 'Email and password are required');

        $st = Db::pdo()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();
        if (!$row) {
            password_hash($password, PASSWORD_DEFAULT);   // equalise timing so response time does not reveal unknown emails
            throw new ApiException(401, 'Invalid email or password');
        }
        if (!password_verify($password, $row['password_hash'])) throw new ApiException(401, 'Invalid email or password');

        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            Db::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        self::issueSession((int) $row['id']);
    }

    /** Rotates the refresh token (cookie) and returns a fresh short-lived access token. */
    public static function refresh(): never
    {
        $raw = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($raw) || $raw === '') throw new ApiException(401, 'No session');
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT id, user_id, expires_at, revoked_at FROM refresh_tokens WHERE token_hash = ?');
        $st->execute([hash('sha256', $raw)]);
        $tok = $st->fetch();
        if (!$tok) { self::clearCookie(); throw new ApiException(401, 'Session not found'); }
        if ($tok['revoked_at'] !== null) {
            // A rotated-out token is being replayed: assume theft and kill every session of that user
            $pdo->prepare('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND revoked_at IS NULL')->execute([$tok['user_id']]);
            self::clearCookie();
            throw new ApiException(401, 'Session revoked');
        }
        if (strtotime($tok['expires_at'] . ' UTC') < time()) { self::clearCookie(); throw new ApiException(401, 'Session expired'); }
        $pdo->prepare('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$tok['id']]);
        self::issueSession((int) $tok['user_id']);
    }

    public static function logout(): never
    {
        $raw = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($raw) && $raw !== '') {
            Db::pdo()->prepare('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = ? AND revoked_at IS NULL')
                ->execute([hash('sha256', $raw)]);
        }
        self::clearCookie();
        Http::noContent();
    }

    public static function me(): never
    {
        Http::json(['user' => Auth::user()]);
    }

    private static function issueSession(int $userId, int $status = 200): never
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT u.id, u.name, u.email, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $st->execute([$userId]);
        $user = $st->fetch();
        $user['id'] = (int) $user['id'];

        $accessTtl = (int) Env::get('ACCESS_TTL', '900');
        $refreshTtl = (int) Env::get('REFRESH_TTL', '604800');
        $access = Jwt::encode(['sub' => $userId, 'role' => $user['role'], 'iat' => time(), 'exp' => time() + $accessTtl]);

        $refresh = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO refresh_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
            ->execute([$userId, hash('sha256', $refresh), gmdate('Y-m-d H:i:s', time() + $refreshTtl)]);

        setcookie(self::COOKIE, $refresh, self::cookieOptions(time() + $refreshTtl));
        Http::json(['user' => $user, 'access_token' => $access, 'expires_in' => $accessTtl], $status);
    }

    private static function clearCookie(): void
    {
        setcookie(self::COOKIE, '', self::cookieOptions(time() - 3600));
    }

    private static function cookieOptions(int $expires): array
    {
        return [
            'expires'  => $expires,
            'path'     => '/api/auth',          // only sent to auth endpoints
            'secure'   => Env::get('COOKIE_SECURE', '0') === '1',
            'httponly' => true,                  // invisible to JavaScript (XSS cannot steal it)
            'samesite' => 'Strict',              // not sent on cross-site requests (CSRF)
        ];
    }
}
