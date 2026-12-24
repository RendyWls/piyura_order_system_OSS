<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_roles')) {
            Schema::create('user_roles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('slug', 100);
                $table->json('menu_permissions');
                $table->timestamps();
                $table->unique(['tenant_id', 'slug']);
                $table->unique(['tenant_id', 'name']);
            });
        }

        if (! Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('role_id')->nullable()->after('role')->constrained('user_roles')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Role assignments are business configuration; keep them on rollback.
    }
};
