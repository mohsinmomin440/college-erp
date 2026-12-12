<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Signed public verification tokens for results, certificates and hall tickets.
 * Format: "{ulid}.{hmac}" where hmac is the first 32 hex chars of
 * HMAC-SHA256("{purpose}|{ulid}", app.key).
 */
final class VerificationToken
{
    public const PURPOSE_RESULT = 'result';

    public const PURPOSE_CERTIFICATE = 'certificate';

    public const PURPOSE_HALL_TICKET = 'hall_ticket';

    /** @var list<string> */
    private const PURPOSES = [
        self::PURPOSE_RESULT,
        self::PURPOSE_CERTIFICATE,
        self::PURPOSE_HALL_TICKET,
    ];

    public static function make(string $purpose, string $ulid): string
    {
        return $ulid.'.'.self::sign($purpose, $ulid);
    }

    public static function verify(string $purpose, string $token): ?string
    {
        if (! in_array($purpose, self::PURPOSES, true)) {
            return null;
        }

        $parts = explode('.', $token);

        if (count($parts) !== 2) {
            return null;
        }

        [$ulid, $hmac] = $parts;

        if (! Str::isUlid($ulid) || preg_match('/^[0-9a-f]{32}$/', $hmac) !== 1) {
            return null;
        }

        if (! hash_equals(self::sign($purpose, $ulid), $hmac)) {
            return null;
        }

        return $ulid;
    }

    public static function url(string $purpose, string $ulid): string
    {
        $route = match ($purpose) {
            self::PURPOSE_RESULT => 'verify.result',
            self::PURPOSE_CERTIFICATE => 'verify.certificate',
            self::PURPOSE_HALL_TICKET => 'verify.hall-ticket',
            default => throw new \InvalidArgumentException('Unsupported verification token purpose.'),
        };

        return route($route, ['token' => self::make($purpose, $ulid)]);
    }

    private static function sign(string $purpose, string $ulid): string
    {
        return substr(hash_hmac('sha256', $purpose.'|'.$ulid, (string) config('app.key')), 0, 32);
    }
}
