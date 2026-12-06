<?php

declare(strict_types=1);

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Journal;
use App\Domain\CashBank\Actions\DeleteCashTransactionAction;
use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\CashBank\Models\CashTransaction;
use App\Domain\CashBank\Services\CashBalanceService;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Models\Plan;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/*
 * PRD 7.4 & AC Fase 7: kas masuk, kas keluar (PPN Masukan & potong PPh), transfer (termasuk antar cabang).
 * Setiap transaksi menghasilkan jurnal seimbang dengan branch_id yang benar.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
});

/**
 * Baris jurnal beserta kode cabang: [akun, debit, kredit, cabang].
 *
 * @return list<array{0: string, 1: string, 2: string, 3: string}>
 */
function cashJournalRows(?Journal $journal): array
{
    return $journal->lines()->with(['account', 'branch'])->orderBy('id')->get()
        ->map(fn ($line): array => [$line->account->code, $line->debit->toDecimalString(), $line->credit->toDecimalString(), $line->branch->code])
        ->all();
}

function expectBalanced(CashTransaction $transaction): void
{
    $journal = $transaction->journal;
    $debit = Money::sum($journal->lines->map(fn ($line) => $line->debit));
    $credit = Money::sum($journal->lines->map(fn ($line) => $line->credit));

    expect($debit->isEqualTo($credit))->toBeTrue()
        ->and($journal->status->value)->toBe('posted')
        ->and($journal->source_type)->toBe($transaction->getMorphClass())
        ->and($journal->source_id)->toBe($transaction->id)
        ->and($journal->reference)->toBe($transaction->number);
}

it('memposting kas masuk multi-baris ke rekening bank', function () {
    $draft = $this->draftCash(CashTransactionType::In, [
        ['account' => '7-1000', 'amount' => '150000', 'description' => 'Bunga deposito'],
        ['account' => '3-1000', 'amount' => '5000000', 'description' => 'Setoran modal'],
    ], ['cash_bank_account_id' => $this->cashBankId('1-1201'), 'counterparty' => 'Bank Mandiri']);

    expect($draft->status)->toBe(SalesDocumentStatus::Draft)
        ->and($draft->amount->toDecimalString())->toBe('5150000.00')
        ->and($draft->number)->toBeNull();

    $posted = $this->postCash($draft);

    expect($posted->number)->toBe('CI/PST/2026/12/00001')
        ->and($posted->status)->toBe(SalesDocumentStatus::Posted)
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['1-1201', '5150000.00', '0.00', 'PST'],
            ['7-1000', '0.00', '150000.00', 'PST'],
            ['3-1000', '0.00', '5000000.00', 'PST'],
        ]);
    expectBalanced($posted);
});

it('memposting kas keluar tanpa pajak', function () {
    $posted = $this->cashOut([
        ['account' => '6-3000', 'amount' => '450000', 'description' => 'Listrik Desember'],
        ['account' => '6-3000', 'amount' => '50000', 'description' => 'Air'],
    ], ['counterparty' => 'PLN']);

    expect($posted->number)->toBe('CO/PST/2026/12/00001')
        ->and($posted->amount->toDecimalString())->toBe('500000.00')
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['6-3000', '500000.00', '0.00', 'PST'],
            ['1-1101', '0.00', '500000.00', 'PST'],
        ]);
    expectBalanced($posted);
});

it('mencatat PPN Masukan di kas keluar bila supplier PKP', function () {
    $this->makePkp();
    $vendor = $this->supplier('SUP-01', ['is_pkp' => true]);

    $posted = $this->cashOut([
        ['account' => '6-3000', 'amount' => '1000000', 'is_vat_applicable' => true],
        ['account' => '6-4000', 'amount' => '25000', 'is_vat_applicable' => false],
    ], ['supplier_id' => $vendor->id, 'vat_rate_id' => $this->taxRateId('PPN12'), 'tax_invoice_number' => '010.000-26.00000001']);

    expect($posted->vat->toDecimalString())->toBe('110000.00')
        ->and($posted->amount->toDecimalString())->toBe('1135000.00')
        ->and($posted->vat_capitalized)->toBeFalse()
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['6-3000', '1000000.00', '0.00', 'PST'],
            ['6-4000', '25000.00', '0.00', 'PST'],
            ['1-1500', '110000.00', '0.00', 'PST'],
            ['1-1101', '0.00', '1135000.00', 'PST'],
        ])
        ->and($posted->taxes()->sole()->amount->toDecimalString())->toBe('110000.00');

    $vatLine = $posted->journal->lines()->where('account_id', $this->accountId('1-1500'))->sole();
    expect($vatLine->partner_id)->toBe($vendor->id);
    expectBalanced($posted);
});

it('menghitung PPN dari harga termasuk PPN', function () {
    $this->makePkp();
    $vendor = $this->supplier('SUP-01', ['is_pkp' => true]);

    $posted = $this->cashOut([['account' => '6-3000', 'amount' => '111000', 'is_vat_applicable' => true]], [
        'supplier_id' => $vendor->id, 'vat_rate_id' => $this->taxRateId('PPN12'), 'prices_include_vat' => true,
    ]);

    expect($posted->dpp->toDecimalString())->toBe('100000.00')
        ->and($posted->vat->toDecimalString())->toBe('11000.00')
        ->and($posted->amount->toDecimalString())->toBe('111000.00');
    expectBalanced($posted);
});

it('membebankan PPN ke akun baris bila perusahaan tidak PKP', function () {
    $vendor = $this->supplier('SUP-01', ['is_pkp' => true]);

    $posted = $this->cashOut([['account' => '6-3000', 'amount' => '1000000', 'is_vat_applicable' => true]], [
        'supplier_id' => $vendor->id, 'vat_rate_id' => $this->taxRateId('PPN12'),
    ]);

    expect($posted->vat_capitalized)->toBeTrue()
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['6-3000', '1110000.00', '0.00', 'PST'],
            ['1-1101', '0.00', '1110000.00', 'PST'],
        ]);
});

it('tidak memungut PPN dari supplier bukan PKP', function () {
    $this->makePkp();
    $vendor = $this->supplier('SUP-02', ['is_pkp' => false]);

    $posted = $this->cashOut([['account' => '6-3000', 'amount' => '200000', 'is_vat_applicable' => true]], [
        'supplier_id' => $vendor->id, 'vat_rate_id' => $this->taxRateId('PPN12'),
    ]);

    expect($posted->vat->toDecimalString())->toBe('0.00')
        ->and($posted->vat_rate_id)->toBeNull()
        ->and($posted->amount->toDecimalString())->toBe('200000.00');
});

it('memotong PPh 23, PPh 4(2), dan PPh 21 tarif tetap dari baris yang ditandai', function () {
    $vendor = $this->supplier('SUP-03');

    $pph23 = $this->cashOut([
        ['account' => '6-9000', 'amount' => '2000000', 'description' => 'Jasa konsultan', 'is_withholding_applicable' => true],
        ['account' => '6-4000', 'amount' => '100000', 'description' => 'Transport'],
    ], ['supplier_id' => $vendor->id, 'withholding_rate_id' => $this->taxRateId('PPH23-2')]);

    expect($pph23->withholding->toDecimalString())->toBe('40000.00')
        ->and($pph23->amount->toDecimalString())->toBe('2060000.00')
        ->and(cashJournalRows($pph23->journal))->toEqualCanonicalizing([
            ['6-9000', '2000000.00', '0.00', 'PST'],
            ['6-4000', '100000.00', '0.00', 'PST'],
            ['2-1400', '0.00', '40000.00', 'PST'],
            ['1-1101', '0.00', '2060000.00', 'PST'],
        ]);
    expectBalanced($pph23);

    $sewa = $this->cashOut([['account' => '6-2000', 'amount' => '10000000', 'is_withholding_applicable' => true]], [
        'supplier_id' => $vendor->id, 'withholding_rate_id' => $this->taxRateId('PPH4-2-SEWA'), 'cash_bank_account_id' => $this->cashBankId('1-1201'),
    ]);

    expect(cashJournalRows($sewa->journal))->toEqualCanonicalizing([
        ['6-2000', '10000000.00', '0.00', 'PST'],
        ['2-1500', '0.00', '1000000.00', 'PST'],
        ['1-1201', '0.00', '9000000.00', 'PST'],
    ]);

    TaxRate::query()->create(['code' => 'PPH21-5', 'name' => 'PPh 21 tarif tetap 5%', 'type' => 'pph21', 'rate' => '5']);
    $pph21 = $this->cashOut([['account' => '6-1000', 'amount' => '3000000', 'is_withholding_applicable' => true]], [
        'supplier_id' => $vendor->id, 'withholding_rate_id' => $this->taxRateId('PPH21-5'),
    ]);

    expect(cashJournalRows($pph21->journal))->toEqualCanonicalizing([
        ['6-1000', '3000000.00', '0.00', 'PST'],
        ['2-1300', '0.00', '150000.00', 'PST'],
        ['1-1101', '0.00', '2850000.00', 'PST'],
    ]);
});

it('memposting transfer dengan biaya admin bank', function () {
    $draft = $this->draftTransfer('1-1201', '1-1101', '1000000', ['fee' => '6500']);
    expect($draft->to_branch_id)->toBe($this->branchId());

    $posted = $this->postCash($draft);

    expect($posted->number)->toBe('TRF/PST/2026/12/00001')
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['1-1101', '1000000.00', '0.00', 'PST'],
            ['6-6000', '6500.00', '0.00', 'PST'],
            ['1-1201', '0.00', '1006500.00', 'PST'],
        ]);
    expectBalanced($posted);
});

it('memposting transfer antar cabang dengan cabang per baris jurnal dan saldo per cabang', function () {
    $bandung = $this->bandungBranch();
    $this->cashIn([['account' => '3-1000', 'amount' => '10000000']], ['cash_bank_account_id' => $this->cashBankId('1-1201')]);

    $posted = $this->postCash($this->draftTransfer('1-1201', '1-1103', '2000000', ['to_branch_id' => $bandung->id, 'fee' => '2500']));

    expect($posted->journal->branch_id)->toBe($this->branchId())
        ->and(cashJournalRows($posted->journal))->toEqualCanonicalizing([
            ['1-1103', '2000000.00', '0.00', 'BDG'],
            ['6-6000', '2500.00', '0.00', 'PST'],
            ['1-1201', '0.00', '2002500.00', 'PST'],
        ]);
    expectBalanced($posted);

    // Arah sebaliknya: asal Kas Bandung (BDG), tujuan rekening bersama di PST; nomor mengikuti cabang asal.
    $back = $this->postCash($this->draftTransfer('1-1103', '1-1201', '500000', ['branch_id' => $bandung->id, 'to_branch_id' => $this->branchId()]));
    expect($back->number)->toBe('TRF/BDG/2026/12/00001')
        ->and(cashJournalRows($back->journal))->toEqualCanonicalizing([
            ['1-1201', '500000.00', '0.00', 'PST'],
            ['1-1103', '0.00', '500000.00', 'BDG'],
        ]);

    $balances = app(CashBalanceService::class)->balances($this->owner, CarbonImmutable::parse('2026-12-31'));
    $byKey = collect($balances['rows'])->mapWithKeys(fn (array $row): array => [$row['code'].'@'.($row['branch'] ?? '-') => $row['balance']->toDecimalString()]);

    expect($byKey->all())->toMatchArray([
        '1-1101@-' => '0.00',
        '1-1201@Pusat' => '8497500.00',
        '1-1103@Bandung' => '1500000.00',
    ])->and($balances['total']->toDecimalString())->toBe('9997500.00');

    $bandungOnly = app(CashBalanceService::class)->balances($this->owner, CarbonImmutable::parse('2026-12-31'), $bandung->id);
    expect($bandungOnly['total']->toDecimalString())->toBe('1500000.00');

    $beforeTransfer = app(CashBalanceService::class)->balances($this->owner, CarbonImmutable::parse('2026-12-09'));
    expect($beforeTransfer['total']->toDecimalString())->toBe('0.00');
});

it('mengubah dan menghapus draft, tapi dokumen posted final', function () {
    $draft = $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '100000']]);

    $updated = app(SaveCashTransactionAction::class)->execute($this->owner, CashTransactionType::Out, [
        'date' => '2026-12-11',
        'branch_id' => $this->branchId(),
        'cash_bank_account_id' => $this->cashBankId(),
        'lines' => [['account_id' => $this->accountId('6-4000'), 'amount' => '75000']],
    ], $draft);

    expect($updated->id)->toBe($draft->id)
        ->and($updated->lines()->sole()->account_id)->toBe($this->accountId('6-4000'))
        ->and($updated->amount->toDecimalString())->toBe('75000.00');

    app(DeleteCashTransactionAction::class)->execute($this->owner, $updated);
    expect(CashTransaction::query()->count())->toBe(0);

    $posted = $this->cashOut([['account' => '6-3000', 'amount' => '100000']]);

    expect(fn () => $this->postCash($posted))->toThrow(CashBankException::class, 'sudah diposting')
        ->and(fn () => app(DeleteCashTransactionAction::class)->execute($this->owner, $posted))->toThrow(CashBankException::class)
        ->and(fn () => app(SaveCashTransactionAction::class)->execute($this->owner, CashTransactionType::Out, [], $posted))->toThrow(CashBankException::class);
});

it('menolak input yang tidak valid', function (Closure $call, string $message) {
    $bandung = $this->bandungBranch();
    $this->bandung = $bandung;

    expect(fn () => $call->call($this))->toThrow(CashBankException::class, $message);
})->with([
    'akun kas di baris' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '1-1201', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'akun piutang' => [fn () => $this->draftCash(CashTransactionType::In, [['account' => '1-1300', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'akun utang' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '2-1100', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'akun persediaan' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '1-1400', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'uang muka' => [fn () => $this->draftCash(CashTransactionType::In, [['account' => '2-1700', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'laba tahun berjalan' => [fn () => $this->draftCash(CashTransactionType::In, [['account' => '3-4000', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'akun header' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6', 'amount' => '1000']]), 'tidak bisa dipakai'],
    'nominal nol' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '0']]), 'harus lebih dari 0'],
    'tanpa baris' => [fn () => $this->draftCash(CashTransactionType::Out, []), 'minimal satu baris'],
    'pajak tanpa supplier' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000', 'is_withholding_applicable' => true]], ['withholding_rate_id' => $this->taxRateId('PPH23-2')]), 'Pilih supplier'],
    'PPh tanpa baris ditandai' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000']], ['supplier_id' => $this->supplier()->id, 'withholding_rate_id' => $this->taxRateId('PPH23-2')]), 'Centang PPh'],
    'PPN sebagai PPh' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000']], ['supplier_id' => $this->supplier()->id, 'withholding_rate_id' => $this->taxRateId('PPN12')]), 'Tarif pajak tidak valid'],
    'rekening cabang lain' => [fn () => $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000']], ['cash_bank_account_id' => $this->cashBankId('1-1103')]), 'Rekening kas/bank tidak valid'],
    'transfer ke rekening sama' => [fn () => $this->draftTransfer('1-1101', '1-1101', '1000'), 'tidak boleh sama'],
    'transfer tujuan beda cabang' => [fn () => $this->draftTransfer('1-1101', '1-1103', '1000'), 'Rekening tujuan tidak valid'],
    'transfer nol' => [fn () => $this->draftTransfer('1-1101', '1-1201', '0'), 'harus lebih dari 0'],
    'biaya admin negatif' => [fn () => $this->draftTransfer('1-1101', '1-1201', '1000', ['fee' => '-5']), 'tidak boleh negatif'],
]);

it('menolak posting di periode tertutup', function () {
    $draft = $this->draftCash(CashTransactionType::Out, [['account' => '6-3000', 'amount' => '1000']]);
    Period::query()->where('starts_on', '<=', '2026-12-10')->where('ends_on', '>=', '2026-12-10')->update(['status' => PeriodStatus::Closed->value]);

    expect(fn () => $this->postCash($draft))->toThrow(AccountingException::class);
    expect($draft->fresh()->status)->toBe(SalesDocumentStatus::Draft);
});
