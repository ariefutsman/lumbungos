<?php

declare(strict_types=1);

namespace App\Domain\Shared\Support;

use App\Domain\Shared\Exceptions\MasterDataException;
use Illuminate\Database\Eloquent\Model;

/**
 * Kode master (pelanggan, supplier, SKU, satuan, tarif pajak): wajib, huruf kapital, unik per perusahaan.
 */
final class MasterCode
{
    /**
     * @param  class-string<Model>  $model
     */
    public static function unique(string $model, mixed $value, ?Model $ignore = null, string $column = 'code'): string
    {
        $code = mb_strtoupper(trim((string) $value));

        if ($code === '') {
            throw MasterDataException::make('code_required');
        }

        $exists = $model::query()
            ->where($column, $code)
            ->when($ignore?->exists, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($exists) {
            throw MasterDataException::make('code_taken', ['code' => $code]);
        }

        return $code;
    }

    public static function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    public static function required(mixed $value): string
    {
        $text = self::text($value);

        if ($text === null) {
            throw MasterDataException::make('name_required');
        }

        return $text;
    }
}
