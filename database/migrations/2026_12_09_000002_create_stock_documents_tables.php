<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen persediaan: penyesuaian & saldo awal stok (ADJ), transfer antar gudang (ST), stok opname (OP).
 * Status draft → posted (void di Fase 8, D-045).
 */
return new class extends Migration
{
    public function up(): void
    {
        $header = function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 50)->nullable();
            $table->date('date');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
        };

        $footer = function (Blueprint $table): void {
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('draft');
            $table->foreignId('journal_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'date']);
        };

        Schema::create('stock_adjustments', function (Blueprint $table) use ($header, $footer): void {
            $header($table);
            $table->string('kind', 10);
            $footer($table);
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('direction', 3);
            $table->decimal('quantity', 20, 4);
            $table->decimal('ratio', 20, 4);
            $table->decimal('base_quantity', 20, 4);
            // Biaya per satuan yang dipilih (barang masuk). Kosong = biaya rata-rata saat itu.
            $table->decimal('unit_cost', 20, 6)->nullable();
            $table->decimal('total_cost', 20, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table) use ($header, $footer): void {
            $header($table);
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $footer($table);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 20, 4);
            $table->decimal('ratio', 20, 4);
            $table->decimal('base_quantity', 20, 4);
            $table->decimal('total_cost', 20, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opnames', function (Blueprint $table) use ($header, $footer): void {
            $header($table);
            $footer($table);
        });

        Schema::create('stock_opname_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->integer('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Semua qty opname dalam satuan dasar produk (D-050).
            $table->decimal('system_quantity', 20, 4)->default(0);
            $table->decimal('physical_quantity', 20, 4);
            $table->decimal('difference', 20, 4)->nullable();
            $table->decimal('unit_cost', 20, 6)->nullable();
            $table->decimal('total_cost', 20, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        foreach (['stock_adjustments', 'stock_transfers', 'stock_opnames'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft', 'posted'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_posted_check CHECK (status = 'draft' OR (number IS NOT NULL AND posted_at IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX {$table}_company_id_number_unique ON {$table} (company_id, number) WHERE number IS NOT NULL");
        }

        DB::statement("ALTER TABLE stock_adjustments ADD CONSTRAINT stock_adjustments_kind_check CHECK (kind IN ('opening', 'adjustment'))");
        DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfers_warehouses_check CHECK (warehouse_id <> to_warehouse_id)');
        DB::statement("ALTER TABLE stock_adjustment_lines ADD CONSTRAINT stock_adjustment_lines_check CHECK (direction IN ('in', 'out') AND quantity > 0 AND ratio > 0 AND base_quantity > 0 AND (unit_cost IS NULL OR unit_cost >= 0))");
        DB::statement('ALTER TABLE stock_transfer_lines ADD CONSTRAINT stock_transfer_lines_check CHECK (quantity > 0 AND ratio > 0 AND base_quantity > 0)');
        DB::statement('ALTER TABLE stock_opname_lines ADD CONSTRAINT stock_opname_lines_check CHECK (physical_quantity >= 0 AND (unit_cost IS NULL OR unit_cost >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_lines');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
    }
};
