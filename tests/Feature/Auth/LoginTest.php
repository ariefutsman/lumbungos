<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Filament\Auth\Pages\Login;
use Livewire\Livewire;

it('menampilkan halaman masuk', function () {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee('LumbungOS');
});

it('mengarahkan tamu ke halaman masuk', function () {
    $this->get('/app')->assertRedirect('/app/login');
});

it('mengarahkan halaman utama ke panel', function () {
    $this->get('/')->assertRedirect('/app');
});

it('mengizinkan user masuk dengan kredensial yang benar', function () {
    $user = User::factory()->create(['password' => 'rahasia123']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'rahasia123'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
});

it('menolak kata sandi yang salah dengan pesan berbahasa Indonesia', function () {
    $user = User::factory()->create(['password' => 'rahasia123']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'salah'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
    expect(__('filament-panels::auth/pages/login.messages.failed'))->toBe('Kredensial yang diberikan tidak dapat ditemukan.');
});

it('mewajibkan email dan kata sandi', function () {
    Livewire::test(Login::class)
        ->fillForm(['email' => '', 'password' => ''])
        ->call('authenticate')
        ->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
});

it('menampilkan dasbor setelah masuk', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app')
        ->assertOk()
        ->assertSee('Dasbor');
});

it('membuat user demo lewat seeder', function () {
    $this->seed(DemoUserSeeder::class);

    $user = User::query()->where('email', DemoUserSeeder::EMAIL)->firstOrFail();

    expect(Hash::check('password', $user->password))->toBeTrue();
});
