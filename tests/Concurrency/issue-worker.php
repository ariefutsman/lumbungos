<?php

declare(strict_types=1);

/*
 * Proses pekerja untuk ConcurrentIssueTest: mengeluarkan barang lewat InventoryService::issue() di proses PHP terpisah.
 * Transaksi ditahan sebentar sesudah issue() agar kedua proses benar-benar tumpang tindih; penomoran dokumen sengaja
 * tidak dilibatkan supaya yang diuji adalah kunci saldo stok, bukan kunci nomor urut.
 *
 * Argumen: company_id user_id product_id warehouse_id quantity start_at (unix detik, mikrodetik). Keluaran: JSON {ok, message}.
 */

use App\Domain\Inventory\DTOs\StockEntry;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Warehouse;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $companyId, $userId, $productId, $warehouseId, $quantity, $startAt] = $argv;

$company = Company::query()->findOrFail((int) $companyId);
auth()->setUser(User::query()->findOrFail((int) $userId));

while (microtime(true) < (float) $startAt) {
    usleep(1000);
}

try {
    app(CurrentCompany::class)->run($company, function () use ($productId, $warehouseId, $quantity): void {
        $warehouse = Warehouse::query()->findOrFail((int) $warehouseId);
        $product = Product::query()->findOrFail((int) $productId);

        DB::transaction(function () use ($warehouse, $product, $quantity): void {
            app(InventoryService::class)->issue(new StockEntry(
                productId: $product->id,
                warehouseId: $warehouse->id,
                branchId: $warehouse->branch_id,
                date: CarbonImmutable::today(),
                type: StockMovementType::Adjustment,
                quantity: BigDecimal::of($quantity),
                source: $product,
            ));

            usleep(500_000);
        });
    });

    echo json_encode(['ok' => true, 'message' => null]);
} catch (Throwable $exception) {
    echo json_encode(['ok' => false, 'message' => $exception->getMessage()]);
}
