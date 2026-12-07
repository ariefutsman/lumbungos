<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Actions;

use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Services\BankProfileSettings;

/**
 * Simpan profil impor mutasi (D-094). Nama unik per perusahaan; pengaturan dinormalkan & divalidasi.
 */
final class SaveBankImportProfileAction
{
    /**
     * @param  array<string, mixed>  $data  name, bank, notes, settings
     */
    public function execute(array $data, ?BankImportProfile $profile = null): BankImportProfile
    {
        $profile ??= new BankImportProfile;
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            throw BankException::make('profile_name_required');
        }

        $duplicate = BankImportProfile::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($profile->exists, fn ($query) => $query->whereKeyNot($profile->getKey()))
            ->exists();

        if ($duplicate) {
            throw BankException::make('profile_name_taken', ['name' => $name]);
        }

        $profile->fill([
            'name' => mb_substr($name, 0, 100),
            'bank' => filled($data['bank'] ?? null) ? mb_substr(trim((string) $data['bank']), 0, 20) : null,
            'settings' => BankProfileSettings::normalize((array) ($data['settings'] ?? [])),
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
        ])->save();

        return $profile;
    }
}
