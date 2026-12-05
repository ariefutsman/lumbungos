<?php

declare(strict_types=1);

use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Domain\Tenancy\Actions\UpdateCompanyMemberAction;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Domain\Tenancy\Models\Plan;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->company = $this->createCompany();
    $this->company->subscriptions()->update(['plan_id' => Plan::query()->where('code', 'bisnis')->value('id')]);
    $this->owner = $this->ownerOf($this->company);
});

function memberOf(Company $company, User $user): CompanyMember
{
    return app(CurrentCompany::class)->run($company, fn () => CompanyMember::query()->where('user_id', $user->id)->firstOrFail());
}

it('membuat akun baru dengan kata sandi awal', function () {
    $this->actingInCompany($this->owner, $this->company);

    Livewire::test(CreateMember::class)
        ->fillForm([
            'email' => 'Akuntan@Usaha.com',
            'name' => 'Rina Akuntan',
            'password' => 'rahasia123',
            'role' => CompanyRole::Accountant->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'akuntan@usaha.com')->firstOrFail();

    expect($user->roleIn($this->company))->toBe(CompanyRole::Accountant)
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});

it('menautkan akun yang sudah ada tanpa mengubah kata sandinya', function () {
    $existing = User::factory()->create(['email' => 'lama@usaha.com', 'password' => 'katasandilama']);

    app(CurrentCompany::class)->run($this->company, fn () => app(AddCompanyMemberAction::class)->execute($this->owner, [
        'email' => 'lama@usaha.com',
        'password' => 'diabaikan123',
        'role' => CompanyRole::Admin,
    ]));

    expect($existing->fresh()->roleIn($this->company))->toBe(CompanyRole::Admin)
        ->and(Hash::check('katasandilama', $existing->fresh()->password))->toBeTrue();
});

it('menolak email yang sudah menjadi anggota', function () {
    app(CurrentCompany::class)->run($this->company, fn () => app(AddCompanyMemberAction::class)->execute($this->owner, [
        'email' => $this->owner->email,
        'role' => CompanyRole::Admin,
    ]));
})->throws(MemberManagementException::class, 'sudah menjadi anggota');

it('meminta nama dan kata sandi untuk email baru', function () {
    app(CurrentCompany::class)->run($this->company, fn () => app(AddCompanyMemberAction::class)->execute($this->owner, [
        'email' => 'baru@usaha.com',
        'role' => CompanyRole::Admin,
    ]));
})->throws(MemberManagementException::class, 'belum terdaftar');

it('melarang admin memberi peran Owner', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);

    app(CurrentCompany::class)->run($this->company, fn () => app(AddCompanyMemberAction::class)->execute($admin, [
        'email' => 'calon@usaha.com',
        'name' => 'Calon Owner',
        'password' => 'rahasia123',
        'role' => CompanyRole::Owner,
    ]));
})->throws(MemberManagementException::class, 'Hanya Owner');

it('melarang admin mengubah data Owner', function () {
    $admin = $this->addMember($this->company, CompanyRole::Admin);

    app(CurrentCompany::class)->run($this->company, fn () => app(UpdateCompanyMemberAction::class)->execute(
        $admin,
        memberOf($this->company, $this->owner),
        ['role' => CompanyRole::Owner, 'is_active' => false],
    ));
})->throws(MemberManagementException::class);

it('mewajibkan minimal satu Owner aktif', function () {
    $secondOwner = $this->addMember($this->company, CompanyRole::Owner);

    app(CurrentCompany::class)->run($this->company, function () use ($secondOwner) {
        // Owner kedua menurunkan Owner pertama: boleh, karena masih ada Owner lain.
        app(UpdateCompanyMemberAction::class)->execute($secondOwner, memberOf($this->company, $this->owner), [
            'role' => CompanyRole::Admin,
            'is_active' => true,
        ]);
    });

    expect($this->owner->fresh()->roleIn($this->company))->toBe(CompanyRole::Admin);

    // Owner terakhir tidak bisa mengubah dirinya sendiri, dan tidak ada Owner lain yang bisa menurunkannya.
    app(CurrentCompany::class)->run($this->company, fn () => app(UpdateCompanyMemberAction::class)->execute($secondOwner, memberOf($this->company, $secondOwner), [
        'role' => CompanyRole::Admin,
        'is_active' => true,
    ]));
})->throws(MemberManagementException::class);

it('menolak Owner terakhir dinonaktifkan oleh Owner lain yang sudah turun', function () {
    $other = $this->addMember($this->company, CompanyRole::Owner);

    app(CurrentCompany::class)->run($this->company, function () use ($other) {
        app(UpdateCompanyMemberAction::class)->execute($this->owner, memberOf($this->company, $other), [
            'role' => CompanyRole::Owner,
            'is_active' => false,
        ]);

        expect(fn () => app(UpdateCompanyMemberAction::class)->execute($this->owner, memberOf($this->company, $this->owner), [
            'role' => CompanyRole::Owner,
            'is_active' => false,
        ]))->toThrow(MemberManagementException::class);
    });
});

it('menonaktifkan anggota sehingga tidak bisa membuka perusahaan', function () {
    $cashierBranch = app(CurrentCompany::class)->run($this->company, fn () => Branch::query()->value('id'));
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$cashierBranch]);

    app(CurrentCompany::class)->run($this->company, fn () => app(UpdateCompanyMemberAction::class)->execute($this->owner, memberOf($this->company, $cashier), [
        'role' => CompanyRole::Cashier,
        'branch_ids' => [$cashierBranch],
        'is_active' => false,
    ]));

    $this->actingAs($cashier->fresh())
        ->get("/app/{$this->company->slug}")
        ->assertNotFound();
});

it('melarang kasir membuka menu pengguna', function () {
    $branchId = app(CurrentCompany::class)->run($this->company, fn () => Branch::query()->value('id'));
    $cashier = $this->addMember($this->company, CompanyRole::Cashier, [$branchId]);

    $this->actingAs($cashier)
        ->get("/app/{$this->company->slug}/pengguna")
        ->assertForbidden();
});
