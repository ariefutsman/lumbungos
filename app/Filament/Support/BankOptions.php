<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Accounting\Models\JournalLine;
use App\Domain\CashBank\Enums\CashBankType;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Models\User;
use App\Support\Formatting\Rupiah;

/**
 * Pilihan form mutasi bank & rekonsiliasi.
 */
final class BankOptions
{
    /**
     * Rekening bank yang boleh diakses user.
     *
     * @return array<int, string>
     */
    public static function bankAccounts(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        return CashBankAccount::query()
            ->accessibleBy($user)
            ->where('type', CashBankType::Bank->value)
            ->with('account')
            ->get()
            ->filter(fn (CashBankAccount $cash): bool => $cash->account !== null)
            ->sortBy(fn (CashBankAccount $cash): string => $cash->account->code)
            ->mapWithKeys(fn (CashBankAccount $cash): array => [$cash->id => trim($cash->label().' '.($cash->bank_name !== null ? '('.$cash->bank_name.')' : ''))])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function profiles(): array
    {
        return BankImportProfile::query()->orderByDesc('is_preset')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * Profil yang terakhir dipakai untuk rekening ini (D-094), atau preset pertama yang cocok dengan nama bank.
     */
    public static function lastProfileFor(mixed $cashBankAccountId): ?int
    {
        if (blank($cashBankAccountId)) {
            return null;
        }

        $last = BankStatement::query()
            ->where('cash_bank_account_id', (int) $cashBankAccountId)
            ->whereNotNull('bank_import_profile_id')
            ->latest('id')
            ->value('bank_import_profile_id');

        if ($last !== null) {
            return (int) $last;
        }

        $bank = CashBankAccount::query()->whereKey((int) $cashBankAccountId)->value('bank_name');

        return $bank === null ? null : BankImportProfile::query()->whereRaw('? ILIKE \'%\' || bank || \'%\'', [$bank])->orderBy('id')->value('id');
    }

    /**
     * @return array<int, string>
     */
    public static function candidates(BankStatementLine $line): array
    {
        return app(BankMatcher::class)->candidates($line)
            ->mapWithKeys(fn (JournalLine $candidate): array => [$candidate->id => self::journalLineLabel($candidate)])
            ->all();
    }

    public static function journalLineLabel(JournalLine $line): string
    {
        $journal = $line->journal;
        $amount = $line->debit->isPositive() ? $line->debit : $line->credit;

        return implode(' · ', array_filter([
            $line->date->format('d/m/Y'),
            $journal?->number,
            $journal?->reference,
            mb_strimwidth((string) ($line->memo ?: $journal?->description), 0, 60, '…'),
            Rupiah::display($amount),
        ]));
    }
}
