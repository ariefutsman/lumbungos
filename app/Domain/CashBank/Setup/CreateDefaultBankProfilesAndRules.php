<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Setup;

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\Enums\BankRuleDirection;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankRule;
use App\Domain\CashBank\Services\BankProfileSettings;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * Preset profil impor mutasi & contoh aturan bank (D-094). Idempoten.
 *
 * Preset BCA/Mandiri/BRI/BNI disusun dari format umum yang dikenal dan DITANDAI perlu diverifikasi dengan file asli;
 * pengguna bisa menyalin lalu menyesuaikan kolomnya.
 */
final class CreateDefaultBankProfilesAndRules implements CompanySetupStep
{
    /**
     * @return list<array{name: string, bank: string|null, settings: array<string, mixed>, verified: bool}>
     */
    public static function presets(): array
    {
        return [
            ['name' => 'Format umum LumbungOS', 'bank' => null, 'verified' => true, 'settings' => [
                'start_row' => 2, 'date_column' => 'A', 'date_format' => 'd/m/Y', 'description_columns' => ['B'],
                'amount_mode' => 'split', 'in_column' => 'C', 'out_column' => 'D', 'balance_column' => 'E', 'decimal_separator' => ',',
            ]],
            ['name' => 'BCA (CSV)', 'bank' => 'BCA', 'verified' => false, 'settings' => [
                'start_row' => 2, 'date_column' => 'A', 'date_format' => 'd/m/Y', 'description_columns' => ['B'],
                'amount_mode' => 'flag', 'amount_column' => 'D', 'flag_column' => 'D', 'out_flags' => ['DB'], 'balance_column' => 'E', 'decimal_separator' => '.',
            ]],
            ['name' => 'Mandiri (CSV)', 'bank' => 'Mandiri', 'verified' => false, 'settings' => [
                'start_row' => 2, 'date_column' => 'B', 'date_format' => 'd/m/Y', 'description_columns' => ['E', 'F'],
                'amount_mode' => 'split', 'out_column' => 'H', 'in_column' => 'I', 'decimal_separator' => '.',
            ]],
            ['name' => 'BRI (CSV)', 'bank' => 'BRI', 'verified' => false, 'settings' => [
                'start_row' => 2, 'date_column' => 'A', 'date_format' => 'd/m/Y', 'description_columns' => ['B'],
                'amount_mode' => 'split', 'out_column' => 'D', 'in_column' => 'E', 'balance_column' => 'F', 'decimal_separator' => '.',
            ]],
            ['name' => 'BNI (CSV)', 'bank' => 'BNI', 'verified' => false, 'settings' => [
                'start_row' => 2, 'date_column' => 'A', 'date_format' => 'd/m/Y', 'description_columns' => ['E'],
                'amount_mode' => 'split', 'out_column' => 'F', 'in_column' => 'G', 'decimal_separator' => '.',
            ]],
        ];
    }

    public function run(Company $company, User $owner): void
    {
        foreach (self::presets() as $preset) {
            if (BankImportProfile::query()->where('name', $preset['name'])->exists()) {
                continue;
            }

            BankImportProfile::query()->create([
                'name' => $preset['name'],
                'bank' => $preset['bank'],
                'settings' => BankProfileSettings::normalize($preset['settings']),
                'is_preset' => true,
                'notes' => __($preset['verified'] ? 'bank.profile.preset_general' : 'bank.profile.preset_unverified'),
            ]);
        }

        foreach ([['ADM', BankRuleDirection::Out, '6-6000'], ['BUNGA', BankRuleDirection::In, '7-1000']] as [$keyword, $direction, $code]) {
            $accountId = Account::query()->where('code', $code)->value('id');

            if ($accountId === null || BankRule::query()->where('keyword', $keyword)->exists()) {
                continue;
            }

            BankRule::query()->create([
                'keyword' => $keyword,
                'direction' => $direction,
                'account_id' => $accountId,
                'priority' => 100,
                'is_active' => true,
                'notes' => __('bank.rule.sample_note'),
            ]);
        }
    }
}
