<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan key-value per perusahaan (PRD 13), nilai disimpan sebagai jsonb.
 *
 * @property string $key
 * @property mixed $value
 */
class CompanySetting extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = [
        'company_id',
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
