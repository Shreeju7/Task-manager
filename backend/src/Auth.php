<?php
declare(strict_types=1);
namespace App;

final class Auth
{
    private static ?array $user = null;

    /** Authenticated user (401 if missing/invalid). Re-read from DB so deleted users / role changes take effect immediately. */
    public static function user(): array
    {
        if (self::$user !== null) return self::$user;
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) throw new ApiException(401, 'Authentication required');
        $claims = Jwt::decode($m[1]);
        $st = Db::pdo()->prepare('SELECT u.id, u.name, u.email, r.name AS role
                                  FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $st->execute([(int) ($claims['sub'] ?? 0)]);
        $row = $st->fetch();
        if (!$row) throw new ApiException(401, 'Account no longer exists');
        $row['id'] = (int) $row['id'];
        return self::$user = $row;
    }

    public static function admin(): array
    {
        $u = self::user();
        if ($u['role'] !== 'admin') throw new ApiException(403, 'Admin access required');
        return $u;
    }
}
