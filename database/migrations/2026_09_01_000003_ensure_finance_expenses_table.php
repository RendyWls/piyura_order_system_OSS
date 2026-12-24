<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_expenses')) {
            Schema::create('finance_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->date('expense_date');
                $table->decimal('amount', 15, 2);
                $table->string('category', 30);
                $table->string('note', 255)->nullable();
                $table->string('funding_type', 20)->default('cash');
                $table->string('source_name', 120)->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'expense_date']);
            });
        } else {
            if (! Schema::hasColumn('finance_expenses', 'funding_type')) {
                Schema::table('finance_expenses', function (Blueprint $table) {
                    $table->string('funding_type', 20)->default('cash');
                });
            }
            if (! Schema::hasColumn('finance_expenses', 'source_name')) {
                Schema::table('finance_expenses', function (Blueprint $table) {
                    $table->string('source_name', 120)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        // Keep financial records intact when rolling back application code.
    }
};
