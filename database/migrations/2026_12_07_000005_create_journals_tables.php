<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnal dan baris jurnal (PRD 6.1, 13).
 *
 * Pengaman di tingkat database (PRD 2.3–2.4), selain validasi di JournalService:
 * - Jurnal posted/void wajib seimbang saat commit (constraint trigger DEFERRABLE).
 * - Jurnal posted/void tidak boleh dihapus atau diubah, kecuali posted → void (pembalikan).
 * - Baris jurnal hanya boleh ditambah/diubah/dihapus selama jurnal masih draft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('period_id')->nullable()->constrained()->restrictOnDelete();
            // Diisi saat posting; draft belum bernomor.
            $table->string('number', 50)->nullable();
            $table->date('date');
            $table->text('description');
            $table->string('reference', 100)->nullable();
            $table->string('origin', 20);
            $table->string('status', 10)->default('draft');
            $table->nullableMorphs('source');
            $table->decimal('total_amount', 20, 2)->default(0);
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            // Pada jurnal pembalik: jurnal asli yang dibalik.
            $table->foreignId('reversed_journal_id')->nullable()->constrained('journals')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'branch_id', 'date']);
        });

        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_status_check CHECK (status IN ('draft', 'posted', 'void'))");
        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_origin_check CHECK (origin IN ('manual', 'opening_balance', 'reversal', 'document'))");
        DB::statement('ALTER TABLE journals ADD CONSTRAINT journals_total_amount_check CHECK (total_amount >= 0)');
        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_posted_fields_check CHECK (status = 'draft' OR (number IS NOT NULL AND period_id IS NOT NULL AND posted_at IS NOT NULL))");
        DB::statement("ALTER TABLE journals ADD CONSTRAINT journals_void_reason_check CHECK (status <> 'void' OR (void_reason IS NOT NULL AND voided_at IS NOT NULL))");

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            // Salinan tanggal jurnal untuk index laporan (PRD 12.4).
            $table->date('date');
            $table->smallInteger('line_no');
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->string('memo', 255)->nullable();
            $table->nullableMorphs('partner');
            $table->timestamps();

            $table->index(['company_id', 'account_id', 'date']);
            $table->index(['company_id', 'branch_id', 'date']);
        });

        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_amount_check CHECK (debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0))');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_not_zero_check CHECK (debit > 0 OR credit > 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION lumbung_journal_check_balanced() RETURNS trigger AS $$
            DECLARE
                v_status text;
                v_debit numeric(20, 2);
                v_credit numeric(20, 2);
                v_lines integer;
            BEGIN
                SELECT status INTO v_status FROM journals WHERE id = NEW.id;

                IF v_status IS NULL OR v_status = 'draft' THEN
                    RETURN NULL;
                END IF;

                SELECT COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0), COUNT(*)
                  INTO v_debit, v_credit, v_lines
                  FROM journal_lines
                 WHERE journal_id = NEW.id;

                IF v_lines < 2 OR v_debit = 0 OR v_debit <> v_credit THEN
                    RAISE EXCEPTION 'Jurnal % tidak seimbang: debit %, kredit %, % baris.', NEW.id, v_debit, v_credit, v_lines
                        USING ERRCODE = '23514';
                END IF;

                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER journals_must_balance
                AFTER INSERT OR UPDATE OF status ON journals
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION lumbung_journal_check_balanced();

            CREATE OR REPLACE FUNCTION lumbung_journal_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'draft' THEN
                        RAISE EXCEPTION 'Jurnal % berstatus % tidak boleh dihapus.', OLD.number, OLD.status
                            USING ERRCODE = '55000';
                    END IF;

                    RETURN OLD;
                END IF;

                IF OLD.status = 'draft' THEN
                    RETURN NEW;
                END IF;

                IF OLD.status = 'posted' AND NEW.status = 'void'
                   AND (NEW.company_id, NEW.branch_id, NEW.period_id, NEW.number, NEW.date, NEW.description,
                        NEW.reference, NEW.origin, NEW.source_type, NEW.source_id, NEW.total_amount,
                        NEW.posted_at, NEW.posted_by, NEW.reversed_journal_id)
                       IS NOT DISTINCT FROM
                       (OLD.company_id, OLD.branch_id, OLD.period_id, OLD.number, OLD.date, OLD.description,
                        OLD.reference, OLD.origin, OLD.source_type, OLD.source_id, OLD.total_amount,
                        OLD.posted_at, OLD.posted_by, OLD.reversed_journal_id) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'Jurnal % berstatus % tidak boleh diubah.', OLD.number, OLD.status
                    USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journals_guard
                BEFORE UPDATE OR DELETE ON journals
                FOR EACH ROW EXECUTE FUNCTION lumbung_journal_guard();

            CREATE OR REPLACE FUNCTION lumbung_journal_lines_guard() RETURNS trigger AS $$
            DECLARE
                v_status text;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') THEN
                    SELECT status INTO v_status FROM journals WHERE id = OLD.journal_id;

                    IF v_status IS NOT NULL AND v_status <> 'draft' THEN
                        RAISE EXCEPTION 'Baris jurnal % berstatus % tidak boleh diubah.', OLD.journal_id, v_status
                            USING ERRCODE = '55000';
                    END IF;
                END IF;

                IF TG_OP IN ('INSERT', 'UPDATE') THEN
                    SELECT status INTO v_status FROM journals WHERE id = NEW.journal_id;

                    IF v_status IS NOT NULL AND v_status <> 'draft' THEN
                        RAISE EXCEPTION 'Baris tidak boleh ditambahkan ke jurnal % berstatus %.', NEW.journal_id, v_status
                            USING ERRCODE = '55000';
                    END IF;

                    RETURN NEW;
                END IF;

                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journal_lines_guard
                BEFORE INSERT OR UPDATE OR DELETE ON journal_lines
                FOR EACH ROW EXECUTE FUNCTION lumbung_journal_lines_guard();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');

        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS lumbung_journal_lines_guard();
            DROP FUNCTION IF EXISTS lumbung_journal_guard();
            DROP FUNCTION IF EXISTS lumbung_journal_check_balanced();
            SQL);
    }
};
