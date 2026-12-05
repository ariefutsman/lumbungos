<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Produk dan konversi satuan (PRD 7.1). Uang DECIMAL(20,2), qty DECIMAL(20,4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 50);
            $table->string('name', 200);
            $table->string('type', 20);
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('sale_price', 20, 2)->default(0);
            $table->decimal('last_purchase_price', 20, 2)->default(0);
            $table->boolean('is_vat_applicable')->default(true);
            $table->decimal('min_stock', 20, 4)->default(0);
            $table->foreignId('sales_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('inventory_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('cogs_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'category_id']);
        });

        DB::statement("ALTER TABLE products ADD CONSTRAINT products_type_check CHECK (type IN ('stock', 'non_stock', 'service'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_amounts_check CHECK (sale_price >= 0 AND last_purchase_price >= 0 AND min_stock >= 0)');
        DB::statement('CREATE UNIQUE INDEX products_company_id_sku_unique ON products (company_id, sku) WHERE deleted_at IS NULL');

        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            // Jumlah satuan dasar dalam satu satuan ini (mis. 1 BOX = 12 PCS).
            $table->decimal('ratio', 20, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'unit_id']);
        });

        DB::statement('ALTER TABLE product_units ADD CONSTRAINT product_units_ratio_check CHECK (ratio > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('products');
    }
};
