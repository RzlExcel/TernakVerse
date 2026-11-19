<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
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

        if (app()->environment('production') || ! $registrationEnabled) {
            throw new AuthorizationException('Pendaftaran mandiri dinonaktifkan. Akun baru hanya dapat dibuat oleh Super Admin.');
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
