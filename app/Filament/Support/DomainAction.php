<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\CashBank\Exceptions\CashBankException;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Period\Exceptions\PeriodException;
use App\Domain\Purchasing\Exceptions\PurchasingException;
use App\Domain\Reporting\Exceptions\ReportException;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Shared\Exceptions\MasterDataException;
use App\Domain\Shared\Exceptions\VoidException;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tenancy\Exceptions\MemberManagementException;
use App\Domain\Tenancy\Exceptions\PlanLimitExceeded;
use App\Support\Throttle\TooManyAttemptsException;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use InvalidArgumentException;

/**
 * Menjalankan action domain dari UI: pelanggaran aturan bisnis menjadi notifikasi berbahasa Indonesia
 * dan aksi Filament dihentikan (Halt). Bisa dipakai di halaman maupun di closure aksi tabel/modal.
 */
final class DomainAction
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws Halt
     */
    public static function run(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (BankException|CashBankException|AccountingException|InventoryException|SalesException|PurchasingException|MasterDataException|VoidException|ImportException|PeriodException|ReportException|TaxException|PlanLimitExceeded|MemberManagementException|TooManyAttemptsException|InvalidArgumentException $exception) {
            Notification::make()
                ->danger()
                ->title($exception->getMessage())
                ->persistent()
                ->send();

            throw new Halt;
        }
    }
}
