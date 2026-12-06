<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Tax\Enums\TaxType;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Rincian pajak per dokumen (PRD 13 `document_taxes`) untuk laporan pajak.
 *
 * @property int $id
 * @property int $tax_rate_id
 * @property TaxType $type
 * @property Money $base
 * @property Money $amount
 */
class DocumentTax extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'taxable_type',
        'taxable_id',
        'tax_rate_id',
        'type',
        'base',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'type' => TaxType::class,
            'base' => MoneyCast::class,
            'amount' => MoneyCast::class,
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function taxable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class)->withTrashed();
    }
}
