<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger stok perpetual dengan rata-rata tertimbang bergerak per produk per gudang (PRD 7.6, D-043).
 *
 * Qty DECIMAL(20,4), biaya per unit DECIMAL(20,6), nilai DECIMAL(20,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('type', 20);
            $table->decimal('qty_in', 20, 4)->default(0);
            $table->decimal('qty_out', 20, 4)->default(0);
            $table->decimal('unit_cost', 20, 6)->default(0);
            $table->decimal('total_cost', 20, 2)->default(0);
            $table->decimal('balance_qty', 20, 4)->default(0);
            $table->decimal('balance_value', 20, 2)->default(0);
            $table->decimal('avg_cost', 20, 6)->default(0);
            $table->morphs('source');
            $table->bigInteger('source_line_id')->nullable();
            // Akun untuk jurnal koreksi saat biaya dihitung ulang (D-046).
            $table->foreignId('inventory_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('counter_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('counter_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            // Mutasi transfer masuk menunjuk mutasi transfer keluar pasangannya (biayanya mengikuti).
            $table->foreignId('paired_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'product_id', 'warehouse_id', 'date', 'id'], 'stock_movements_ledger_index');
            $table->index(['company_id', 'warehouse_id', 'date']);
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('opening', 'adjustment', 'opname', 'transfer_in', 'transfer_out'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_check CHECK (qty_in >= 0 AND qty_out >= 0 AND (qty_in > 0) <> (qty_out > 0))');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_cost_check CHECK (unit_cost >= 0 AND total_cost >= 0 AND avg_cost >= 0)');

        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 20, 4)->default(0);
            $table->decimal('avg_cost', 20, 6)->default(0);
            $table->decimal('value', 20, 2)->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id']);
            $table->index(['company_id', 'warehouse_id']);
        });

        Schema::create('inventory_recalculations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->string('status', 10)->default('pending');
            $table->text('error')->nullable();
            $table->integer('corrections_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        DB::statement("ALTER TABLE inventory_recalculations ADD CONSTRAINT inventory_recalculations_status_check CHECK (status IN ('pending', 'running', 'done', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_recalculations');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_movements');
    }
};
