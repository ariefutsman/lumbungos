<?php

declare(strict_types=1);

namespace App\Domain\Import\Models;

use App\Domain\Audit\Concerns\LogsModelActivity;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat impor (PRD 10.1, D-092).
 *
 * @property int $id
 * @property ImportType $type
 * @property ImportStatus $status
 * @property string $file_name
 * @property string $file_path
 * @property array<string, mixed>|null $options
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $success_rows
 * @property int $failed_rows
 * @property list<array{row: int, column: string|null, message: string}>|null $errors
 * @property string|null $error_file_path
 * @property string|null $failure
 * @property int|null $created_by
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 */
class ImportBatch extends Model
{
    use BelongsToCompany;
    use LogsModelActivity;

    protected $fillable = [
        'type',
        'status',
        'file_name',
        'file_path',
        'options',
        'total_rows',
        'valid_rows',
        'success_rows',
        'failed_rows',
        'errors',
        'error_file_path',
        'failure',
        'created_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ImportType::class,
            'status' => ImportStatus::class,
            'options' => 'array',
            'errors' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function errorCount(): int
    {
        return count($this->errors ?? []);
    }

    /**
     * Bisa diproses: masih hasil pratinjau, ada baris valid, dan (untuk jenis atomik) tanpa error sama sekali.
     */
    public function isRunnable(): bool
    {
        return $this->status === ImportStatus::Validated
            && $this->valid_rows > 0
            && (! $this->type->isAtomic() || $this->errorCount() === 0);
    }
}
