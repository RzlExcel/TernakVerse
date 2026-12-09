<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DynamicRbacSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissionService = app(PermissionService::class);
        $catalog = $permissionService->getDefaultCatalog();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS chk_users_role;');
        }

        // 1. Seed all 43 permissions across 11 modules from the dynamic catalog
        foreach ($catalog as $permData) {
            Permission::updateOrCreate(
                ['slug' => $permData['slug']],
                [
                    'name' => $permData['name'],
                    'module' => $permData['module'],
                    'description' => $permData['description'],
                ]
            );
        }

        // 2. Seed the 3 canonical system roles (superadmin, admin, staff)
        $superAdminRole = Role::updateOrCreate(
            ['slug' => 'superadmin'],
            [
                'name' => 'Super Administrator',
                'description' => 'Akses penuh ke seluruh modul sistem, konfigurasi, dan manajemen RBAC',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $adminRole = Role::updateOrCreate(
            ['slug' => 'admin'],
            [
                'name' => 'Admin Dinas',
                'description' => 'Akses operasional penuh dinas teknis (populasi, produksi, penyakit, WebGIS, EWS, laporan)',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $staffRole = Role::updateOrCreate(
            ['slug' => 'staff'],
            [
                'name' => 'Staff Dinas (Read-Only)',
                'description' => 'Akses pemantauan data read-only, analitik peta, dan ekspor laporan resmi',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        // 3. Assign all 43 catalog permissions to Super Admin
        $allPermissionIds = Permission::pluck('id')->all();
        $superAdminRole->permissions()->sync($allPermissionIds);

        // 4. Assign 32 operational permissions to Admin Dinas (excluding users.*, rbac.*, audit.*)
        $operationalSlugs = $permissionService->getOperationalAdminDefaultSlugs();
        $adminPermissionIds = Permission::whereIn('slug', $operationalSlugs)->pluck('id')->all();
        $adminRole->permissions()->sync($adminPermissionIds);

        // 5. Assign 12 read-only & report export permissions to Staff Dinas
        $staffSlugs = [
            'dashboard.view',
            'dashboard.analytics',
            'population.view',
            'production.view',
            'disease.view',
            'webgis.view',
            'ews.view',
            'reports.view',
            'reports.export_pdf',
            'reports.export_excel',
            'reports.export_kugi',
            'reports.export_iso_xml',
        ];
        $staffPermissionIds = Permission::whereIn('slug', $staffSlugs)->pluck('id')->all();
        $staffRole->permissions()->sync($staffPermissionIds);

        // 6. Clean up obsolete/legacy role rows when no users reference them
        $obsoleteSlugs = ['operator', 'auditor', 'admin_dinas', 'stakeholder'];
        foreach ($obsoleteSlugs as $obsoleteSlug) {
            $obsoleteRole = Role::where('slug', $obsoleteSlug)->first();
            if (! $obsoleteRole) {
                continue;
            }

            $hasDirectUsers = Schema::hasTable('users') && User::where('role', $obsoleteSlug)->exists();
            $hasPivotUsers = Schema::hasTable('user_roles') && DB::table('user_roles')->where('role_id', $obsoleteRole->id)->exists();

            if (! $hasDirectUsers && ! $hasPivotUsers) {
                $obsoleteRole->permissions()->detach();
                $obsoleteRole->delete();
            }
        }

        // Clear RBAC caches
        $permissionService->clearPermissionCache();
    }
}
