<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SpvGudangJadiCrateControlVisibilitySeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'access_crate_control_report_view',
            'guard_name' => 'web',
        ]);

        $user = User::where('email', 'spvgdfl@peroniks.com')->first();

        if ($user && ! $user->hasDirectPermission($permission->name)) {
            $user->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
