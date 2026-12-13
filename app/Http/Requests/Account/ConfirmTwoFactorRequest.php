<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^\s*\d{3}\s?\d{3}\s*$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => __('Enter the 6-digit code from your authenticator app.')];
    }
}
