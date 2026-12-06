<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Keanggotaan user di perusahaan (tabel `company_user`). Peran disimpan di spatie/permission (teams).
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property bool $is_active
 * @property-read User $user
 */
class CompanyMember extends Model
{
    use BelongsToCompany;
    use Blameable;
    use LogsModelActivity;

    protected $table = 'company_user';

    protected $fillable = [
        'company_id',
        'user_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): ?CompanyRole
    {
        return $this->user->roleIn($this->company);
    }

    /**
     * @return Collection<int, Branch>
     */
    public function branches(): Collection
    {
        return Branch::query()
            ->whereIn('id', fn ($query) => $query->select('branch_id')->from('branch_user')
                ->where('user_id', $this->user_id)
                ->where('company_id', $this->company_id))
            ->orderBy('code')
            ->get();
    }
}
