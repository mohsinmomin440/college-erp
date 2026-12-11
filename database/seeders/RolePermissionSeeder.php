<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Authorization\PermissionMatrix;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent (roadmap 5.4): firstOrCreate + syncPermissions. Safe to run on
 * every deploy; custom roles created in the UI are left untouched.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (PermissionMatrix::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (PermissionMatrix::roles() as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions);
        }

        $registrar->forgetCachedPermissions();
    }
}
