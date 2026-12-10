<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class LostWaxLayerControlReportRevisionPermissionSeeder extends Seeder
{
    /**
     * Explicit Admin PPIC user emails authorized to revise Layer Control Reports.
     *
     * @var array<int, string>
     */
    protected array $designatedAdminPpicEmails = [
        'adminppicpf@peroniks.com',
    ];

    /**
     * Seed the dedicated revision permission without granting it broadly to
     * admin, ppic, access_execution, spv, or qc roles.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => LayerControlReportService::PERMISSION_REVISE_REPORT,
            'guard_name' => 'web',
        ]);

        foreach ($this->designatedAdminPpicEmails as $email) {
            $user = User::where('email', $email)->first();
            if ($user && ! $user->hasPermissionTo($permission)) {
                $user->givePermissionTo($permission);
            }
        }
    }
}
