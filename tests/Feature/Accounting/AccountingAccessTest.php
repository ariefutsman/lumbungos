<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\JournalService;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;
use Carbon\CarbonImmutable;

/*
 * PRD 5: hak akses menu akuntansi per peran, plus isolasi tenant & cabang untuk jurnal.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);

    [$this->bandung, $this->journal] = app(CurrentCompany::class)->run($this->company, function () {
        $bandung = Branch::query()->create(['code' => 'BDG', 'name' => 'Bandung']);

        return [$bandung, $this->postJournal('2026-12-02', [['1-1101', '1000', '0'], ['3-1000', '0', '1000']])];
    });

    app(CurrentCompany::class)->forget();
});

dataset('halaman akuntansi', [
    // path => [path, [owner, admin, akuntan, kasir]]
    'jurnal-umum' => ['jurnal-umum', [200, 403, 200, 403]],
    'jurnal-umum/create' => ['jurnal-umum/create', [200, 403, 200, 403]],
    'bagan-akun' => ['bagan-akun', [200, 403, 200, 403]],
    'akun-default' => ['akun-default', [200, 403, 200, 403]],
    'saldo-awal' => ['saldo-awal', [200, 403, 200, 403]],
    'buku-besar' => ['buku-besar', [200, 200, 200, 403]],
    'laporan/jurnal-umum' => ['laporan/jurnal-umum', [200, 200, 200, 403]],
    'laporan/neraca-saldo' => ['laporan/neraca-saldo', [200, 200, 200, 403]],
    'tahun-buku' => ['tahun-buku', [200, 403, 200, 403]],
    'penomoran' => ['penomoran', [200, 200, 403, 403]],
]);

dataset('peran', ['owner' => 0, 'admin' => 1, 'akuntan' => 2, 'kasir' => 3]);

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
})->with('halaman akuntansi')->with('peran');

it('menolak membuka jurnal perusahaan lain lewat URL', function () {
    $other = $this->createCompany();
    $otherOwner = $this->ownerOf($other);

    $this->actingAs($otherOwner)
        ->get("/app/{$other->slug}/jurnal-umum/{$this->journal->id}")
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->get("/app/{$this->company->slug}/jurnal-umum")
        ->assertNotFound();
});

it('menyembunyikan jurnal cabang lain dari akuntan yang dibatasi cabang', function () {
    $accountant = $this->addMember($this->company, CompanyRole::Accountant, [$this->bandung->id]);

    $this->actingAs($accountant)
        ->get("/app/{$this->company->slug}/jurnal-umum/{$this->journal->id}")
        ->assertNotFound();
});

it('menolak membuka halaman ubah jurnal yang sudah diposting', function () {
    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/jurnal-umum/{$this->journal->id}/edit")
        ->assertForbidden();
});

it('menampilkan laporan dengan data perusahaan', function () {
    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/laporan/neraca-saldo")
        ->assertOk()
        ->assertSee('Kas Besar')
        ->assertSee('Rp 1.000')
        ->assertSee('Seimbang');

    $this->actingAs($this->owner)
        ->get("/app/{$this->company->slug}/laporan/jurnal-umum")
        ->assertOk()
        ->assertSee('JV/PST/2026/12/00001');
});

it('menyembunyikan menu jurnal dari admin tetapi menampilkan laporan', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);

    $this->actingAs($admin)
        ->get("/app/{$this->company->slug}")
        ->assertOk()
        ->assertSee('Neraca Saldo')
        ->assertDontSee('Bagan Akun')
        ->assertDontSee('Saldo Awal');
});

it('menolak posting jurnal dalam mode baca-saja lewat policy', function () {
    $draft = app(CurrentCompany::class)->run($this->company, fn () => app(JournalService::class)->createDraft(
        $this->journalEntry('2026-12-03', [['1-1101', '5', '0'], ['3-1000', '0', '5']]),
    ));

    $this->company->subscriptions()->update(['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $this->actingInCompany($this->owner, $this->company->fresh());

    expect($this->owner->can('post', $draft))->toBeFalse()
        ->and($this->owner->can('view', $draft))->toBeTrue();
});
