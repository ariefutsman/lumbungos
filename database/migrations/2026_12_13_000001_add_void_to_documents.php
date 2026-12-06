<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Void dokumen (PRD 8, D-087 s.d. D-090).
 *
 * - Semua dokumen transaksi mendapat status `void` beserta alasan, waktu, dan user yang membatalkan.
 * - Alokasi pelunasan/uang muka yang dibatalkan ditandai `voided_at` (dan `is_posted = false`).
 * - Mutasi stok tidak dihapus: void menulis mutasi pembalik (`type = void`) yang menunjuk mutasi aslinya.
 */
return new class extends Migration
{
    private const DOCUMENTS = [
        'sales_invoices',
        'sales_returns',
        'payments',
        'purchase_invoices',
        'purchase_returns',
        'cash_transactions',
        'stock_adjustments',
        'stock_transfers',
        'stock_opnames',
    ];

    private const MOVEMENT_TYPES = "'opening', 'adjustment', 'opname', 'transfer_in', 'transfer_out', 'sale', 'sales_return', 'purchase', 'purchase_return'";

    public function up(): void
    {
        foreach ([...self::DOCUMENTS, 'payment_allocations'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('void_reason', 255)->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        foreach (self::DOCUMENTS as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_status_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft', 'posted', 'void'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_void_check CHECK ((status = 'void') = (voided_at IS NOT NULL) AND (status <> 'void' OR void_reason IS NOT NULL))");
        }

        DB::statement('ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_void_check CHECK (voided_at IS NULL OR (is_posted = false AND void_reason IS NOT NULL))');

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('reversed_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('.self::MOVEMENT_TYPES.", 'void'))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_void_check CHECK ((type = 'void') = (reversed_movement_id IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_void_check');
        DB::statement("DELETE FROM stock_movements WHERE type = 'void'");
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('.self::MOVEMENT_TYPES.'))');

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reversed_movement_id');
        });

        DB::statement('ALTER TABLE payment_allocations DROP CONSTRAINT payment_allocations_void_check');

        foreach (self::DOCUMENTS as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_void_check");
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_status_check");
            DB::statement("UPDATE {$table} SET status = 'posted' WHERE status = 'void'");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ('draft', 'posted'))");
        }

        foreach ([...self::DOCUMENTS, 'payment_allocations'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('voided_by');
                $table->dropColumn(['void_reason', 'voided_at']);
            });
        }
    }
};
