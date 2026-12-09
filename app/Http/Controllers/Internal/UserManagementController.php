<?php

declare(strict_types=1);

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class UserManagementController extends Controller
{
    public function __construct(
        protected SystemGovernanceService $governanceService
    ) {}

    /**
     * List internal user accounts with optional search, role, and active filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->select($this->safeColumns());

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $lower = mb_strtolower($search);
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $lower);
            $pattern = '%'.$escaped.'%';

            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw("LOWER(nama) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(nip_pegawai, '')) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $roleFilter = strtolower(trim((string) $request->query('role', '')));
        if ($roleFilter !== '' && $roleFilter !== 'all') {
            if ($roleFilter === 'admin') {
                $query->whereIn('role', ['admin', 'admin_dinas']);
            } elseif ($roleFilter === 'staff') {
                $query->whereIn('role', ['staff', 'stakeholder']);
            } else {
                $query->where('role', $roleFilter);
            }
        }

        if ($request->has('aktif')) {
            $rawAktif = $request->query('aktif');
            if ($rawAktif !== null && $rawAktif !== '' && strtolower((string) $rawAktif) !== 'all') {
                $parsedAktif = filter_var($rawAktif, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsedAktif !== null) {
                    $query->where('aktif', $parsedAktif);
                }
            }
        }

        $users = $query
            ->orderByRaw("CASE
                WHEN role = 'superadmin' THEN 1
                WHEN role IN ('admin', 'admin_dinas') THEN 2
                WHEN role IN ('staff', 'stakeholder') THEN 3
                ELSE 4
            END ASC")
            ->orderBy('id')
            ->get();

        $allUsers = User::query()->select(['role', 'aktif'])->get();

        $summary = [
            'total' => $allUsers->count(),
            'superadmin' => $allUsers->where('role', 'superadmin')->count(),
            'admin' => $allUsers->whereIn('role', ['admin', 'admin_dinas'])->count(),
            'staff' => $allUsers->whereIn('role', ['staff', 'stakeholder'])->count(),
            'aktif' => $allUsers->filter(static fn (User $u): bool => (bool) $u->aktif)->count(),
            'nonaktif' => $allUsers->filter(static fn (User $u): bool => ! (bool) $u->aktif)->count(),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $users,
            'summary' => $summary,
        ]);
    }

    /**
     * Create a new internal user account.
     */
    public function store(Request $request): JsonResponse
    {
        if ($request->has('email') && is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        if ($request->has('role') && is_string($request->input('role'))) {
            $request->merge([
                'role' => strtolower(trim($request->input('role'))),
            ]);
        }

        $minLen = $this->resolveMinPasswordLength();
        $passwordRules = ['required', 'string', 'min:'.$minLen, Password::default()];
        if ($request->has('password_confirmation')) {
            $passwordRules[] = 'confirmed';
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => $passwordRules,
            'role' => ['required', 'string', Rule::in($this->allowedRoleSlugs())],
            'nip_pegawai' => ['nullable', 'string', 'max:25'],
            'nomor_telepon' => ['nullable', 'string', 'max:25'],
            'aktif' => ['nullable', 'boolean'],
        ]);

        $aktif = $request->input('aktif') === null ? true : $request->boolean('aktif');

        $user = DB::transaction(function () use ($validated, $aktif): User {
            $record = new User([
                'nama' => trim($validated['nama']),
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'role' => $validated['role'],
                'nip_pegawai' => $validated['nip_pegawai'] ?? null,
                'nomor_telepon' => $validated['nomor_telepon'] ?? null,
                'aktif' => $aktif,
            ]);
            $record->email_verified_at = now();
            $record->save();

            $this->syncUserRolePivot($record, (string) $record->role);

            if (Schema::hasTable('audit_logs')) {
                AuditLog::catat(
                    'CREATE',
                    'users',
                    (int) $record->id,
                    null,
                    $this->safeAuditSnapshot($record)
                );
            }

            return $record;
        });

        $safeUser = User::query()->select($this->safeColumns())->findOrFail($user->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Akun pengguna berhasil dibuat.',
            'data' => $safeUser,
        ], Response::HTTP_CREATED);
    }

    /**
     * Update an existing user account with anti-lockout guardrails.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        User::findOrFail($id);
        $actor = $request->user() ?? auth()->user();

        if ($request->has('email') && is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        if ($request->has('role') && is_string($request->input('role'))) {
            $request->merge([
                'role' => strtolower(trim($request->input('role'))),
            ]);
        }

        if ($request->has('password') && $request->input('password') === '') {
            $request->merge(['password' => null]);
        }

        $minLen = $this->resolveMinPasswordLength();
        $passwordRules = ['nullable', 'string', 'min:'.$minLen, Password::default()];
        if ($request->filled('password') && $request->has('password_confirmation')) {
            $passwordRules[] = 'confirmed';
        }

        $validated = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'password' => $passwordRules,
            'role' => ['sometimes', 'required', 'string', Rule::in($this->allowedRoleSlugs())],
            'nip_pegawai' => ['nullable', 'string', 'max:25'],
            'nomor_telepon' => ['nullable', 'string', 'max:25'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        $lockedTarget = null;
        $oldRole = '';
        $newRole = '';
        $newAktif = true;
        $passwordChanged = false;
        $shouldRevokeSessions = false;

        $errorResponse = DB::transaction(function () use (
            $request,
            $id,
            $actor,
            $validated,
            &$lockedTarget,
            &$oldRole,
            &$newRole,
            &$newAktif,
            &$passwordChanged,
            &$shouldRevokeSessions
        ): ?JsonResponse {
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($id);
            $oldRole = (string) $lockedTarget->role;
            $newRole = $validated['role'] ?? $lockedTarget->role;
            $newAktif = $request->has('aktif') ? $request->boolean('aktif') : (bool) $lockedTarget->aktif;

            if ($actor && (int) $lockedTarget->id === (int) $actor->id && ! $newAktif) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($actor && (int) $lockedTarget->id === (int) $actor->id && $lockedTarget->role === 'superadmin' && $newRole !== 'superadmin') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak dapat menurunkan peran Super Admin milik Anda sendiri.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($lockedTarget->role === 'superadmin' && (bool) $lockedTarget->aktif && ($newRole !== 'superadmin' || ! $newAktif)) {
                $otherActiveSuperAdmins = User::query()
                    ->where('role', 'superadmin')
                    ->where('aktif', true)
                    ->where('id', '!=', $lockedTarget->id)
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Minimal harus ada satu Super Admin aktif di dalam sistem.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }

            $oldSnapshot = $this->safeAuditSnapshot($lockedTarget);

            if (array_key_exists('nama', $validated)) {
                $lockedTarget->nama = trim((string) $validated['nama']);
            }
            if (array_key_exists('email', $validated)) {
                $lockedTarget->email = strtolower(trim((string) $validated['email']));
            }
            if (array_key_exists('nip_pegawai', $validated)) {
                $lockedTarget->nip_pegawai = $validated['nip_pegawai'];
            }
            if (array_key_exists('nomor_telepon', $validated)) {
                $lockedTarget->nomor_telepon = $validated['nomor_telepon'];
            }
            if ($request->filled('password')) {
                $lockedTarget->password = $validated['password'];
                $passwordChanged = true;
            }

            $lockedTarget->role = $newRole;
            $lockedTarget->aktif = $newAktif;

            $shouldRevokeSessions = ! $newAktif || $passwordChanged || $oldRole !== $newRole;
            if ($shouldRevokeSessions) {
                $lockedTarget->setRememberToken(Str::random(60));
            }

            $lockedTarget->save();

            $this->syncUserRolePivot($lockedTarget, (string) $lockedTarget->role);

            $newSnapshot = $this->safeAuditSnapshot($lockedTarget);
            if ($passwordChanged) {
                $newSnapshot['password_reset'] = true;
            }

            if (Schema::hasTable('audit_logs')) {
                AuditLog::catat(
                    'UPDATE',
                    'users',
                    (int) $lockedTarget->id,
                    $oldSnapshot,
                    $newSnapshot
                );
            }

            return null;
        });

        if ($errorResponse instanceof JsonResponse) {
            return $errorResponse;
        }

        if ($shouldRevokeSessions && $lockedTarget) {
            try {
                $isSelfPasswordReset = $actor
                    && (int) $lockedTarget->id === (int) $actor->id
                    && $passwordChanged
                    && $newAktif
                    && $oldRole === $newRole;

                if ($isSelfPasswordReset && $request->hasSession()) {
                    $currentSessionId = $request->session()->getId();
                    if (Schema::hasTable('sessions')) {
                        DB::table('sessions')
                            ->where('user_id', (int) $lockedTarget->id)
                            ->where('id', '!=', $currentSessionId)
                            ->delete();
                    }
                    $request->session()->regenerate();
                } else {
                    $this->governanceService->forceLogoutUser((int) $lockedTarget->id);
                }
            } catch (Throwable $e) {
                Log::warning('UserManagementController::update forceLogoutUser failed: '.$e->getMessage());
            }
        }

        $safeUser = User::query()->select($this->safeColumns())->findOrFail((int) $lockedTarget->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Data akun pengguna berhasil diperbarui.',
            'data' => $safeUser,
        ]);
    }

    /**
     * Delete a user account with anti-lockout guardrails and safe relation cleanup.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $actor = $request->user() ?? auth()->user();

        $errorResponse = DB::transaction(function () use ($id, $actor): ?JsonResponse {
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($id);

            if ($actor && (int) $lockedTarget->id === (int) $actor->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak dapat menghapus akun Anda sendiri.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($lockedTarget->role === 'superadmin' && (bool) $lockedTarget->aktif) {
                $otherActiveSuperAdmins = User::query()
                    ->where('role', 'superadmin')
                    ->where('aktif', true)
                    ->where('id', '!=', $lockedTarget->id)
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Minimal harus ada satu Super Admin aktif di dalam sistem.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }

            $oldSnapshot = $this->safeAuditSnapshot($lockedTarget);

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
                    DB::table($table)->where($column, $id)->update([$column => null]);
                }
            }

            foreach (['user_roles', 'sessions', 'passkeys'] as $pivotTable) {
                if (Schema::hasTable($pivotTable) && Schema::hasColumn($pivotTable, 'user_id')) {
                    DB::table($pivotTable)->where('user_id', $id)->delete();
                }
            }

            $lockedTarget->delete();

            if (Schema::hasTable('audit_logs')) {
                AuditLog::catat(
                    'DELETE',
                    'users',
                    (int) $id,
                    $oldSnapshot,
                    null
                );
            }

            return null;
        });

        if ($errorResponse instanceof JsonResponse) {
            return $errorResponse;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Akun pengguna berhasil dihapus.',
        ]);
    }

    /**
     * Update authenticated admin user's own notification preferences and display profile fields.
     */
    public function updateOwnPreferences(Request $request): JsonResponse
    {
        $authUser = $request->user() ?? auth()->user();
        if (! $authUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sesi autentikasi tidak ditemukan.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $target = User::findOrFail((int) $authUser->id);

        $validated = $request->validate([
            'notifEwsEmail' => ['nullable', 'boolean'],
            'notifWhatsappDarurat' => ['nullable', 'boolean'],
            'autoSyncGeoportal' => ['nullable', 'boolean'],
            'nama' => ['sometimes', 'string', 'max:150'],
            'nip_pegawai' => ['nullable', 'string', 'max:25'],
            'nomor_telepon' => ['nullable', 'string', 'max:25'],
        ]);

        $hasPreferencesCol = Schema::hasColumn('users', 'preferences');
        $existingPreferences = $hasPreferencesCol && is_array($target->preferences ?? null)
            ? $target->preferences
            : [];

        $oldSnapshot = array_merge($this->safeAuditSnapshot($target), [
            'preferences' => $existingPreferences,
        ]);

        if (isset($validated['nama']) && trim((string) $validated['nama']) !== '') {
            $target->nama = trim((string) $validated['nama']);
        }
        if (array_key_exists('nip_pegawai', $validated)) {
            $target->nip_pegawai = $validated['nip_pegawai'];
        }
        if (array_key_exists('nomor_telepon', $validated)) {
            $target->nomor_telepon = $validated['nomor_telepon'];
        }

        $preferenceUpdates = [];
        foreach (['notifEwsEmail', 'notifWhatsappDarurat', 'autoSyncGeoportal'] as $prefKey) {
            if ($request->has($prefKey) && $request->input($prefKey) !== null) {
                $preferenceUpdates[$prefKey] = $request->boolean($prefKey);
            }
        }

        $mergedPreferences = array_merge($existingPreferences, $preferenceUpdates);
        if ($hasPreferencesCol) {
            $target->preferences = $mergedPreferences;
        }

        $target->save();

        if ($request->hasSession()) {
            $request->session()->put('authenticated_name', $target->nama);
        }

        $newSnapshot = array_merge($this->safeAuditSnapshot($target), [
            'preferences' => $mergedPreferences,
        ]);

        if (Schema::hasTable('audit_logs')) {
            AuditLog::catat(
                'UPDATE_PREFERENCES',
                'users',
                (int) $target->id,
                $oldSnapshot,
                $newSnapshot
            );
        }

        $safeUser = User::query()->select($this->safeColumns())->findOrFail($target->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Preferensi profil berhasil diperbarui.',
            'data' => $safeUser,
            'preferences' => $mergedPreferences,
        ]);
    }

    /**
     * Resolve assignable role slugs: canonical roles plus any active custom roles from RBAC table.
     *
     * @return list<string>
     */
    protected function allowedRoleSlugs(): array
    {
        $canonical = ['superadmin', 'admin', 'staff'];

        try {
            if (Schema::hasTable('roles')) {
                $activeRoles = Role::query()
                    ->where('is_active', true)
                    ->whereNotIn('slug', ['admin_dinas', 'stakeholder'])
                    ->pluck('slug')
                    ->map(static fn ($slug): string => strtolower(trim((string) $slug)))
                    ->filter(static fn (string $slug): bool => $slug !== '')
                    ->all();

                return array_values(array_unique(array_merge($canonical, $activeRoles)));
            }
        } catch (Throwable) {
            // Fallback to canonical roles
        }

        return $canonical;
    }

    /**
     * Resolve minimum password length from governance service with safe lower bound.
     */
    protected function resolveMinPasswordLength(): int
    {
        try {
            return max(8, (int) $this->governanceService->get('security.password_min_length', 8));
        } catch (Throwable) {
            return 8;
        }
    }

    /**
     * Explicit safe user columns (never exposes password or secret tokens).
     *
     * @return list<string>
     */
    protected function safeColumns(): array
    {
        $columns = [
            'id',
            'nama',
            'email',
            'role',
            'nip_pegawai',
            'nomor_telepon',
            'aktif',
            'email_verified_at',
            'created_at',
            'updated_at',
        ];

        if (Schema::hasColumn('users', 'preferences')) {
            $columns[] = 'preferences';
        }

        return $columns;
    }

    /**
     * Build a sanitized user snapshot for audit logging (never includes secrets).
     *
     * @return array<string, mixed>
     */
    protected function safeAuditSnapshot(User $user): array
    {
        return [
            'nama' => $user->nama,
            'email' => $user->email,
            'role' => $user->role,
            'nip_pegawai' => $user->nip_pegawai,
            'nomor_telepon' => $user->nomor_telepon,
            'aktif' => (bool) $user->aktif,
        ];
    }

    /**
     * Synchronize the user_roles pivot table if dynamic RBAC tables exist.
     */
    protected function syncUserRolePivot(User $user, string $roleSlug): void
    {
        if (! Schema::hasTable('user_roles') || ! Schema::hasTable('roles')) {
            return;
        }

        $roleModel = Role::query()->where('slug', $roleSlug)->first();
        if (! $roleModel && $roleSlug === 'staff') {
            $roleModel = Role::query()->where('slug', 'stakeholder')->first();
        }
        if (! $roleModel && $roleSlug === 'admin') {
            $roleModel = Role::query()->where('slug', 'admin_dinas')->first();
        }

        if (! $roleModel) {
            return;
        }

        DB::table('user_roles')->where('user_id', $user->id)->delete();
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleModel->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
