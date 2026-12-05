<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Nomor terakhir per perusahaan, cabang, jenis dokumen, tahun, dan bulan. Hanya diubah lewat DocumentNumberService.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property DocumentType $doc_type
 * @property int $year
 * @property int $month
 * @property int $last_number
 */
class DocumentSequence extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'branch_id',
        'doc_type',
        'year',
        'month',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'doc_type' => DocumentType::class,
            'year' => 'integer',
            'month' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
