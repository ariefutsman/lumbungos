<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Concerns;

use App\Domain\Tenancy\Exceptions\CompanyOwnershipViolation;
use App\Domain\Tenancy\Exceptions\MissingCompanyContext;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Scopes\CompanyScope;
use App\Domain\Tenancy\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wajib dipakai semua model data bisnis (PRD 2.2).
 *
 * - Global scope `company_id` dari CurrentCompany (gagal-tertutup).
 * - `company_id` diisi otomatis saat membuat data; data perusahaan lain ditolak.
 * - `company_id` tidak boleh diubah setelah tersimpan.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentCompany::class)->id();

            if ($model->getAttribute('company_id') === null) {
                if ($current === null) {
                    throw new MissingCompanyContext;
                }

                $model->setAttribute('company_id', $current);

                return;
            }

            if ($current !== null && (int) $model->getAttribute('company_id') !== $current) {
                throw CompanyOwnershipViolation::foreignCompany($model::class);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw CompanyOwnershipViolation::cannotMove($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Query lintas perusahaan. Hanya untuk panel platform, job sistem, dan test: pemakaian harus disengaja.
     *
     * @return Builder<static>
     */
    public static function withoutCompanyScope(): Builder
    {
        return static::query()->withoutGlobalScope(CompanyScope::class);
    }
}
