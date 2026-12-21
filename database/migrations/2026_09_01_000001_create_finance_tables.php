<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('capital_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('investor_id')->constrained()->restrictOnDelete();
            $table->date('contribution_date');
            $table->decimal('amount', 15, 2);
            $table->timestamps();
            $table->index(['tenant_id', 'contribution_date']);
        });

        Schema::create('finance_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('investor_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->string('category', 30);
            $table->string('note', 255)->nullable();
            $table->string('funding_type', 20);
            $table->timestamps();
            $table->index(['tenant_id', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_expenses');
        Schema::dropIfExists('capital_contributions');
        Schema::dropIfExists('investors');
    }
};
