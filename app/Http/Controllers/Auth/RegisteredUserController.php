<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response|RedirectResponse
    {
        if (! app(SystemGovernanceService::class)->isFeatureEnabled('public_registration')) {
            return redirect()->route('login')->with('error', 'Pendaftaran akun publik saat ini sedang ditutup.');
        }

        $this->ensureRegistrationEnabled();

        return Inertia::render('auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if (! app(SystemGovernanceService::class)->isFeatureEnabled('public_registration')) {
            return redirect()->route('login')->with('error', 'Pendaftaran akun publik saat ini sedang ditutup.');
        }

        $this->ensureRegistrationEnabled();

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'stakeholder',
            'aktif' => true,
        ]);

        event(new Registered($user));

        Auth::login($user);

        return to_route('dashboard');
    }

    private function ensureRegistrationEnabled(): void
    {
        $flag = config('auth.registration_enabled');
        $registrationEnabled = $flag === null
            ? app()->environment('testing')
            : filter_var($flag, FILTER_VALIDATE_BOOLEAN);

        if (app()->environment('production') || ! $registrationEnabled) {
            abort(403, 'Pendaftaran mandiri dinonaktifkan. Akun baru hanya dapat dibuat oleh Super Admin.');
        }
    }
}
