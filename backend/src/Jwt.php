<?php
declare(strict_types=1);
namespace App;

/** Minimal HS256 JWT. Algorithm is pinned (no "alg" negotiation) and signatures compared in constant time. */
final class Jwt
{
    private static function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    private static function unb64(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/'), true); }

    private static function secret(): string
    {
        $s = Env::get('JWT_SECRET', '');
        if (strlen($s) < 32) throw new \RuntimeException('JWT_SECRET must be set to at least 32 characters');
        return $s;
    }

    public static function encode(array $claims): string
    {
        $h = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $p = self::b64(json_encode($claims));
        return "$h.$p." . self::b64(hash_hmac('sha256', "$h.$p", self::secret(), true));
    }

    public static function decode(string $token): array
    {
        $fail = new ApiException(401, 'Invalid or expired token');
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw $fail;
        [$h, $p, $sig] = $parts;
        $header = json_decode(self::unb64($h), true);
        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') throw $fail;
        $expected = self::b64(hash_hmac('sha256', "$h.$p", self::secret(), true));
        if (!hash_equals($expected, $sig)) throw $fail;
        $claims = json_decode(self::unb64($p), true);
        if (!is_array($claims) || (int) ($claims['exp'] ?? 0) < time()) throw $fail;
        return $claims;
    }
}
