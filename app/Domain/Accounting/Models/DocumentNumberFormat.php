<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property DocumentType $doc_type
 * @property string $format
 */
class DocumentNumberFormat extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'company_id',
        'doc_type',
        'format',
    ];

    protected function casts(): array
    {
        return [
            'doc_type' => DocumentType::class,
        ];
    }
}
