<?php

declare(strict_types=1);

use App\Domain\CashBank\Actions\SaveCashTransactionAction;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;
use Carbon\CarbonImmutable;

/*
 * PRD 5 & D-083: kas & bank untuk semua peran, kasir hanya cabang & rekening cabangnya; skenario 15.9 (isolasi tenant).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->cashOutPst, $this->cashInBdg, $this->transfer] = app(CurrentCompany::class)->run($this->company, function () {
        $this->actingAs($this->owner);
        $bandung = $this->bandungBranch();
        $out = $this->cashOut([['account' => '6-3000', 'amount' => '512345', 'description' => 'Listrik pusat']]);
        $in = $this->cashIn([['account' => '7-1000', 'amount' => '275000', 'description' => 'Bunga Bandung']], [
            'branch_id' => $bandung->id, 'cash_bank_account_id' => $this->cashBankId('1-1103'),
        ]);
        $transfer = $this->draftTransfer('1-1201', '1-1103', '100000', ['to_branch_id' => $bandung->id]);

        return [$bandung, $out, $in, $transfer];
    });

    app(CurrentCompany::class)->forget();
});

dataset('halaman kas', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'kas-masuk' => ['kas-masuk', [200, 200, 200, 200]],
    'kas-masuk/create' => ['kas-masuk/create', [200, 200, 200, 200]],
    'kas-keluar' => ['kas-keluar', [200, 200, 200, 200]],
    'kas-keluar/create' => ['kas-keluar/create', [200, 200, 200, 200]],
    'transfer-kas' => ['transfer-kas', [200, 200, 200, 200]],
    'transfer-kas/create' => ['transfer-kas/create', [200, 200, 200, 200]],
    'saldo-kas' => ['saldo-kas', [200, 200, 200, 200]],
]);

dataset('peran kas', ['owner' => 0, 'admin' => 1, 'akuntan' => 2, 'kasir' => 3]);

it('mengikuti matriks hak akses PRD 5', function (string $path, array $expected, int $role) {
    $user = match ($role) {
        0 => $this->owner,
        1 => $this->addMember($this->company, CompanyRole::Admin),
        2 => $this->addMember($this->company, CompanyRole::Accountant),
        3 => $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]),
    };
    app(CurrentCompany::class)->forget();

    $this->actingAs($user)
        ->get("/app/{$this->company->slug}/{$path}")
        ->assertStatus($expected[$role]);
})->with('halaman kas')->with('peran kas');

it('menampilkan dokumen kas posted dan saldo kas', function () {
    $base = "/app/{$this->company->slug}";

    $this->actingAs($this->owner)->get("{$base}/kas-keluar/{$this->cashOutPst->id}")
        ->assertOk()
        ->assertSee('CO/PST/2026/12/00001')
        ->assertSee('Listrik pusat')
        ->assertSee('Rp 512.345');

    $this->actingAs($this->owner)->get("{$base}/kas-keluar/{$this->cashOutPst->id}/edit")->assertForbidden();

    $this->actingAs($this->owner)->get("{$base}/transfer-kas/{$this->transfer->id}")
        ->assertOk()
        ->assertSee('Kas Bandung');

    $this->actingAs($this->owner)->get("{$base}/saldo-kas")
        ->assertOk()
        ->assertSee('Kas Bandung')
        ->assertSee('Rp 275.000')
        ->assertSee('-Rp 512.345');
});

it('kasir hanya melihat dokumen dan saldo cabangnya', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);
    app(CurrentCompany::class)->forget();
    $base = "/app/{$this->company->slug}";

    $this->actingAs($cashier)->get("{$base}/kas-keluar/{$this->cashOutPst->id}")->assertNotFound();
    $this->actingAs($cashier)->get("{$base}/kas-masuk/{$this->cashInBdg->id}")->assertOk()->assertSee('Bunga Bandung');

    // Transfer antar cabang terlihat di cabang tujuan, tapi hanya bisa diubah oleh user yang mengakses kedua cabang.
    $this->actingAs($cashier)->get("{$base}/transfer-kas/{$this->transfer->id}")->assertOk();
    $this->actingAs($cashier)->get("{$base}/transfer-kas/{$this->transfer->id}/edit")->assertForbidden();

    $this->actingAs($cashier)->get("{$base}/saldo-kas")
        ->assertOk()
        ->assertSee('Kas Bandung')
        ->assertSee('Rp 275.000')
        ->assertDontSee('512.345');
});

it('kasir tidak bisa mencatat kas di cabang lain', function () {
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->bandung->id]);
    $this->actingInCompany($cashier, $this->company);

    expect(fn () => app(SaveCashTransactionAction::class)->execute($cashier, CashTransactionType::Out, [
        'date' => '2026-12-10', 'branch_id' => $this->branchId(), 'cash_bank_account_id' => $this->cashBankId('1-1101'),
        'lines' => [['account_id' => $this->accountId('6-3000'), 'amount' => '1000']],
    ]))->toThrow(CashBankException::class, 'Cabang tidak valid');

    expect(fn () => app(SaveCashTransactionAction::class)->execute($cashier, CashTransactionType::Transfer, [
        'date' => '2026-12-10', 'branch_id' => $this->bandung->id, 'cash_bank_account_id' => $this->cashBankId('1-1103'),
        'to_branch_id' => $this->branchId(), 'to_cash_bank_account_id' => $this->cashBankId('1-1101'), 'amount' => '1000',
    ]))->toThrow(CashBankException::class, 'Cabang tidak valid');

    $own = app(SaveCashTransactionAction::class)->execute($cashier, CashTransactionType::Transfer, [
        'date' => '2026-12-10', 'branch_id' => $this->bandung->id, 'cash_bank_account_id' => $this->cashBankId('1-1103'),
        'to_cash_bank_account_id' => $this->cashBankId('1-1201'), 'amount' => '1000',
    ]);

    expect($own->to_branch_id)->toBe($this->bandung->id)
        ->and($cashier->can('post', $own))->toBeTrue()
        ->and($cashier->can('post', $this->transfer))->toBeFalse();
});

it('skenario 15.9: user perusahaan lain tidak bisa membuka transaksi kas', function () {
    $other = $this->createCompany();
    $outsider = $this->ownerOf($other);

    $this->actingAs($outsider)->get("/app/{$other->slug}/kas-keluar/{$this->cashOutPst->id}")->assertNotFound();
    $this->actingAs($outsider)->get("/app/{$this->company->slug}/kas-keluar/{$this->cashOutPst->id}")->assertNotFound();
});

it('menolak posting kas dalam mode baca-saja lewat policy', function () {
    $this->company->subscriptions()->update(['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('post', $this->transfer))->toBeFalse()
        ->and($this->owner->can('view', $this->cashOutPst))->toBeTrue();
});
