<?php

declare(strict_types=1);

use App\Domain\Inventory\Models\StockMovement;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\Artisan;

/*
 * AC Fase 4: dua pengeluaran barang bersamaan (dua proses PHP, dua koneksi database) tidak membuat stok minus.
 * Data harus benar-benar di-commit agar terlihat oleh proses lain, jadi test ini memakai DatabaseTruncation
 * (bukan transaksi RefreshDatabase) dan membersihkan database sesudahnya.
 */

afterEach(function () {
    Artisan::call('migrate:fresh', ['--seed' => true, '--seeder' => ReferenceDataSeeder::class]);
});

/**
 * @return array{ok: bool, message: string|null}
 */
function runIssueWorkers(array $arguments): array
{
    $env = [
        ...getenv(),
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'pgsql',
        'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array',
    ];

    $startAt = sprintf('%.6F', microtime(true) + 2);
    $processes = [];

    foreach ($arguments as $args) {
        $command = [PHP_BINARY, base_path('tests/Concurrency/issue-worker.php'), ...array_map('strval', $args), $startAt];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $processes[] = [$process, $pipes];
    }

    return array_map(function (array $entry): array {
        [$process, $pipes] = $entry;
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);

        return json_decode((string) $output, true) ?? ['ok' => false, 'message' => 'Worker gagal: '.$output.$errors];
    }, $processes);
}

it('tidak membuat stok minus saat dua pengeluaran barang terjadi bersamaan', function () {
    $company = $this->createCompany();
    $owner = $this->ownerOf($company);
    $this->actingAs($owner);
    $this->inCompany($company);

    $product = $this->stockProduct();
    $this->stockIn($product, now()->toDateString(), '5', '1000');

    $results = runIssueWorkers([
        [$company->id, $owner->id, $product->id, $this->warehouseId(), '4'],
        [$company->id, $owner->id, $product->id, $this->warehouseId(), '4'],
    ]);

    expect(collect($results)->where('ok', true))->toHaveCount(1)
        ->and(collect($results)->firstWhere('ok', false)['message'])->toContain('tidak cukup')
        ->and($this->stock($product))->toBe(['qty' => '1.0000', 'value' => '1000.00', 'avg' => '1000.000000'])
        ->and(StockMovement::query()->min('balance_qty'))->toBe('1.0000')
        ->and(StockMovement::query()->count())->toBe(2);
});
