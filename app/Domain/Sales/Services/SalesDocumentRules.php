<?php

declare(strict_types=1);

namespace App\Domain\Sales\Services;

use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Customer;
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
 * Aturan bersama dokumen penjualan: tanggal, cabang yang boleh diakses, pelanggan aktif, rekening kas cabang sendiri,
 * periode terbuka, dan kunci draft.
 */
final class SalesDocumentRules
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
            throw SalesException::make($error);
        }
    }

    public function branch(User $actor, mixed $branchId): Branch
    {
        $branch = Branch::query()->find((int) $branchId);

        if ($branch === null || ! $branch->is_active || ! $this->branchAccess->canAccessBranch($actor, $branch->id)) {
            throw SalesException::make('branch_invalid');
        }

        return $branch;
    }

    public function ensureBranch(User $actor, int $branchId): void
    {
        if (! $this->branchAccess->canAccessBranch($actor, $branchId)) {
            throw SalesException::make('branch_invalid');
        }
    }

    public function customer(mixed $customerId): Customer
    {
        $customer = Customer::query()->find((int) $customerId);

        if ($customer === null || ! $customer->is_active) {
            throw SalesException::make('customer_invalid');
        }

        return $customer;
    }

    /**
     * Rekening kas/bank yang boleh dipakai: bersama atau milik cabang dokumen, dan bisa diakses user (D-057).
     */
    public function cashAccount(User $actor, mixed $id, int $branchId): CashBankAccount
    {
        $account = CashBankAccount::query()->accessibleBy($actor)->with('account')->find((int) $id);

        if ($account === null || ! (bool) $account->account?->is_active || ($account->branch_id !== null && $account->branch_id !== $branchId)) {
            throw SalesException::make('cash_account_invalid');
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
            throw SalesException::make($error);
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
            throw SalesException::make('not_draft');
        }

        return $locked;
    }
}
