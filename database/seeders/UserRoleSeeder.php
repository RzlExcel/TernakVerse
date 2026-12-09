<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UserRoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Mengisi 4 akun kanonik RBAC WebGIS Banyumas (1 Super Admin, 1 Admin Dinas, 2 Staff Dinas).
     */
    public function run(): void
    {
        // 1. Pastikan kolom role dan preferences ada pada tabel users jika belum
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function ($table): void {
                $table->string('role', 30)->default('staff');
            });
        }

        if (! Schema::hasColumn('users', 'preferences')) {
            Schema::table('users', function ($table): void {
                $table->json('preferences')->nullable();
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS chk_users_role;');
        }

        // 2. Hapus seluruh akun dummy/legacy beserta relasi FK sebelum sinkronisasi akun kanonik
        $canonicalEmails = [
            'superadmin@banyumaskab.go.id',
            'faiz.admin@banyumaskab.go.id',
            'kusbiono.staff@banyumaskab.go.id',
            'utami.staff@banyumaskab.go.id',
        ];

        $legacyEmails = [
            'admin@banyumaskab.go.id',
            'admin.diskanak@banyumaskab.go.id',
            'drh.sulistyo@banyumaskab.go.id',
            'dinas@banyumaskab.go.id',
            'petugas@banyumaskab.go.id',
        ];

        $legacyUsers = User::query()
            ->whereNotIn('email', $canonicalEmails)
            ->where(function ($query) use ($legacyEmails): void {
                $query->whereIn('email', $legacyEmails)
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%@example.%'])
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%.test']);
            })
            ->get();
        foreach ($legacyUsers as $legacyUser) {
            $nullableRefs = [
                ['audit_logs', 'user_id'],
                ['system_settings', 'updated_by'],
                ['thematic_intervals', 'updated_by'],
                ['system_backups', 'created_by'],
                ['ip_access_rules', 'created_by'],
                ['chatbot_conversations', 'user_id'],
            ];

            foreach ($nullableRefs as [$table, $column]) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    DB::table($table)->where($column, $legacyUser->id)->update([$column => null]);
                }
            }

            foreach (['user_roles', 'sessions', 'passkeys'] as $pivotTable) {
                if (Schema::hasTable($pivotTable) && Schema::hasColumn($pivotTable, 'user_id')) {
                    DB::table($pivotTable)->where('user_id', $legacyUser->id)->delete();
                }
            }

            $legacyUser->delete();
        }

        // 3. Seed tepat 4 akun kanonik final
        $superAdminPassword = $this->resolveSeedPassword('SEED_SUPERADMIN_PASSWORD', 'superadmin@banyumaskab.go.id');
        $adminPassword = $this->resolveSeedPassword('SEED_ADMIN_PASSWORD', 'faiz.admin@banyumaskab.go.id');
        $staffKusbionoPassword = $this->resolveSeedPassword('SEED_STAFF_KUSBIONO_PASSWORD', 'kusbiono.staff@banyumaskab.go.id');
        $staffUtamiPassword = $this->resolveSeedPassword('SEED_STAFF_UTAMI_PASSWORD', 'utami.staff@banyumaskab.go.id');

        $userSuperAdmin = User::updateOrCreate(
            ['email' => 'superadmin@banyumaskab.go.id'],
            [
                'nama' => 'Super Admin',
                'password' => Hash::make($superAdminPassword),
                'nip_pegawai' => '198901012015021001',
                'nomor_telepon' => '081234567890',
                'aktif' => true,
                'role' => 'superadmin',
                'email_verified_at' => now(),
            ]
        );

        $userAdmin = User::updateOrCreate(
            ['email' => 'faiz.admin@banyumaskab.go.id'],
            [
                'nama' => 'Faiz Pratama',
                'password' => Hash::make($adminPassword),
                'nip_pegawai' => '199205142019031004',
                'nomor_telepon' => '081234567891',
                'aktif' => true,
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        $userStaffKusbiono = User::updateOrCreate(
            ['email' => 'kusbiono.staff@banyumaskab.go.id'],
            [
                'nama' => 'Kusbiono Jumadi Rahman',
                'password' => Hash::make($staffKusbionoPassword),
                'nip_pegawai' => '197805052010011021',
                'nomor_telepon' => '081122334455',
                'aktif' => true,
                'role' => 'staff',
                'email_verified_at' => now(),
            ]
        );

        $userStaffUtami = User::updateOrCreate(
            ['email' => 'utami.staff@banyumaskab.go.id'],
            [
                'nama' => 'Utami Idha Pangesti',
                'password' => Hash::make($staffUtamiPassword),
                'nip_pegawai' => '198408172011012012',
                'nomor_telepon' => '081122334456',
                'aktif' => true,
                'role' => 'staff',
                'email_verified_at' => now(),
            ]
        );

        // 4. Sinkronisasi Dynamic RBAC (3 sistem role kanonik & pembersihan role usang)
        if (Schema::hasTable('roles') && Schema::hasTable('permissions') && Schema::hasTable('role_permissions')) {
            $this->call(DynamicRbacSeeder::class);
        } elseif (Schema::hasTable('roles')) {
            foreach ([
                [
                    'slug' => 'superadmin',
                    'name' => 'Super Administrator',
                    'description' => 'Akses penuh ke seluruh modul sistem, konfigurasi, dan manajemen RBAC',
                    'is_system' => true,
                    'is_active' => true,
                ],
                [
                    'slug' => 'admin',
                    'name' => 'Admin Dinas',
                    'description' => 'Akses operasional penuh dinas teknis',
                    'is_system' => true,
                    'is_active' => true,
                ],
                [
                    'slug' => 'staff',
                    'name' => 'Staff Dinas (Read-Only)',
                    'description' => 'Akses pemantauan data read-only dan ekspor laporan resmi',
                    'is_system' => true,
                    'is_active' => true,
                ],
            ] as $roleData) {
                Role::updateOrCreate(['slug' => $roleData['slug']], $roleData);
            }

            foreach (['admin_dinas', 'stakeholder', 'operator', 'auditor'] as $obsoleteSlug) {
                $obsoleteRole = Role::where('slug', $obsoleteSlug)->first();
                if ($obsoleteRole && User::where('role', $obsoleteSlug)->doesntExist()) {
                    if (Schema::hasTable('user_roles')) {
                        DB::table('user_roles')->where('role_id', $obsoleteRole->id)->delete();
                    }
                    $obsoleteRole->delete();
                }
            }
        }

        // 5. Sinkronisasi user_roles pivot untuk seluruh 4 akun kanonik
        if (Schema::hasTable('user_roles') && Schema::hasTable('roles')) {
            $roleModels = Role::whereIn('slug', ['superadmin', 'admin', 'staff'])->get()->keyBy('slug');

            $syncPivot = function (User $user, string $slug) use ($roleModels): void {
                $role = $roleModels->get($slug);
                if (! $role) {
                    return;
                }

                DB::table('user_roles')
                    ->where('user_id', $user->id)
                    ->where('role_id', '!=', $role->id)
                    ->delete();

                DB::table('user_roles')->updateOrInsert(
                    [
                        'user_id' => $user->id,
                        'role_id' => $role->id,
                    ],
                    [
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            };

            $syncPivot($userSuperAdmin, 'superadmin');
            $syncPivot($userAdmin, 'admin');
            $syncPivot($userStaffKusbiono, 'staff');
            $syncPivot($userStaffUtami, 'staff');
        }
    }

    /**
     * Resolve seed password from environment variables, falling back to 'password' only in local/testing.
     */
    private function resolveSeedPassword(string $envKey, string $email): string
    {
        $value = env($envKey);
        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        if (app()->environment('local', 'testing')) {
            return 'password';
        }

        throw new \RuntimeException(
            "Environment variable {$envKey} wajib diatur untuk akun kanonik {$email} pada environment ".app()->environment().'.'
        );
    }
}
