<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('finance_expenses') && ! Schema::hasColumn('finance_expenses', 'payment_channel')) {
            Schema::table('finance_expenses', function (Blueprint $table) {
                $table->string('payment_channel', 10)->nullable()->default('cash');
            });
        }
    }

    public function down(): void
    {
        // Keep recorded expense payment channels on rollback.
    }
};
