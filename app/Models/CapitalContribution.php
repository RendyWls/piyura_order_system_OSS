<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CapitalContribution extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'investor_id', 'contribution_date', 'amount'];

    protected function casts(): array
    {
        return ['contribution_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }
}
