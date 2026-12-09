<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurePasswordDefaults();
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureAuditListeners();
    }

    /**
     * Configure dynamic password policy defaults.
     */
    private function configurePasswordDefaults(): void
    {
        Password::defaults(function (): Password {
            $minLen = 8;
            try {
                $minLen = max(8, (int) app(SystemGovernanceService::class)->get('security.password_min_length', 8));
            } catch (\Throwable) {
                $minLen = 8;
            }

            if (app()->environment('production')) {
                return Password::min(max(12, $minLen))
                    ->mixedCase()
                    ->numbers()
                    ->symbols();
            }

            return Password::min($minLen);
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = strtolower(trim((string) $request->input(Fortify::username())));
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($user && (bool) $user->aktif === true && Hash::check((string) $request->input('password'), (string) $user->getAuthPassword())) {
                return $user;
            }

            return null;
        });

        if (class_exists(Passkeys::class)) {
            Passkeys::authorizeLoginUsing(function (Request $request, mixed $user): bool {
                if (! $user) {
                    return false;
                }

                return (bool) ($user->aktif ?? ($user->fresh()?->aktif ?? false));
            });
        }
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => method_exists(Password::defaults(), 'toPasswordRulesString') ? Password::defaults()->toPasswordRulesString() : 'required|string|min:8',
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(function () {
            $flag = config('auth.registration_enabled');
            $enabled = $flag === null
                ? app()->environment('testing')
                : filter_var($flag, FILTER_VALIDATE_BOOLEAN);

            $governanceEnabled = true;
            try {
                $governanceEnabled = app(SystemGovernanceService::class)->isFeatureEnabled('public_registration');
            } catch (\Throwable) {
                $governanceEnabled = true;
            }

            if (app()->environment('production') || ! $enabled || ! $governanceEnabled) {
                abort(403, 'Pendaftaran mandiri dinonaktifkan.');
            }

            return Inertia::render('auth/Register', [
                'passwordRules' => method_exists(Password::defaults(), 'toPasswordRulesString') ? Password::defaults()->toPasswordRulesString() : 'required|string|min:8',
            ]);
        });

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower(trim((string) $request->input(Fortify::username()))).'|'.$request->ip());
            $maxAttempts = 5;
            try {
                $maxAttempts = max(3, (int) app(SystemGovernanceService::class)->get('security.max_login_attempts', 5));
            } catch (\Throwable) {
                $maxAttempts = 5;
            }

            return Limit::perMinute($maxAttempts)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /**
     * Record authentication audit events for Fortify / 2FA / Passkey flows without duplicating
     * events already recorded by the unified internal/opaque login handler.
     */
    private function configureAuditListeners(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            $req = request();
            if ($req && $req->attributes->get('_ternakverse_login_audited') === true) {
                return;
            }

            try {
                if (! Schema::hasTable('audit_logs')) {
                    return;
                }

                $user = $event->user;
                $userId = is_object($user) && method_exists($user, 'getAuthIdentifier')
                    ? (int) $user->getAuthIdentifier()
                    : null;

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'LOGIN_SUCCESS',
                    'table_name' => 'users',
                    'record_id' => $userId,
                    'old_values' => null,
                    'new_values' => [
                        'email' => is_object($user) ? ($user->email ?? null) : null,
                        'role' => is_object($user) ? ($user->role ?? null) : null,
                        'guard' => $event->guard,
                    ],
                    'ip_address' => $req?->ip(),
                    'user_agent' => $req?->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $req = request();
            if ($req && $req->attributes->get('_ternakverse_login_audited') === true) {
                return;
            }

            try {
                if (! Schema::hasTable('audit_logs')) {
                    return;
                }

                $user = $event->user;
                $userId = is_object($user) && method_exists($user, 'getAuthIdentifier')
                    ? (int) $user->getAuthIdentifier()
                    : null;

                $email = isset($event->credentials['email']) && is_string($event->credentials['email'])
                    ? strtolower(trim($event->credentials['email']))
                    : null;

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'LOGIN_FAILED',
                    'table_name' => 'users',
                    'record_id' => $userId,
                    'old_values' => null,
                    'new_values' => [
                        'email' => $email,
                        'reason' => 'invalid_credentials',
                        'guard' => $event->guard,
                    ],
                    'ip_address' => $req?->ip(),
                    'user_agent' => $req?->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
            }
        });
    }
}
