<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Give existing installs the timetable generator permissions.
 *
 * The seeder runs once, at install, so a school that is already running never
 * receives a permission added to it later. Each permission is created only
 * when missing and granted to the roles the seeder grants it to, so a
 * school's own role changes are kept.
 */
return new class extends Migration
{
    /**
     * The roles that receive each permission, as the seeder lists them.
     *
     * @var array<string, list<string>>
     */
    private array $grants = [
        'generate timetable' => ['admin'],
        'manage timetable rules' => ['admin'],
    ];

    public function up(): void
    {
        foreach ($this->grants as $name => $roleNames) {
            if (Permission::query()->where('name', $name)->where('guard_name', 'web')->exists()) {
                continue;
            }

            $permission = Permission::findOrCreate($name, 'web');

            $roleIds = DB::table('roles')
                ->whereIn('name', [...$roleNames, 'platform-admin'])
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permission->id,
                    'role_id' => $roleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Keep the permissions. A fresh install gets the same ones from the
     * seeder, so taking them away would close those screens there too.
     */
    public function down(): void {}
};
