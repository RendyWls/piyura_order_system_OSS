<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class FinanceSourceRate extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'profit_percentage'];

    protected function casts(): array
    {
        return ['profit_percentage' => 'decimal:2'];
    }
}
