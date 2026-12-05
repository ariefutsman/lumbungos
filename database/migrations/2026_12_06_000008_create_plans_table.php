<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket langganan platform (PRD 4.1). Data platform, bukan data perusahaan: tanpa company_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 20, 2)->default(0);
            $table->smallInteger('duration_days')->default(30);
            $table->boolean('is_trial')->default(false);
            // null = tanpa batas
            $table->integer('max_branches')->nullable();
            $table->integer('max_warehouses')->nullable();
            $table->integer('max_users')->nullable();
            $table->jsonb('features')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_price_check CHECK (price >= 0 AND duration_days > 0)');
        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_limits_check CHECK ((max_branches IS NULL OR max_branches > 0) AND (max_warehouses IS NULL OR max_warehouses > 0) AND (max_users IS NULL OR max_users > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
