<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Support\NumberInput;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Services\BranchAccess;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Aturan bersama transaksi kas: tanggal, cabang yang boleh diakses, rekening cabang sendiri atau bersama (D-083),
 * periode terbuka, nominal, dan kunci draft.
 */
final class CashDocumentRules
{
    public function __construct(
        private readonly BranchAccess $branchAccess,
        private readonly PeriodService $periods,
    ) {}

    public function date(mixed $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            throw CashBankException::make('date_invalid');
        }
    }

    public function branch(User $actor, mixed $branchId): Branch
    {
        $branch = Branch::query()->find((int) $branchId);

        if ($branch === null || ! $branch->is_active || ! $this->branchAccess->canAccessBranch($actor, $branch->id)) {
            throw CashBankException::make('branch_invalid');
        }

        return $branch;
    }

    public function ensureBranch(User $actor, int $branchId): void
    {
        if (! $this->branchAccess->canAccessBranch($actor, $branchId)) {
            throw CashBankException::make('branch_invalid');
        }
    }

    /**
     * Rekening aktif yang boleh diakses user dan dipakai di cabang ini (rekening bersama atau rekening cabang itu).
     */
    public function cashAccount(User $actor, mixed $id, int $branchId, string $error = 'cash_account_invalid'): CashBankAccount
    {
        $account = CashBankAccount::query()->accessibleBy($actor)->with('account')->find((int) $id);

        if ($account === null || ! (bool) $account->account?->is_active || ($account->branch_id !== null && $account->branch_id !== $branchId)) {
            throw CashBankException::make($error);
        }

        return $account;
    }

    public function ensureOpenPeriod(CarbonImmutable $date): void
    {
        $this->periods->openPeriodFor($date);
    }

    public function money(mixed $value, string $error = 'amount_invalid'): Money
    {
        try {
            return Money::of(NumberInput::decimal(blank($value) ? '0' : $value, Money::SCALE));
        } catch (MasterDataException) {
            throw CashBankException::make($error);
        }
    }

    /**
     * Kunci header dokumen lalu pastikan masih draft.
     *
     * @template T of Model
     *
     * @param  T  $document
     * @return T
     */
    public function lockDraft(Model $document): Model
    {
        /** @var T $locked */
        $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());

        if (! $locked->isDraft()) {
            throw CashBankException::make('not_draft');
        }

        return $locked;
    }
}
