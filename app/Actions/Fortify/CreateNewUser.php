<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $flag = config('auth.registration_enabled');
        $registrationEnabled = $flag === null
            ? app()->environment('testing')
            : filter_var($flag, FILTER_VALIDATE_BOOLEAN);

        $governanceEnabled = true;
        try {
            $governanceEnabled = app(SystemGovernanceService::class)->isFeatureEnabled('public_registration');
        } catch (\Throwable) {
            $governanceEnabled = true;
        }

        if (app()->environment('production') || ! $registrationEnabled || ! $governanceEnabled) {
            throw new AuthorizationException('Pendaftaran mandiri dinonaktifkan. Akun baru hanya dapat dibuat oleh Super Admin.');
        }

        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = strtolower(trim($input['email']));
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'nama' => $input['name'],
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'role' => 'stakeholder',
            'aktif' => true,
        ]);
    }
}
