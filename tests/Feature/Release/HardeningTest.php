<?php

declare(strict_types=1);

use App\Domain\Reporting\Actions\PruneExpiredExportsAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\Help;
use App\Filament\Pages\Reports\IncomeStatement;
use App\Models\User;
use App\Support\Throttle\ActionThrottle;
use App\Support\Throttle\TooManyAttemptsException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Fase 12: rate limiting, jadwal harian (backup & pembersihan), dan halaman Bantuan.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00', 'Asia/Jakarta'));
    $this->company = $this->createCompany();
    $this->extendSubscription($this->company);
    $this->owner = $this->ownerOf($this->company);
    $this->actingInCompany($this->owner, $this->company);
    $this->inCompany($this->company);
});

it('membatasi ekspor laporan per user', function () {
    config(['throttle.report_exports' => [2, 60]]);

    $page = Livewire::test(IncomeStatement::class);
    $page->callAction('exportPdf')->assertFileDownloaded(contentType: 'application/pdf');
    $page->callAction('exportPdf')->assertFileDownloaded(contentType: 'application/pdf');
    $page->callAction('exportPdf')->assertNotified('Terlalu banyak permintaan. Coba lagi dalam 60 detik.');

    // User lain punya kuota sendiri.
    $accountant = $this->addMember($this->company, CompanyRole::Accountant);
    $this->actingAs($accountant);
    Livewire::test(IncomeStatement::class)->callAction('exportPdf')->assertFileDownloaded(contentType: 'application/pdf');
});

it('membatasi cetak & unduh laporan lewat rute (HTTP 429)', function () {
    config(['throttle.report_files' => [2, 60]]);
    app(CurrentCompany::class)->forget();
    $url = "/app/{$this->company->slug}/laporan/cetak/neraca?filters[as_of]=2026-03-31";

    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->actingAs($this->owner)->get($url)->assertTooManyRequests();
});

it('membatasi unggah impor per user', function () {
    config(['throttle.imports' => [1, 60]]);

    ActionThrottle::hit('imports', $this->owner->id);

    expect(fn () => ActionThrottle::hit('imports', $this->owner->id))
        ->toThrow(TooManyAttemptsException::class, 'Terlalu banyak permintaan');
});

it('membatasi pendaftaran perusahaan per alamat IP per jam', function () {
    auth()->logout();
    $key = ActionThrottle::key('registrations', '127.0.0.1');
    $register = fn (string $email) => Livewire::test(Register::class)
        ->fillForm([
            'company_name' => 'Usaha '.$email,
            'name' => 'Pemilik',
            'email' => $email,
            'password' => 'rahasia123',
            'passwordConfirmation' => 'rahasia123',
        ])
        ->call('register');

    $register('pertama@contoh.com')->assertHasNoFormErrors();
    expect(RateLimiter::attempts($key))->toBe(1);
    auth()->logout();

    RateLimiter::hit($key, 3600);
    RateLimiter::hit($key, 3600);

    $register('keempat@contoh.com')->assertNotified('Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam 60 menit.');
    expect(User::query()->where('email', 'keempat@contoh.com')->exists())->toBeFalse();
});

it('menjadwalkan backup harian, pembersihan backup, ekspor, dan antrean', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [trim(str((string) $event->command)->after('artisan')->replace(["'", '"'], '')->value()) => $event->expression]);

    expect($events)->toMatchArray([
        'backup:clean' => '0 1 * * *',
        'backup:run' => '30 1 * * *',
        'backup:monitor' => '0 7 * * *',
        'lumbungos:prune-exports' => '30 2 * * *',
        'queue:prune-failed --hours=720' => '0 3 * * *',
    ]);

    expect(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30)
        ->and(config('backup.backup.source.databases'))->toBe(['pgsql'])
        ->and(config('backup.backup.source.files.include'))->toBe([storage_path('app')]);
});

it('menghapus file ekspor yang tautannya sudah kedaluwarsa', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->put('exports/1/1/lama.xlsx', 'x');
    $disk->put('exports/1/2/baru.pdf', 'y');
    touch($disk->path('exports/1/1/lama.xlsx'), now()->subDays(8)->getTimestamp());

    expect(app(PruneExpiredExportsAction::class)->execute())->toBe(1)
        ->and($disk->exists('exports/1/1/lama.xlsx'))->toBeFalse()
        ->and($disk->exists('exports/1/1'))->toBeFalse()
        ->and($disk->exists('exports/1/2/baru.pdf'))->toBeTrue();

    $this->artisan('lumbungos:prune-exports')->expectsOutput('0 file ekspor kedaluwarsa dihapus.')->assertSuccessful();
});

it('halaman Bantuan terbuka untuk semua peran dengan tautan sesuai hak akses', function () {
    Livewire::test(Help::class)
        ->assertSee('Memulai')
        ->assertSee('Tutup buku')
        ->assertSee('Jurnal Umum')
        ->assertSee('Profil perusahaan');

    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$this->branchId()]);
    $this->flushSession();
    $this->actingAs($cashier);

    $sections = Livewire::test(Help::class)->instance()->getSections();
    $labels = collect($sections)->flatMap(fn (array $section): array => array_column($section['links'], 'label'));

    expect($labels)->toContain('Faktur Penjualan')
        ->and($labels)->not->toContain('Jurnal Umum')
        ->and($labels)->not->toContain('Tutup Buku')
        ->and($labels)->not->toContain('Profil perusahaan');

    app(CurrentCompany::class)->forget();
    $this->actingAs($cashier)->get("/app/{$this->company->slug}/bantuan")->assertOk()->assertSee('Pertanyaan umum');
});
