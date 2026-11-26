<?php

namespace App\Models;

use App\Services\PermissionService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nama',
        'name',
        'email',
        'password',
        'nip_pegawai',
        'nomor_telepon',
        'aktif',
        'role',
        'preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'aktif' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * Accessor for name attribute (compatibility with Fortify & UI).
     */
    public function getNameAttribute(): string
    {
        return $this->nama ?? '';
    }

    /**
     * Mutator for name attribute.
     */
    public function setNameAttribute($value): void
    {
        $this->attributes['nama'] = $value;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['superadmin', 'admin', 'admin_dinas'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isOperationalAdmin(): bool
    {
        return in_array($this->role, ['admin', 'admin_dinas'], true);
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['staff', 'stakeholder'], true);
    }

    public function isStakeholder(): bool
    {
        return $this->isStaff();
    }

    public function isReadOnlyRole(): bool
    {
        return $this->isStaff();
    }

    /**
     * Get the role model record associated with the user.
     */
    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'slug');
    }

    /**
     * Check if user has specific permission slug.
     */
    public function hasPermission(string $permissionSlug): bool
    {
        return app(PermissionService::class)->hasPermission($this, $permissionSlug);
    }

    /**
     * Get all permission slugs available to this user.
     *
     * @return list<string>
     */
    public function getPermissionSlugs(): array
    {
        return app(PermissionService::class)->getPermissionsForUser($this);
    }

    /**
     * Get user role names/slugs list.
     *
     * @return list<string>
     */
    public function getRoleNames(): array
    {
        return [$this->role];
    }
}
