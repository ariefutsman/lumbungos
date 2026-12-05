<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Kode unik per perusahaan (cabang, gudang, dst.). Kode disimpan kapital, jadi perbandingan memakai huruf kapital.
 * Global scope `company_id` memastikan pengecekan hanya di perusahaan aktif; data terhapus (soft delete) diabaikan.
 */
final class UniqueCompanyCode implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        private readonly string $model,
        private readonly ?Model $ignore = null,
        private readonly string $column = 'code',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $exists = $this->model::query()
            ->where($this->column, mb_strtoupper(trim($value)))
            ->when($this->ignore !== null, fn ($query) => $query->whereKeyNot($this->ignore->getKey()))
            ->exists();

        if ($exists) {
            $fail('validation.unique')->translate();
        }
    }
}
