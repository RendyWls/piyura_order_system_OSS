<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, LogsActivity, Notifiable;

    protected $fillable = ['tenant_id', 'name', 'email', 'password', 'role', 'role_id', 'is_active'];

    protected $appends = ['role_name', 'menu_permissions'];

    protected $guarded = ['is_platform_admin'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_platform_admin' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customRole(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'role_id');
    }

    public function getRoleNameAttribute(): string
    {
        return $this->customRole?->name ?? ($this->isOwner() ? 'Owner' : 'Staff');
    }

    public function getMenuPermissionsAttribute(): array
    {
        if ($this->isOwner()) {
            return array_keys(AccessRole::MENUS);
        }

        if ($this->role_id) {
            return $this->customRole?->menu_permissions ?? [];
        }

        return ['orders'];
    }

    public function canAccessMenu(string $menu): bool
    {
        return $this->isOwner() || in_array($menu, $this->menu_permissions, true);
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'role', 'is_active'])
            ->logOnlyDirty();
    }
}
