<?php

declare(strict_types=1);

use App\Domain\Accounting\Services\LedgerService;
use App\Domain\Inventory\Enums\RecalculationStatus;
use App\Domain\Inventory\Models\InventoryRecalculation;
use App\Domain\Inventory\Models\Product;
use App\Domain\Period\Enums\PeriodStatus;
use App\Domain\Period\Models\Period;
use App\Domain\Reporting\Services\DashboardService;
use App\Domain\Reporting\Services\FinancialStatementService;
use App\Domain\Sales\Models\SalesInvoice;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Grup `demo` tidak ikut `php artisan test` biasa (±4 menit karena seluruh seeder berjalan dalam satu transaksi);
 * jalankan dengan `php artisan test --group=demo`.
 *
 * Fase 12: data demo (1 perusahaan, 2 cabang, 3 gudang, 50 produk, 6 bulan transaksi) dibuat lewat Action yang sama
 * dengan aplikasi, dan hasilnya konsisten secara akuntansi.
 */

it('data demo lengkap dan konsisten: neraca seimbang, periode lalu tertutup, stok tidak minus', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Jakarta'));
    Storage::fake(config('import.disk'));

    $this->seed(DemoSeeder::class);

    $company = Company::query()->where('slug', 'toko-maju-jaya')->sole();
    $owner = User::query()->where('email', 'admin@lumbungos.test')->sole();

    app(CurrentCompany::class)->run($company, function () use ($owner): void {
        expect(Branch::query()->count())->toBe(2)
            ->and(Warehouse::query()->count())->toBe(3)
            ->and(Product::query()->count())->toBe(50);

        $months = SalesInvoice::query()
            ->where('status', 'posted')
            ->whereIn('kind', ['cash', 'credit'])
            ->selectRaw("to_char(date, 'YYYY-MM') AS month")
            ->distinct()
            ->pluck('month')
            ->sort()
            ->values()
            ->all();
        expect($months)->toBe(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12']);

        // Januari–November ditutup (dengan snapshot), Desember periode berikutnya.
        expect(Period::query()->where('status', PeriodStatus::Closed->value)->count())->toBe(11)
            ->and(Period::query()->where('status', PeriodStatus::Open->value)->pluck('starts_on')->map->toDateString()->all())->toBe(['2026-12-01']);

        $today = CarbonImmutable::parse('2026-12-07');
        $sheet = app(FinancialStatementService::class)->balanceSheet($today);
        expect($sheet->isBalanced())->toBeTrue()
            ->and(app(LedgerService::class)->trialBalance($today)->isBalanced())->toBeTrue();

        // Riwayat Juli–November secara total menghasilkan laba; ada stok di bawah minimum untuk dasbor; tidak ada stok minus.
        $history = app(FinancialStatementService::class)->incomeStatement(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-11-30'));
        expect($history->netIncome()->isPositive())->toBeTrue();

        expect(app(DashboardService::class)->lowStock($owner, null))->not->toBeEmpty()
            ->and(DB::table('stock_balances')->where('qty', '<', 0)->exists())->toBeFalse()
            ->and(InventoryRecalculation::query()->where('status', RecalculationStatus::Failed->value)->exists())->toBeFalse();
    });
})->group('demo');
