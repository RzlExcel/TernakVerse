<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class RotateProductionPasswordsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ternakverse:rotate-production-passwords
                            {--from-env : Gunakan kata sandi dari variabel lingkungan SEED_*_PASSWORD}
                            {--json : Cetak hasil rotasi dalam format JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rotasi kata sandi seluruh 4 akun kanonik dengan kata sandi kriptografis kuat, cabut sesi aktif, dan catat audit log.';

    /**
     * Canonical operator accounts managed by rotation.
     *
     * @var list<array{email: string, env: string, role: string}>
     */
    private const CANONICAL_ACCOUNTS = [
        [
            'email' => 'superadmin@banyumaskab.go.id',
            'env' => 'SEED_SUPERADMIN_PASSWORD',
            'role' => 'superadmin',
        ],
        [
            'email' => 'faiz.admin@banyumaskab.go.id',
            'env' => 'SEED_ADMIN_PASSWORD',
            'role' => 'admin',
        ],
        [
            'email' => 'kusbiono.staff@banyumaskab.go.id',
            'env' => 'SEED_STAFF_KUSBIONO_PASSWORD',
            'role' => 'staff',
        ],
        [
            'email' => 'utami.staff@banyumaskab.go.id',
            'env' => 'SEED_STAFF_UTAMI_PASSWORD',
            'role' => 'staff',
        ],
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $fromEnv = (bool) $this->option('from-env');
        $asJson = (bool) $this->option('json');

        $planned = [];
        foreach (self::CANONICAL_ACCOUNTS as $account) {
            if ($fromEnv) {
                $envValue = env($account['env']);
                if (! is_string($envValue) || trim($envValue) === '') {
                    $this->error("Variabel lingkungan {$account['env']} kosong atau belum diatur untuk {$account['email']}.");

                    return self::FAILURE;
                }
                if (strlen($envValue) < 12) {
                    $this->error("Kata sandi pada {$account['env']} untuk {$account['email']} minimal 12 karakter.");

                    return self::FAILURE;
                }
                $plainPassword = $envValue;
            } else {
                $plainPassword = $this->generateStrongPassword(16);
            }

            $planned[] = [
                'email' => $account['email'],
                'role' => $account['role'],
                'password' => $plainPassword,
            ];
        }

        $hasSessionsTable = Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id');
        $hasAuditTable = Schema::hasTable('audit_logs');

        $rotated = [];
        $missing = [];

        DB::transaction(function () use ($planned, $fromEnv, $hasSessionsTable, $hasAuditTable, &$rotated, &$missing): void {
            foreach ($planned as $entry) {
                $user = User::query()
                    ->whereRaw('LOWER(email) = ?', [strtolower($entry['email'])])
                    ->first();

                if (! $user) {
                    $missing[] = $entry['email'];

                    continue;
                }

                $user->forceFill([
                    'password' => Hash::make($entry['password']),
                    'remember_token' => Str::random(60),
                ])->save();

                $sessionsRevoked = 0;
                if ($hasSessionsTable) {
                    $sessionsRevoked = (int) DB::table('sessions')
                        ->where('user_id', $user->id)
                        ->delete();
                }

                if ($hasAuditTable) {
                    try {
                        AuditLog::catat(
                            'PRODUCTION_PASSWORD_ROTATED',
                            'users',
                            (int) $user->id,
                            null,
                            [
                                'email' => $user->email,
                                'role' => $user->role,
                                'source' => $fromEnv ? 'env' : 'generated',
                                'sessions_revoked' => $sessionsRevoked,
                            ]
                        );
                    } catch (Throwable) {
                        // Do not abort password rotation if audit table schema differs
                    }
                }

                $rotated[] = [
                    'email' => $user->email,
                    'role' => (string) $user->role,
                    'password' => $entry['password'],
                    'sessions_revoked' => $sessionsRevoked,
                ];
            }
        });

        if ($asJson) {
            $this->line((string) json_encode([
                'status' => empty($missing) ? 'ok' : 'partial',
                'rotated_at' => now()->toIso8601String(),
                'source' => $fromEnv ? 'env' : 'generated',
                'accounts' => $rotated,
                'missing' => $missing,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            if ($rotated !== []) {
                $this->table(
                    ['Email', 'Role', 'New Password (Simpan Segera)', 'Sessions Revoked'],
                    array_map(static fn (array $row): array => [
                        $row['email'],
                        $row['role'],
                        $row['password'],
                        (string) $row['sessions_revoked'],
                    ], $rotated)
                );
                $this->warn('PERINGATAN: Kata sandi di atas hanya ditampilkan SATU KALI. Simpan segera ke password manager dan bersihkan riwayat terminal.');
            }

            foreach ($missing as $missingEmail) {
                $this->warn("Akun tidak ditemukan di database: {$missingEmail}");
            }
        }

        return empty($rotated) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Generate a cryptographically strong password guaranteeing >=2 uppercase, >=2 lowercase,
     * >=2 digits, and >=2 safe symbols.
     */
    private function generateStrongPassword(int $length = 16): string
    {
        $length = max(16, $length);

        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%^&*_-+=';
        $all = $upper.$lower.$digits.$symbols;

        $chars = [];
        foreach ([$upper, $lower, $digits, $symbols] as $pool) {
            $maxIdx = strlen($pool) - 1;
            $chars[] = $pool[random_int(0, $maxIdx)];
            $chars[] = $pool[random_int(0, $maxIdx)];
        }

        $allMax = strlen($all) - 1;
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, $allMax)];
        }

        // Fisher-Yates shuffle using CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
