<?php

declare(strict_types=1);

use App\Domain\CashBank\Actions\CreateTransactionFromBankLineAction;
use App\Domain\CashBank\Actions\SaveBankReconciliationAction;
use App\Domain\CashBank\Actions\VoidCashTransactionAction;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Enums\BankTransactionKind;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankReconciliation;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\CashBank\Services\BankRuleSuggester;
use App\Domain\CashBank\Services\ReconciliationService;
use App\Domain\Sales\Actions\PostSalesInvoiceAction;
use App\Domain\Sales\Actions\SaveSalesInvoiceAction;
use App\Domain\Sales\Models\Payment;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/*
 * PRD 10.2: pencocokan otomatis/manual (D-095), buat transaksi dari mutasi, aturan bank, dan rekonsiliasi (D-096).
 */

beforeEach(function () {
    Storage::fake(config('import.disk'));
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->bank = CashBankAccount::query()->findOrFail($this->cashBankId('1-1201'));
    $this->bankIn = fn (string $date, string $amount, string $account = '4-9000') => $this->cashIn([['account' => $account, 'amount' => $amount]], ['date' => $date, 'cash_bank_account_id' => $this->bank->id]);
    $this->bankOut = fn (string $date, string $amount, string $account = '6-9000') => $this->cashOut([['account' => $account, 'amount' => $amount]], ['date' => $date, 'cash_bank_account_id' => $this->bank->id]);
    $this->line = fn (string $description): BankStatementLine => BankStatementLine::query()->where('description', $description)->sole();
});

it('mencocokkan otomatis nominal & arah sama dalam ±3 hari dengan tanggal terdekat', function () {
    $near = ($this->bankIn)('2026-12-03', '500000');
    ($this->bankIn)('2026-12-01', '500000');
    ($this->bankOut)('2026-12-02', '500000');
    ($this->bankIn)('2026-12-10', '750000');

    $statement = $this->importStatement([
        ['04/12/2026', 'SETORAN A', '500.000,00'],
        ['04/12/2026', 'SETORAN B', '750.000,00'],
    ]);

    $a = ($this->line)('SETORAN A');

    expect($statement->matched_count)->toBe(1)
        ->and($a->status)->toBe(BankLineStatus::Matched)
        ->and($a->journalLine->journal->source_id)->toBe($near->id)
        ->and($a->source_type)->toBe($near->getMorphClass())
        ->and(($this->line)('SETORAN B')->status)->toBe(BankLineStatus::Unmatched);
});

it('dua kandidat sama dekat dibiarkan untuk dicocokkan manual', function () {
    ($this->bankOut)('2026-12-03', '100000');
    $later = ($this->bankOut)('2026-12-05', '100000');

    $this->importStatement([['04/12/2026', 'TRF', '', '100.000,00']]);
    $line = ($this->line)('TRF');
    $matcher = app(BankMatcher::class);

    expect($line->status)->toBe(BankLineStatus::Unmatched)
        ->and($matcher->candidates($line)->count())->toBe(2);

    $journalLineId = $matcher->candidates($line)->first(fn ($candidate) => $candidate->journal->source_id === $later->id)->id;
    $matcher->match($this->owner, $line, $journalLineId);

    expect($line->fresh()->status)->toBe(BankLineStatus::Matched)
        ->and($line->fresh()->matched_by)->toBe($this->owner->id)
        ->and(fn () => $matcher->match($this->owner, $line->fresh(), $journalLineId))->toThrow(BankException::class, 'sudah dicocokkan');
});

it('manual match menolak nominal berbeda dan jurnal yang sudah dipakai', function () {
    $cash = ($this->bankOut)('2026-12-03', '100000');
    $this->importStatement([['03/12/2026', 'A', '', '100.000,00'], ['03/12/2026', 'B', '', '99.000,00']]);
    $used = ($this->line)('A')->journal_line_id;

    expect($used)->not->toBeNull()
        ->and(fn () => app(BankMatcher::class)->match($this->owner, ($this->line)('B'), $used))->toThrow(BankException::class, 'tidak bisa dicocokkan');
});

it('kecocokan dengan transaksi yang di-void dilepas kembali', function () {
    $cash = ($this->bankIn)('2026-12-03', '200000');
    $this->importStatement([['03/12/2026', 'SETOR', '200.000,00']]);
    expect(($this->line)('SETOR')->status)->toBe(BankLineStatus::Matched);

    app(VoidCashTransactionAction::class)->execute($this->owner, $cash, 'Salah input');
    app(BankMatcher::class)->autoMatch($this->bank);

    expect(($this->line)('SETOR')->status)->toBe(BankLineStatus::Unmatched)
        ->and(($this->line)('SETOR')->journal_line_id)->toBeNull();
});

it('membuat kas keluar dari mutasi dengan saran akun dari aturan bank', function () {
    $this->importStatement([['05/12/2026', 'BIAYA ADM BULANAN', '', '15.000,00']]);
    $line = ($this->line)('BIAYA ADM BULANAN');
    $rule = app(BankRuleSuggester::class)->suggest($line);

    expect($rule->account->code)->toBe('6-6000');

    app(CreateTransactionFromBankLineAction::class)->execute($this->owner, $line, BankTransactionKind::CashOut, [
        'branch_id' => $this->branchId(),
        'account_id' => $rule->account_id,
    ]);

    $line->refresh();
    $cash = CashTransaction::query()->sole();

    expect($line->status)->toBe(BankLineStatus::Created)
        ->and($line->source_id)->toBe($cash->id)
        ->and($cash->status->value)->toBe('posted')
        ->and($cash->date->toDateString())->toBe('2026-12-05')
        ->and($cash->amount->toDecimalString())->toBe('15000.00')
        ->and(fn () => app(CreateTransactionFromBankLineAction::class)->execute($this->owner, $line, BankTransactionKind::CashOut, ['branch_id' => $this->branchId(), 'account_id' => $rule->account_id]))
        ->toThrow(BankException::class, 'sudah dicocokkan')
        ->and(fn () => app(CreateTransactionFromBankLineAction::class)->execute($this->owner, $line, BankTransactionKind::CashIn, []))
        ->toThrow(BankException::class);
});

it('membuat penerimaan pelanggan dengan alokasi faktur dan sisanya menjadi uang muka', function () {
    $customer = $this->customer();
    $invoice = app(PostSalesInvoiceAction::class)->execute($this->owner, app(SaveSalesInvoiceAction::class)->execute($this->owner, [
        'kind' => 'opening', 'date' => '2026-12-01', 'customer_id' => $customer->id, 'branch_id' => $this->branchId(), 'opening_amount' => '300000',
    ]));
    $this->importStatement([['06/12/2026', 'TRF DARI PELANGGAN', '400.000,00']]);

    app(CreateTransactionFromBankLineAction::class)->execute($this->owner, ($this->line)('TRF DARI PELANGGAN'), BankTransactionKind::Receipt, [
        'branch_id' => $this->branchId(),
        'customer_id' => $customer->id,
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => '300000', 'withholding' => '0']],
    ]);

    $payment = Payment::query()->sole();

    expect(($this->line)('TRF DARI PELANGGAN')->status)->toBe(BankLineStatus::Created)
        ->and($invoice->fresh()->amount_paid->toDecimalString())->toBe('300000.00')
        ->and($payment->deposit_remaining->toDecimalString())->toBe('100000.00');
});

it('rekonsiliasi seimbang setelah semua cocok dan hanya disimpan bila selisih nol', function () {
    ($this->bankIn)('2026-12-01', '1000000', '3-1000');
    ($this->bankOut)('2026-12-02', '200000');
    $outstanding = ($this->bankOut)('2026-12-09', '50000');

    $this->importStatement([
        ['01/12/2026', 'SETORAN MODAL', '1.000.000,00', '', '1.000.000,00'],
        ['02/12/2026', 'TRF KELUAR', '', '200.000,00', '800.000,00'],
        ['08/12/2026', 'BIAYA ADM', '', '10.000,00', '790.000,00'],
        ['08/12/2026', 'BUNGA', '2.500,00', '', '792.500,00'],
    ]);

    $service = app(ReconciliationService::class);
    $report = $service->report($this->bank, CarbonImmutable::parse('2026-12-10'));

    expect($report->bankBalance->toDecimalString())->toBe('792500.00')
        ->and($report->bankBalanceFromStatement)->toBeTrue()
        ->and($report->bookBalance->toDecimalString())->toBe('750000.00')
        ->and($report->bankOnly->count())->toBe(2)
        ->and($report->bookOnly->pluck('journal.source_id')->all())->toBe([$outstanding->id])
        ->and($report->difference()->toDecimalString())->toBe('0.00');

    // Selisih nol pun boleh disimpan walau ada item rekonsiliasi; tetapi buat transaksinya dulu agar buku benar.
    foreach (['BIAYA ADM' => BankTransactionKind::CashOut, 'BUNGA' => BankTransactionKind::CashIn] as $description => $kind) {
        $line = ($this->line)($description);
        app(CreateTransactionFromBankLineAction::class)->execute($this->owner, $line, $kind, [
            'branch_id' => $this->branchId(),
            'account_id' => app(BankRuleSuggester::class)->suggest($line)->account_id,
        ]);
    }

    $report = $service->report($this->bank, CarbonImmutable::parse('2026-12-10'));

    expect($report->bankOnly)->toBeEmpty()
        ->and($report->bookBalance->toDecimalString())->toBe('742500.00')
        ->and($report->bookOnlyOut->toDecimalString())->toBe('50000.00')
        ->and($report->isBalanced())->toBeTrue();

    $saved = app(SaveBankReconciliationAction::class)->execute($this->owner, $this->bank->id, '2026-12-10');

    expect($saved->difference->toDecimalString())->toBe('0.00')
        ->and($saved->book_only_out->toDecimalString())->toBe('50000.00')
        ->and(fn () => app(SaveBankReconciliationAction::class)->execute($this->owner, $this->bank->id, '2026-12-10'))->toThrow(BankException::class, 'sudah direkonsiliasi');
});

it('rekonsiliasi yang belum seimbang atau tanpa saldo bank ditolak', function () {
    ($this->bankIn)('2026-12-01', '1000000', '3-1000');
    $this->importStatement([['01/12/2026', 'SETORAN', '1.000.000,00']]);

    expect(fn () => app(SaveBankReconciliationAction::class)->execute($this->owner, $this->bank->id, '2026-12-10'))->toThrow(BankException::class, 'saldo menurut rekening koran')
        ->and(fn () => app(SaveBankReconciliationAction::class)->execute($this->owner, $this->bank->id, '2026-12-10', '999000'))->toThrow(BankException::class, 'selisih -1000.00')
        ->and(app(SaveBankReconciliationAction::class)->execute($this->owner, $this->bank->id, '2026-12-10', '1000000')->bank_balance->toDecimalString())->toBe('1000000.00')
        ->and(BankReconciliation::query()->count())->toBe(1);
});

it('admin bisa impor mutasi tetapi tidak bisa mencocokkan atau merekonsiliasi', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin, [$this->branchId()]);
    $accountant = $this->addMember($this->company, CompanyRole::Accountant, [$this->branchId()]);
    $this->importStatement([['05/12/2026', 'BIAYA ADM', '', '1.000,00']], user: $admin);
    $line = ($this->line)('BIAYA ADM');

    expect(fn () => app(CreateTransactionFromBankLineAction::class)->execute($admin, $line, BankTransactionKind::CashOut, ['branch_id' => $this->branchId(), 'account_id' => $this->accountId('6-6000')]))
        ->toThrow(BankException::class, 'tidak berwenang')
        ->and(fn () => app(SaveBankReconciliationAction::class)->execute($admin, $this->bank->id, '2026-12-10', '0'))->toThrow(BankException::class, 'tidak berwenang')
        ->and($admin->can('reconcile', $line))->toBeFalse()
        ->and($accountant->can('reconcile', $line))->toBeTrue();
});
