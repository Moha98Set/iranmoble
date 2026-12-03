<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * Outside the local environment Filament answers 403 to any user model
     * that does not implement this. Every account may enter the panel; what
     * it can see inside is decided by its roles through the Shield policies.
     * Soft-deleted users never reach here, the auth query excludes them.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /**
     * Allowed username shape: lowercase latin letters, digits, dot and
     * underscore. Shared by the user form and the make:filament-user command.
     */
    public const USERNAME_REGEX = '/^[a-z0-9_.]{3,50}$/';

    /**
     * Usernames are stored lowercase so "Ali" and "ali" cannot both exist and
     * sign-in does not depend on how the user typed it.
     */
    protected function username(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : Str::lower(trim($value)),
        );
    }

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
        ];
    }
}
