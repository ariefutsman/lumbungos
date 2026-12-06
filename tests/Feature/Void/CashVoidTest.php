<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\CashBank\Actions\RefundDepositAction;
use App\Domain\CashBank\Actions\VoidCashTransactionAction;
use App\Domain\Sales\Actions\VoidSalesDocumentAction;
use App\Domain\Sales\Enums\SalesDocumentStatus;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Plan;
use Carbon\CarbonImmutable;

/*
 * PRD 8: void kas masuk/keluar/transfer; void pengembalian uang muka mengembalikan sisa uang muka (D-088).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
    $this->actingAs($this->owner);
    $this->inCompany($this->company);
    $this->void = fn (object $document) => app(VoidCashTransactionAction::class)->execute($this->owner, $document, 'Salah rekening');
    $this->balances = fn (): array => collect(app(LedgerService::class)->trialBalance(CarbonImmutable::parse('2026-12-31'))->rows)
        ->mapWithKeys(fn ($row): array => [$row->account->code => $row->balance->toDecimalString()])
        ->all();
});

it('void kas masuk, kas keluar ber-PPh, dan transfer antar cabang membalik semua jurnalnya', function () {
    $this->makePkp();
    $vendor = $this->supplier('SUP-01', ['is_pkp' => true]);
    $bandung = $this->bandungBranch();
    $documents = [
        $this->cashIn([['account' => '3-1000', 'amount' => '5000000']]),
        $this->cashOut([['account' => '6-9000', 'amount' => '1000000', 'is_vat_applicable' => true, 'is_withholding_applicable' => true]], [
            'supplier_id' => $vendor->id, 'vat_rate_id' => $this->taxRateId('PPN12'), 'withholding_rate_id' => $this->taxRateId('PPH23-2'),
        ]),
        $this->postCash($this->draftTransfer('1-1101', '1-1103', '250000', ['to_branch_id' => $bandung->id, 'fee' => '6500'])),
    ];

    foreach ($documents as $document) {
        ($this->void)($document);
        expect($document->fresh()->status)->toBe(SalesDocumentStatus::Void);
    }

    expect(($this->balances)())->toBe([]);
});

it('void pengembalian uang muka mengembalikan sisa uang muka sumbernya', function () {
    $receipt = $this->receive($this->customer(), '2026-12-10', '80000', []);
    $refund = app(RefundDepositAction::class)->execute($this->owner, $receipt, ['date' => '2026-12-12', 'cash_bank_account_id' => $this->cashBankId(), 'amount' => '30000']);

    expect(fn () => app(VoidSalesDocumentAction::class)->execute($this->owner, $receipt, 'x'))->toThrow(VoidException::class, 'dikembalikan tunai');

    ($this->void)($refund);
    expect($receipt->fresh()->deposit_remaining->toDecimalString())->toBe('80000.00');

    app(VoidSalesDocumentAction::class)->execute($this->owner, $receipt, 'Dobel input');
    expect(($this->balances)())->toBe([]);
});

it('kasir dan admin tidak bisa void kas', function () {
    $cash = $this->cashIn([['account' => '7-1000', 'amount' => '1000']]);
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);

    expect($cashier->can('void', $cash))->toBeFalse()
        ->and(fn () => app(VoidCashTransactionAction::class)->execute($cashier, $cash, 'x'))->toThrow(VoidException::class, 'tidak berwenang')
        ->and($this->owner->can('void', $cash))->toBeTrue();
});
