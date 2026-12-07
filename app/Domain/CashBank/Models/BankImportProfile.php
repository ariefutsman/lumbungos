<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;

/**
 * Profil impor mutasi bank (D-094): mapping kolom & format file satu bank. Preset bawaan bisa diubah atau disalin.
 *
 * @property int $id
 * @property string $name
 * @property string|null $bank
 * @property array<string, mixed> $settings
 * @property bool $is_preset
 * @property string|null $notes
 */
class BankImportProfile extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = ['name', 'bank', 'settings', 'is_preset', 'notes'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_preset' => 'boolean',
        ];
    }
}
