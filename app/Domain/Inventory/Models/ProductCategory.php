<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Inventory\Concerns\HasAccountOverrides;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Domain\Tenancy\Concerns\Blameable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kategori produk dengan akun override opsional (PRD 7.1).
 *
 * @property int $id
 * @property string $name
 * @property int|null $sales_account_id
 * @property int|null $inventory_account_id
 * @property int|null $cogs_account_id
 * @property int|null $expense_account_id
 */
class ProductCategory extends Model
{
    use BelongsToCompany;
    use Blameable;
    use HasAccountOverrides;
    use LogsModelActivity;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'sales_account_id',
        'inventory_account_id',
        'cogs_account_id',
        'expense_account_id',
    ];

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
