<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

it('menampilkan halaman masuk sesuai DESIGN 5', function () {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee('Masuk ke akun Anda')
        ->assertSee('Selamat datang kembali. Silakan masuk untuk melanjutkan.')
        ->assertSee('nama@usaha.com')
        ->assertSee('Minimal 8 karakter')
        ->assertSee('Lupa kata sandi?')
        ->assertSee('Ingat saya di perangkat ini')
        ->assertSee('Daftarkan usaha Anda')
        ->assertSee('Satu sistem untuk keuangan, stok, dan cabang usaha Anda.')
        ->assertSee('PPN dan PPh dihitung otomatis, tutup buku bulanan tinggal klik.');
});

it('mengarahkan tamu ke halaman masuk', function () {
    $this->get('/app')->assertRedirect('/app/login');
});

it('mengarahkan halaman utama ke panel', function () {
    $this->get('/')->assertRedirect('/app');
});

it('membawa user dengan satu perusahaan langsung ke dasbornya', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);

    Livewire::test(Login::class)
        ->fillForm(['email' => $owner->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/app/{$company->slug}");

    $this->assertAuthenticatedAs($owner);

    $this->get('/app')->assertRedirect("/app/{$company->slug}");
    $this->get("/app/{$company->slug}")->assertOk()->assertSee('Dasbor');
});

it('membawa user dengan banyak perusahaan ke halaman pilih perusahaan', function () {
    $first = $this->createCompany(attributes: ['name' => 'Usaha Pertama']);
    $owner = $this->ownerOf($first);
    $this->createCompany($owner, ['name' => 'Usaha Kedua']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $owner->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertRedirect(route('filament.app.company-picker'));

    $this->get(route('filament.app.company-picker'))
        ->assertOk()
        ->assertSee('Pilih perusahaan')
        ->assertSee('Usaha Pertama')
        ->assertSee('Usaha Kedua')
        ->assertSee('Owner');
});

it('menolak kata sandi yang salah', function () {
    $user = User::factory()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'salah'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
});

it('mewajibkan email dan kata sandi', function () {
    Livewire::test(Login::class)
        ->fillForm(['email' => '', 'password' => ''])
        ->call('authenticate')
        ->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
});

it('membatasi percobaan masuk 5 kali per menit', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'salah'])
            ->call('authenticate');
    }

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertNotified();

    $this->assertGuest();
});

it('meminta kode 2FA bila user mengaktifkannya', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);
    $google2fa = new Google2FA;
    $secret = $google2fa->generateSecretKey();
    $owner->saveAppAuthenticationSecret($secret);

    $login = Livewire::test(Login::class)
        ->fillForm(['email' => $owner->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value))
        ->assertSee('Verifikasi identitas Anda');

    $this->assertGuest();

    $login->set('data.multiFactor.app.code', $google2fa->getCurrentOtp($secret))
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($owner);
});

it('menyimpan rahasia 2FA terenkripsi', function () {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $raw = DB::table('users')->where('id', $user->id)->value('app_authentication_secret');

    expect($raw)->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP');
});
