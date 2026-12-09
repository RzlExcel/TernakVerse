<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\AuditLog;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        if (strtolower((string) ($user->role ?? '')) === 'superadmin') {
            abort(
                HttpResponse::HTTP_FORBIDDEN,
                'Akun Super Administrator tidak dapat dihapus melalui pengaturan profil.'
            );
        }

        $userId = (int) $user->id;
        $userEmail = (string) $user->email;
        $userRole = (string) ($user->role ?? '');

        Auth::logout();

        DB::transaction(function () use ($user, $userId, $userEmail, $userRole, $request): void {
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
                    DB::table($table)->where($column, $userId)->update([$column => null]);
                }
            }

            foreach (['user_roles', 'sessions', 'passkeys'] as $pivotTable) {
                if (Schema::hasTable($pivotTable) && Schema::hasColumn($pivotTable, 'user_id')) {
                    DB::table($pivotTable)->where('user_id', $userId)->delete();
                }
            }

            $user->delete();

            if (Schema::hasTable('audit_logs')) {
                try {
                    AuditLog::create([
                        'user_id' => null,
                        'action' => 'USER_SELF_DELETE',
                        'table_name' => 'users',
                        'record_id' => $userId,
                        'old_values' => [
                            'email' => $userEmail,
                            'role' => $userRole,
                        ],
                        'new_values' => null,
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'created_at' => now(),
                    ]);
                } catch (\Throwable) {
                }
            }
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
