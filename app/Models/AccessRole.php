<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccessRole extends Model
{
    use BelongsToTenant;

    protected $table = 'user_roles';

    public const MENUS = [
        'orders' => 'Pesanan',
        'catalog' => 'Katalog',
        'reports' => 'Laporan',
        'finance' => 'Keuangan',
        'users' => 'Pengguna',
        'settings' => 'Pengaturan',
    ];

    protected $fillable = ['tenant_id', 'name', 'slug', 'menu_permissions'];

    protected function casts(): array
    {
        return ['menu_permissions' => 'array'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}
