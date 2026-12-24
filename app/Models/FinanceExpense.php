<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceExpense extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'user_id', 'investor_id', 'expense_date', 'amount', 'category', 'note', 'funding_type', 'source_name', 'payment_channel'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'decimal:2', 'category' => ExpenseCategory::class];
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }
}
