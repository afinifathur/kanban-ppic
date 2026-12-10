<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\LostWax\LostWaxCastingResultService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class LostWaxCastingResultCorrectionPermissionSeeder extends Seeder
{
    /**
     * Designated Admin PPIC / PPIC user emails explicitly authorized to perform Casting Result corrections.
     *
     * @var array<int, string>
     */
    protected array $designatedPpicEmails = [
        'adminppicpf@peroniks.com',
    ];

    /**
     * Seed the dedicated Casting Result correction permission without granting it broadly
     * to the admin role, ppic role, access_planning, access_execution, or other roles.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT,
            'guard_name' => 'web',
        ]);

        // Grant ONLY to explicitly designated Admin PPIC / PPIC users (never to entire 'admin' or 'ppic' roles)
        foreach ($this->designatedPpicEmails as $email) {
            $user = User::where('email', $email)->first();
            if ($user && ! $user->hasPermissionTo($permission)) {
                $user->givePermissionTo($permission);
            }
        }
    }
}
