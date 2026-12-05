<?php

declare(strict_types=1);

namespace App\Filament\Http\Responses;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Setelah masuk (DESIGN 5.2): satu perusahaan → langsung dasbor; banyak perusahaan → halaman pilih perusahaan.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $panel = Filament::getCurrentPanel();
        $user = Filament::auth()->user();

        if ($panel?->getId() === 'app' && $user instanceof User && $user->companies()->count() > 1) {
            return redirect()->route('filament.app.company-picker');
        }

        return redirect()->intended(Filament::getUrl());
    }
}
