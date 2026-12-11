<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Auth\PasswordService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Roadmap 5.1: the first Super Admin. 2FA is enforced at first login. */
final class CreateSuperAdmin extends Command
{
    protected $signature = 'erp:create-super-admin
        {--name= : Full name}
        {--email= : Email (also the login ID)}
        {--password= : Password (prompted when omitted; avoid passing it on shared machines)}';

    protected $description = 'Create a Super Admin account';

    public function handle(PasswordService $passwords): int
    {
        if (Role::query()->where('name', RoleName::SuperAdmin->value)->doesntExist()) {
            $this->call('db:seed', ['--class' => RolePermissionSeeder::class, '--force' => true]);
        }

        $interactive = $this->input->isInteractive();

        $data = [
            'name' => (string) ($this->option('name') ?? ($interactive ? text('Full name', required: true) : '')),
            'email' => mb_strtolower((string) ($this->option('email') ?? ($interactive ? text('Email', required: true) : ''))),
            'password' => (string) ($this->option('password') ?? ($interactive ? password('Password (min 10, mixed case, number, symbol)', required: true) : '')),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email'), Rule::unique('users', 'login_id')],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($data, $passwords): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'login_id' => $data['email'],
                'password' => $data['password'],
                'status' => UserStatus::Active,
                'must_change_password' => false,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(RoleName::SuperAdmin->value);
            $passwords->remember($user);

            return $user;
        });

        activity('audit')->performedOn($user)->event('super_admin_created')->log('Super Admin created from the console');

        $this->components->info("Super Admin {$user->email} created. Two-factor setup is required at first login.");

        return self::SUCCESS;
    }
}
