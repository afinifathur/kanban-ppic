<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Isolate masterdata_kpi connection to in-memory SQLite during tests so sync queue jobs
        // never connect to or mutate a real MySQL masterdata_kpi database.
        if (config('database.connections.masterdata_kpi.driver') !== 'sqlite') {
            config([
                'database.connections.masterdata_kpi' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                ],
            ]);

            \Illuminate\Support\Facades\Schema::connection('masterdata_kpi')->create('md_heat_numbers', function ($table) {
                $table->id();
                $table->string('traveler_number', 60)->nullable()->unique();
                $table->string('kode_produksi', 50)->nullable();
                $table->date('heat_date')->nullable();
                $table->string('item_code', 50)->nullable();
                $table->string('item_name', 200)->nullable();
                $table->string('heat_number', 50);
                $table->integer('cor_qty')->default(0);
                $table->string('size', 20)->nullable();
                $table->string('customer', 50)->nullable();
                $table->string('line', 20)->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();
                $table->index('heat_number');
                $table->index('item_code');
            });
        }

        $testClass = static::class;
        // Bypass gates/permissions in tests, except for RBAC/Scope security tests
        \Illuminate\Support\Facades\Gate::before(function ($user, $ability) use ($testClass) {
            if (str_contains($testClass, 'RbacScope') || str_contains($testClass, 'SalesVisibility') || str_contains($testClass, 'SpvGudangJadi') || str_contains($testClass, 'Auditor')) {
                return null;
            }

            return true;
        });

        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            // Clear cached permissions
            $this->app[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

            try {
                if (\Schema::hasTable('permissions')) {
                    \Spatie\Permission\Models\Permission::findOrCreate('access_planning');
                    \Spatie\Permission\Models\Permission::findOrCreate('access_execution');
                    \Spatie\Permission\Models\Permission::findOrCreate('access_production_visibility');
                    \Spatie\Permission\Models\Permission::findOrCreate('access_all_sand_casting_kanban');
                    \Spatie\Permission\Models\Permission::findOrCreate('access_auditor_visibility');
                }
                if (\Schema::hasTable('roles')) {
                    \Spatie\Permission\Models\Role::findOrCreate('admin');
                    \Spatie\Permission\Models\Role::findOrCreate('ppic');
                    \Spatie\Permission\Models\Role::findOrCreate('spv');
                    \Spatie\Permission\Models\Role::findOrCreate('auditor');
                }
            } catch (\Exception $e) {
                // Ignore errors if DB is not ready/migrated yet
            }
        }
    }
}
