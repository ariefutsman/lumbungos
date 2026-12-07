<?php

declare(strict_types=1);

namespace App\Domain\Import\Importers;

use App\Domain\Accounting\Models\Account;
use App\Domain\Import\Contracts\Importer;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Import\Services\ImportContext;
use App\Domain\Import\Services\ImportValue;
use App\Domain\Inventory\Models\Product;
use App\Domain\Inventory\Models\ProductCategory;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Domain\Tenancy\Enums\Permission;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Bantuan bersama importer: mencari data master dari kode (error menunjuk kolomnya) dan memproses per kelompok.
 */
abstract class BaseImporter implements Importer
{
    /** @var array<string, int> hanya hasil yang ditemukan (data yang dibuat baris sebelumnya bisa dicari lagi) */
    private array $cache = [];

    protected function branchId(ImportRow $row, string $column): int
    {
        return $this->lookup(Branch::class, 'code', $row, $column, 'branch_unknown');
    }

    protected function warehouseId(ImportRow $row, string $column): int
    {
        return $this->lookup(Warehouse::class, 'code', $row, $column, 'warehouse_unknown');
    }

    protected function accountId(ImportRow $row, string $column, bool $required = true): ?int
    {
        if (! $required && ! $row->filled($column)) {
            return null;
        }

        return $this->lookup(Account::class, 'code', $row, $column, 'account_unknown');
    }

    protected function customerId(ImportRow $row, string $column): int
    {
        return $this->lookup(Customer::class, 'code', $row, $column, 'customer_unknown');
    }

    protected function supplierId(ImportRow $row, string $column): int
    {
        return $this->lookup(Supplier::class, 'code', $row, $column, 'supplier_unknown');
    }

    protected function productId(ImportRow $row, string $column): int
    {
        return $this->lookup(Product::class, 'sku', $row, $column, 'product_unknown');
    }

    protected function unitId(ImportRow $row, string $column): int
    {
        return $this->lookup(Unit::class, 'code', $row, $column, 'unit_unknown');
    }

    protected function categoryId(ImportRow $row, string $column): ?int
    {
        if (! $row->filled($column)) {
            return null;
        }

        $id = ProductCategory::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($row->get($column))])->value('id');

        return $id === null ? throw ImportException::make('category_unknown', ['value' => $row->get($column)], $column) : (int) $id;
    }

    protected function can(User $user, Permission ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $user->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Nilai enum dari kode atau labelnya (tanpa membedakan huruf besar/kecil).
     *
     * @template E of \BackedEnum
     *
     * @param  class-string<E>  $enum
     * @return E
     */
    protected function enum(string $enum, ImportRow $row, string $column): \BackedEnum
    {
        $value = mb_strtolower($this->required($row, $column));

        foreach ($enum::cases() as $case) {
            if ($case->value === $value || mb_strtolower($case->label()) === $value) {
                return $case;
            }
        }

        throw ImportException::make('option_invalid', ['column' => $column, 'value' => $row->get($column)], $column);
    }

    protected function text(ImportRow $row, string $column): ?string
    {
        return $row->filled($column) ? $row->get($column) : null;
    }

    protected function required(ImportRow $row, string $column): string
    {
        if (! $row->filled($column)) {
            throw ImportException::make('required', ['column' => $column], $column);
        }

        return $row->get($column);
    }

    /**
     * Proses tiap baris sendiri-sendiri (master data).
     *
     * @param  list<ImportRow>  $rows
     * @param  callable(ImportRow): mixed  $callback
     */
    protected function eachRow(array $rows, ImportContext $context, callable $callback): void
    {
        foreach ($rows as $row) {
            $context->attempt([$row->number], fn () => $callback($row));
        }
    }

    /**
     * Urai tiap baris lebih dulu (error per baris & kolom), lalu proses per kelompok baris yang semuanya valid.
     *
     * @template T
     *
     * @param  list<ImportRow>  $rows
     * @param  callable(ImportRow): T  $parse
     * @param  callable(ImportRow, T): string  $groupKey
     * @param  callable(list<T>, list<ImportRow>): mixed  $processGroup
     */
    protected function grouped(array $rows, ImportContext $context, callable $parse, callable $groupKey, callable $processGroup): void
    {
        /** @var array<string, array{rows: list<ImportRow>, parsed: list<T>, valid: bool}> $groups */
        $groups = [];

        foreach ($rows as $row) {
            $parsed = null;
            $ok = $context->attempt([$row->number], function () use ($row, $parse, &$parsed): void {
                $parsed = $parse($row);
            });
            $key = $ok ? $groupKey($row, $parsed) : 'invalid#'.$row->number;

            $groups[$key] ??= ['rows' => [], 'parsed' => [], 'valid' => true];
            $groups[$key]['rows'][] = $row;
            $groups[$key]['parsed'][] = $parsed;
            $groups[$key]['valid'] = $groups[$key]['valid'] && $ok;
        }

        foreach ($groups as $group) {
            if (! $group['valid']) {
                continue;
            }

            $numbers = array_map(fn (ImportRow $row): int => $row->number, $group['rows']);
            $context->attempt($numbers, fn () => $processGroup($group['parsed'], $group['rows']));
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function lookup(string $model, string $column, ImportRow $row, string $field, string $error): int
    {
        $code = ImportValue::code($this->required($row, $field));
        $key = $model.'#'.$code;

        if (! isset($this->cache[$key])) {
            $id = $model::query()->whereRaw('UPPER('.$column.') = ?', [$code])->value('id');

            if ($id === null) {
                throw ImportException::make($error, ['value' => $row->get($field)], $field);
            }

            $this->cache[$key] = (int) $id;
        }

        return $this->cache[$key];
    }
}
