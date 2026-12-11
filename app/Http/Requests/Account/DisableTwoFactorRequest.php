<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class DisableTwoFactorRequest extends FormRequest
{
    /** Users whose role requires 2FA cannot turn it off. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && ! $user->requiresTwoFactor();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'current_password']];
    }
}
