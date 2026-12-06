<?php

declare(strict_types=1);

namespace App\Domain\Shared\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen yang bisa di-void (PRD 8, D-087): status `void`, alasan, waktu, dan user yang membatalkan.
 *
 * @mixin Model
 */
trait Voidable
{
    public function initializeVoidable(): void
    {
        $this->mergeCasts(['voided_at' => 'datetime']);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoid(): bool
    {
        return $this->getAttribute('status')?->value === 'void';
    }
}
