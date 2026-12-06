<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\Accounting\Models\Account;
use App\Domain\CashBank\DTOs\CashCalculation;
use App\Domain\CashBank\Enums\CashTransactionType;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tax\DTOs\TaxDocumentInput;
use App\Domain\Tax\DTOs\TaxLineInput;
use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxCalculator;
use App\Domain\Tax\Services\TaxSettingsService;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Menghitung baris & pajak kas masuk/keluar (PRD 7.4, 9.3).
 *
 * - Kas masuk tanpa pajak (D-080): nilai baris = nilai yang dikreditkan.
 * - Kas keluar (D-081): PPN Masukan hanya bila supplier PKP; bila perusahaan tidak PKP, PPN masuk ke akun beban baris.
 *   PPh (21/23/4(2), tarif tetap) dipotong dari DPP baris yang ditandai. Pajak wajib dengan supplier.
 * - Uang dibayar = DPP + PPN − PPh.
 */
final class CashTransactionCalculator
{
    public function __construct(
        private readonly TaxCalculator $calculator,
        private readonly TaxSettingsService $taxSettings,
        private readonly CashAccounts $accounts,
    ) {}

    /**
     * @param  array<string, mixed>  $data  prices_include_vat, vat_rate_id, withholding_rate_id, lines[] (account_id, description, amount, is_vat_applicable, is_withholding_applicable)
     */
    public function calculate(CashTransactionType $type, array $data, ?Supplier $supplier, CarbonImmutable $date): CashCalculation
    {
        $rows = array_values(array_filter((array) ($data['lines'] ?? []), fn (mixed $row): bool => is_array($row) && filled($row['account_id'] ?? null)));

        if ($rows === []) {
            throw CashBankException::make('lines_required');
        }

        $withTax = $type === CashTransactionType::Out;
        $vatRate = $withTax ? $this->rate($data['vat_rate_id'] ?? null, [TaxType::Vat], $date) : null;
        $withholdingRate = $withTax ? $this->rate($data['withholding_rate_id'] ?? null, [TaxType::Pph21, TaxType::Pph23, TaxType::Pph42], $date) : null;

        if (($vatRate !== null || $withholdingRate !== null) && $supplier === null) {
            throw CashBankException::make('supplier_required_for_tax');
        }

        $chargesVat = $vatRate !== null && (bool) $supplier?->is_pkp;
        $controlled = $this->accounts->controlledAccountIds();
        $lines = [];
        $inputs = [];

        foreach ($rows as $index => $row) {
            $account = Account::query()->find((int) $row['account_id']);

            if ($account === null || $account->is_header || ! $account->is_active || $account->is_cash_bank || in_array($account->id, $controlled, true)) {
                throw CashBankException::make('line_account_invalid', ['account' => $account?->label() ?? '#'.$row['account_id']]);
            }

            $amount = $this->money($row['amount'] ?? null);

            if (! $amount->isPositive()) {
                throw CashBankException::make('line_amount_invalid', ['account' => $account->label()]);
            }

            $vatApplicable = $withTax && (bool) ($row['is_vat_applicable'] ?? false);
            $withholdingApplicable = $withTax && (bool) ($row['is_withholding_applicable'] ?? false);

            $inputs[] = new TaxLineInput($amount, null, $vatApplicable, $withholdingApplicable, $index);
            $lines[] = [
                'line_no' => $index + 1,
                'account_id' => $account->id,
                'description' => filled($row['description'] ?? null) ? mb_substr((string) $row['description'], 0, 255) : null,
                'amount' => $amount,
                'is_vat_applicable' => $vatApplicable,
                'is_withholding_applicable' => $withholdingApplicable,
            ];
        }

        $settings = $this->taxSettings->get();
        $tax = $this->calculator->calculate(new TaxDocumentInput(
            lines: $inputs,
            pricesIncludeVat: $chargesVat && (bool) ($data['prices_include_vat'] ?? false),
            chargesVat: $chargesVat,
            vatRate: $chargesVat ? $vatRate?->toData() : null,
            withholdingRate: $withholdingRate?->toData(),
            documentDiscount: Money::zero(),
            rounding: $settings->rounding,
        ));

        if ($withholdingRate !== null && ! $tax->withholdingBase->isPositive()) {
            throw CashBankException::make('withholding_lines_required');
        }

        $capitalized = ! $settings->isPkp && $tax->vat->isPositive();

        foreach ($tax->lines as $result) {
            $lines[$result->key] += [
                'dpp' => $result->dpp,
                'vat_base' => $result->vatBase,
                'vat' => $result->vat,
                'withholding_base' => $result->withholdingBase,
                'withholding' => $result->withholding,
                'cost_amount' => $result->dpp->plus($capitalized ? $result->vat : Money::zero()),
            ];
        }

        return new CashCalculation($lines, [
            'subtotal' => $tax->subtotal,
            'dpp' => $tax->dpp,
            'vat_base' => $tax->vatBase,
            'vat' => $tax->vat,
            'withholding_base' => $tax->withholdingBase,
            'withholding' => $tax->withholding,
            'total' => $tax->total(),
            'amount' => $tax->amountDue(),
        ], $capitalized, $chargesVat ? $vatRate : null, $withholdingRate);
    }

    /**
     * @param  list<TaxType>  $types
     */
    private function rate(mixed $id, array $types, CarbonImmutable $date): ?TaxRate
    {
        if (blank($id)) {
            return null;
        }

        $rate = TaxRate::query()->effectiveOn($date)->find((int) $id);

        if ($rate === null || ! in_array($rate->type, $types, true)) {
            throw CashBankException::make('tax_rate_invalid');
        }

        return $rate;
    }

    private function money(mixed $value): Money
    {
        try {
            return Money::of(NumberInput::decimal(blank($value) ? '0' : $value, Money::SCALE));
        } catch (MasterDataException) {
            throw CashBankException::make('amount_invalid');
        }
    }
}
