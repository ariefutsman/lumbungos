<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\DTOs\ImportError;
use App\Domain\Import\Exceptions\ImportException;
use Brick\Math\Exception\MathException;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mengumpulkan hasil per baris. Setiap unit dijalankan dalam transaksi bersarang (savepoint):
 * unit yang gagal dibatalkan sendiri, unit lain tetap diproses sehingga semua error terlihat sekaligus.
 */
final class ImportContext
{
    /** @var list<ImportError> */
    private array $errors = [];

    /** @var array<int, true> */
    private array $succeeded = [];

    /**
     * @param  list<int>  $rowNumbers  baris yang termasuk unit ini
     * @param  callable(): mixed  $callback
     */
    public function attempt(array $rowNumbers, callable $callback): bool
    {
        try {
            DB::transaction(fn () => $callback());
        } catch (ImportException $exception) {
            $this->fail($rowNumbers, $exception->column, $exception->getMessage());

            return false;
        } catch (DomainException|InvalidArgumentException|MathException $exception) {
            $this->fail($rowNumbers, null, $exception->getMessage());

            return false;
        }

        foreach ($rowNumbers as $row) {
            $this->succeeded[$row] = true;
        }

        return true;
    }

    /**
     * @param  list<int>  $rowNumbers
     */
    public function fail(array $rowNumbers, ?string $column, string $message): void
    {
        foreach ($rowNumbers as $row) {
            $this->errors[] = new ImportError($row, $column, $message);
            unset($this->succeeded[$row]);
        }
    }

    /**
     * @return list<ImportError>
     */
    public function errors(): array
    {
        $errors = $this->errors;
        usort($errors, fn (ImportError $a, ImportError $b): int => $a->row <=> $b->row);

        return $errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function successCount(): int
    {
        return count($this->succeeded);
    }

    /**
     * @return list<int>
     */
    public function failedRows(): array
    {
        return array_values(array_unique(array_map(fn (ImportError $error): int => $error->row, $this->errors)));
    }
}
