<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Tenancy\Models\Company;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Halaman pilih perusahaan untuk user dengan lebih dari satu perusahaan (DESIGN 5.2).
 */
class CompanyPickerController
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $panel = Filament::getPanel('app');

        $companies = $user->companies()->orderBy('name')->get()->map(fn (Company $company): array => [
            'name' => $company->name,
            'initials' => InitialsAvatarProvider::initials($company->name),
            'role' => $user->roleIn($company)?->label(),
            'is_active' => $company->is_active,
            'url' => $panel->getUrl($company),
        ]);

        return view('filament.company-picker', [
            'companies' => $companies,
            'registerUrl' => $panel->getTenantRegistrationUrl(),
            'logoutUrl' => $panel->getLogoutUrl(),
        ]);
    }
}
