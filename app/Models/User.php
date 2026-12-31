<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\Relations\{HasMany, HasOne};

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = ['name', 'username', 'email', 'password', 'is_active', 'must_change_password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function setUsernameAttribute(string $value): void { $this->attributes['username'] = strtolower($value); }
    public function setEmailAttribute(string $value): void { $this->attributes['email'] = strtolower($value); }
    public function getInitialsAttribute(): string
    {
        $initials = str($this->name)
            ->squish()
            ->explode(' ')
            ->take(2)
            ->map(fn (string $word): string => str($word)->substr(0, 1)->toString())
            ->join('');

        return str($initials)->upper()->toString();
    }
    public function getDisplayRoleAttribute(): string { return $this->roles->map(fn (Role $role): string => $role->display_name ?? $role->name)->join(', ') ?: 'Tanpa role'; }
    public function getHasLoggedInAttribute(): bool { return $this->last_login_at !== null; }
    public function personnel(): HasOne { return $this->hasOne(Personnel::class); }
    public function guardianProfile(): HasOne { return $this->hasOne(GuardianProfile::class); }
    public function outgoingEmails(): HasMany { return $this->hasMany(OutgoingEmail::class); }
}
