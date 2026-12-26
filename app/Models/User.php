<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** Ready-made lists shown above the users table (see scopeQuick). */
    public const QUICK_QUERIES = [
        'no_role' => ['label' => 'Without a role', 'icon' => 'bi-shield-x', 'color' => 'warning text-dark'],
        'never_signed_in' => ['label' => 'Never signed in', 'icon' => 'bi-person-dash', 'color' => 'secondary'],
        'not_seen' => ['label' => 'Not seen for 30 days', 'icon' => 'bi-clock-history', 'color' => 'secondary'],
        'inactive' => ['label' => 'Deactivated', 'icon' => 'bi-person-slash', 'color' => 'danger'],
    ];

    protected $fillable = [
        'role_id',
        'name',
        'email',
        'phone',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->is_super;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && (bool) $this->role?->grants($permission);
    }

    /** Whether the user may open the route with this name. */
    public function canAccessRoute(?string $routeName): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $required = Permissions::forRoute($routeName);

        if ($required === Permissions::PUBLIC) {
            return true;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($required === Permissions::SUPER_ONLY) {
            return false;
        }

        foreach ($required as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1);

        return mb_strtoupper($initials ?: mb_substr($this->email, 0, 1));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%");
        });
    }

    /** Keep only the users of one of the QUICK_QUERIES. */
    public function scopeQuick(Builder $query, ?string $key): Builder
    {
        return match ($key) {
            'no_role' => $query->whereNull('role_id'),
            'never_signed_in' => $query->whereNull('last_login_at'),
            'not_seen' => $query->where('is_active', true)->where('last_login_at', '<', now()->subDays(30)),
            'inactive' => $query->where('is_active', false),
            default => $query,
        };
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
