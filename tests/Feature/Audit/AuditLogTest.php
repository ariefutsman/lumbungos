<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Sales\Actions\VoidSalesDocumentAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Livewire;

/*
 * AC Fase 8 & NFR audit: audit log mencatat user, waktu, dan nilai sebelum/sesudah untuk create/update/post/void; terisolasi per perusahaan.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
});

function logsFor(object $subject): Collection
{
    return Activity::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->orderBy('id')->get();
}

it('mencatat pembuatan dan perubahan master beserta nilai sebelum/sesudah, user, dan perusahaan', function () {
    $customer = $this->customer('PLG-01', ['name' => 'Toko Lama', 'credit_limit' => '1000000']);
    $customer->update(['name' => 'Toko Baru', 'credit_limit' => '2500000.50']);

    [$created, $updated] = logsFor($customer)->all();

    expect($created->event)->toBe('created')
        ->and($created->causer_id)->toBe($this->owner->id)
        ->and($created->company_id)->toBe($this->company->id)
        ->and($created->log_name)->toBe('sales')
        ->and($created->attribute_changes['attributes']['name'])->toBe('Toko Lama')
        ->and($updated->event)->toBe('updated')
        ->and($updated->changeRows())->toBe([
            'name' => ['Toko Lama', 'Toko Baru'],
            'credit_limit' => ['1000000.00', '2500000.50'],
        ])
        ->and($updated->created_at->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('mencatat posting dan void dokumen sebagai event tersendiri, termasuk alasan void', function () {
    $invoice = $this->invoice($this->customer(), ['lines' => [['product_id' => $this->serviceProduct()->id, 'quantity' => '2', 'unit_price' => '15000']]]);
    app(VoidSalesDocumentAction::class)->execute($this->owner, $invoice, 'Dobel input');

    $events = logsFor($invoice)->pluck('event')->all();
    expect($events)->toContain('created', 'posted', 'voided');

    $posted = logsFor($invoice)->firstWhere('event', 'posted');
    expect($posted->changeRows()['status'])->toBe(['draft', 'posted'])
        ->and($posted->properties['lines_count'])->toBe(1);

    $voided = logsFor($invoice)->firstWhere('event', 'voided');
    expect($voided->changeRows()['status'])->toBe(['posted', 'void'])
        ->and($voided->changeRows()['void_reason'])->toBe([null, 'Dobel input'])
        ->and($voided->causer_id)->toBe($this->owner->id);

    // Jurnal asli juga tercatat di-void.
    expect(logsFor($invoice->journal)->pluck('event')->all())->toContain('voided');
});

it('memisahkan log antar perusahaan', function () {
    $this->customer('PLG-01');
    $ownCount = Activity::query()->count();
    expect($ownCount)->toBeGreaterThan(0);

    $other = $this->createCompany();
    $outsider = $this->ownerOf($other);
    app(CurrentCompany::class)->run($other, function () use ($outsider) {
        $this->actingAs($outsider);
        $this->customer('PLG-09', ['name' => 'Rahasia Lain']);

        expect(Activity::query()->where('description', '!=', '')->get()->every(fn (Activity $log): bool => $log->company_id === app(CurrentCompany::class)->id()))->toBeTrue();
    });

    $this->inCompany($this->company);
    expect(Activity::query()->count())->toBe($ownCount)
        ->and(Activity::query()->get()->pluck('company_id')->unique()->all())->toBe([$this->company->id]);
});

it('membuka log audit sesuai matriks hak akses PRD 5', function (CompanyRole $role, int $status) {
    $customer = $this->customer('PLG-01', ['name' => 'Toko Lama']);
    $customer->update(['name' => 'Toko Baru']);
    $log = logsFor($customer)->last();
    $base = "/app/{$this->company->slug}";
    $member = $this->addMember($this->company, $role, [$this->branchId()]);
    app(CurrentCompany::class)->forget();

    $this->actingAs($member)->get("{$base}/log-audit")->assertStatus($status);
    $this->actingAs($member)->get("{$base}/log-audit/{$log->id}")->assertStatus($status);
})->with([
    'admin' => [CompanyRole::Admin, 200],
    'akuntan' => [CompanyRole::Accountant, 200],
    'kasir' => [CompanyRole::Cashier, 403],
]);

it('menampilkan daftar dan rincian sebelum/sesudah, tanpa aksi ubah atau hapus', function () {
    $customer = $this->customer('PLG-01', ['name' => 'Toko Lama']);
    $customer->update(['name' => 'Toko Baru']);
    $log = logsFor($customer)->last();
    $base = "/app/{$this->company->slug}";

    $this->get("{$base}/log-audit")->assertOk()->assertSee('Toko Baru')->assertSee('Diubah');
    $this->get("{$base}/log-audit/{$log->id}")->assertOk()->assertSee('Sebelum')->assertSee('Toko Lama')->assertSee('Toko Baru');

    Livewire::test(ListActivityLogs::class)
        ->assertCanSeeTableRecords([$log])
        ->filterTable('event', 'created')
        ->assertCanNotSeeTableRecords([$log]);

    Livewire::test(ViewActivityLog::class, ['record' => $log->getRouteKey()])
        ->assertSee('Toko Lama');

    expect($this->owner->can('delete', $log))->toBeFalse()
        ->and($this->owner->can('update', $log))->toBeFalse()
        ->and($this->owner->can('create', Activity::class))->toBeFalse();
});
