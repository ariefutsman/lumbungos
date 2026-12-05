<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mengisi `created_by` dan `updated_by` dari user yang sedang masuk (PRD 13).
 *
 * @mixin Model
 */
trait Blameable
{
    public static function bootBlameable(): void
    {
        static::creating(function (Model $model): void {
            $userId = auth()->id();

            if ($userId !== null) {
                $model->setAttribute('created_by', $model->getAttribute('created_by') ?? $userId);
                $model->setAttribute('updated_by', $model->getAttribute('updated_by') ?? $userId);
            }
        });

        static::updating(function (Model $model): void {
            $userId = auth()->id();

            if ($userId !== null) {
                $model->setAttribute('updated_by', $userId);
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
