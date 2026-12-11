<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * TOTP two-factor authentication (Module 1). Secrets and recovery codes are
 * stored encrypted (model casts). A code cannot be used twice (replay guard).
 */
final class TwoFactorService
{
    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly AuthAuditService $audit,
    ) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('app.name'), $user->email ?? $user->login_id, $secret);
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($this->otpauthUrl($user, $secret));
    }

    /**
     * Confirm setup with a code from the app, then store the secret and recovery codes.
     *
     * @return list<string> the plain recovery codes (show once)
     *
     * @throws ValidationException
     */
    public function enable(User $user, string $secret, string $code): array
    {
        if (! $this->verifyTotp($user, $secret, $code)) {
            throw ValidationException::withMessages(['code' => 'The code is invalid. Check the time on your phone and try again.']);
        }

        $codes = $this->makeRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->audit->record('two_factor_enabled', 'Two-factor authentication enabled', $user);

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->audit->record('two_factor_disabled', 'Two-factor authentication disabled', $user);
    }

    /** Verify a TOTP code or consume a recovery code at login. */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        $code = trim($code);

        if (preg_match('/^\d{6}$/', $code) === 1) {
            return $this->verifyTotp($user, (string) $user->two_factor_secret, $code);
        }

        return $this->consumeRecoveryCode($user, $code);
    }

    private function verifyTotp(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $key = 'two-factor:last-step:'.$user->getKey();
        // Passing an int (0 when unused) makes google2fa return the matched time
        // step instead of `true`, so it can be stored and never accepted again.
        $lastStep = (int) Cache::get($key, 0);

        try {
            $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep);
        } catch (Throwable) {
            return false;
        }

        if (! is_int($step)) {
            return false;
        }

        Cache::put($key, $step, now()->addMinutes(5));

        return true;
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $stored) {
            if (hash_equals($stored, Str::upper($code))) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $this->audit->record('recovery_code_used', 'Two-factor recovery code used', $user);

                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function makeRecoveryCodes(): array
    {
        $count = (int) config('erp.security.recovery_codes', 8);

        return array_map(
            fn (): string => Str::upper(Str::random(5).'-'.Str::random(5)),
            range(1, max(1, $count)),
        );
    }
}
