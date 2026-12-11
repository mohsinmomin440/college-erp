<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Default password for factory users (meets the password policy). */
    public const PASSWORD = 'Secret@12345';

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'login_id' => 'U'.Str::upper(Str::random(10)),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'status' => UserStatus::Active,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => ['email_verified_at' => null]);
    }

    public function invited(): static
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Invited,
            'email_verified_at' => null,
            'password' => Hash::make(Str::random(40)),
            'invited_at' => now(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => UserStatus::Inactive]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => UserStatus::Suspended]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (): array => ['must_change_password' => true]);
    }

    public function withTwoFactor(?string $secret = null): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => $secret ?? (new Google2FA)->generateSecretKey(),
            'two_factor_recovery_codes' => ['RECOVERY-CODE-1', 'RECOVERY-CODE-2'],
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /** Assign a role after creation (roles must be seeded). Privileged roles also get 2FA. */
    public function role(RoleName $role): static
    {
        $factory = $role->requiresTwoFactor() ? $this->withTwoFactor() : $this;

        return $factory->afterCreating(fn (User $user) => $user->assignRole($role->value));
    }
}
