<?php

declare(strict_types=1);

use App\Domain\Tenancy\Actions\SetCompanyActiveAction;
use App\Models\User;

it('memblokir perusahaan yang ditangguhkan', function () {
    $company = $this->createCompany();
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true])->save();

    app(SetCompanyActiveAction::class)->execute($superAdmin, $company, false, 'Tunggakan pembayaran');

    $this->actingAs($this->ownerOf($company))
        ->get("/app/{$company->slug}")
        ->assertForbidden()
        ->assertSee(__('app.company.suspended_message'));
});

it('membuka kembali perusahaan yang diaktifkan', function () {
    $company = $this->createCompany();
    $company->forceFill(['is_active' => false, 'suspended_reason' => 'Uji'])->save();
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true])->save();

    app(SetCompanyActiveAction::class)->execute($superAdmin, $company->refresh(), true);

    $this->actingAs($this->ownerOf($company))
        ->get("/app/{$company->slug}")
        ->assertOk();
});

it('mewajibkan alasan penangguhan', function () {
    $company = $this->createCompany();
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true])->save();

    app(SetCompanyActiveAction::class)->execute($superAdmin, $company, false, '');
})->throws(InvalidArgumentException::class);
