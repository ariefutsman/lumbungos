<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\CashBank\Enums\BankRuleDirection;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan saran akun (PRD 10.2): keterangan mutasi mengandung kata kunci → akun lawan untuk kas masuk/keluar.
 * Prioritas kecil diperiksa lebih dulu.
 *
 * @property int $id
 * @property string $keyword
 * @property BankRuleDirection $direction
 * @property int $account_id
 * @property int $priority
 * @property bool $is_active
 * @property string|null $notes
 * @property-read Account $account
 */
class BankRule extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $fillable = ['keyword', 'direction', 'account_id', 'priority', 'is_active', 'notes'];

    protected function casts(): array
    {
        return [
            'direction' => BankRuleDirection::class,
            'is_active' => 'boolean',
            'priority' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
