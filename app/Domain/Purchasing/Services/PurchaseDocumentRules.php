<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Services;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Purchasing\Models\Supplier;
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
 * Aturan bersama dokumen pembelian: tanggal, cabang yang boleh diakses, supplier aktif, rekening kas cabang sendiri
 * atau bersama (D-057), periode terbuka, dan kunci draft.
 */
final class PurchaseDocumentRules
{
    public function __construct(
        private readonly BranchAccess $branchAccess,
        private readonly PeriodService $periods,
    ) {}

    public function date(mixed $value, string $error = 'date_invalid'): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            throw PurchasingException::make($error);
        }
    }

    public function branch(User $actor, mixed $branchId): Branch
    {
        $branch = Branch::query()->find((int) $branchId);

        if ($branch === null || ! $branch->is_active || ! $this->branchAccess->canAccessBranch($actor, $branch->id)) {
            throw PurchasingException::make('branch_invalid');
        }

        return $branch;
    }

    public function ensureBranch(User $actor, int $branchId): void
    {
        if (! $this->branchAccess->canAccessBranch($actor, $branchId)) {
            throw PurchasingException::make('branch_invalid');
        }
    }

    public function supplier(mixed $supplierId): Supplier
    {
        $supplier = Supplier::query()->find((int) $supplierId);

        if ($supplier === null || ! $supplier->is_active) {
            throw PurchasingException::make('supplier_invalid');
        }

        return $supplier;
    }

    public function cashAccount(User $actor, mixed $id, int $branchId): CashBankAccount
    {
        $account = CashBankAccount::query()->accessibleBy($actor)->with('account')->find((int) $id);

        if ($account === null || ! (bool) $account->account?->is_active || ($account->branch_id !== null && $account->branch_id !== $branchId)) {
            throw PurchasingException::make('cash_account_invalid');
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
            throw PurchasingException::make($error);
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
            throw PurchasingException::make('not_draft');
        }

        return $locked;
    }
}
