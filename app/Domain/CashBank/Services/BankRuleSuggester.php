<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\CashBank\Models\BankRule;
use App\Domain\CashBank\Models\BankStatementLine;

/**
 * Saran akun lawan dari aturan bank (PRD 10.2): aturan aktif pertama (prioritas kecil dulu) yang kata kuncinya
 * terdapat di keterangan mutasi (tanpa membedakan huruf besar/kecil) dan arahnya cocok.
 */
final class BankRuleSuggester
{
    public function suggest(BankStatementLine $line): ?BankRule
    {
        return BankRule::query()
            ->where('is_active', true)
            ->whereIn('direction', ['any', $line->isIncoming() ? 'in' : 'out'])
            ->whereRaw("? ILIKE '%' || REPLACE(REPLACE(REPLACE(keyword, '\\', '\\\\'), '%', '\\%'), '_', '\\_') || '%'", [$line->description])
            ->whereHas('account', fn ($query) => $query->where('is_active', true)->where('is_header', false))
            ->orderBy('priority')
            ->orderBy('id')
            ->first();
    }
}
