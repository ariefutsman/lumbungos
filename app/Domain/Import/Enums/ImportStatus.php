<?php

declare(strict_types=1);

namespace App\Domain\Import\Enums;

/**
 * Status batch impor: divalidasi (pratinjau) → antre → diproses → selesai/gagal.
 */
enum ImportStatus: string
{
    case Validated = 'validated';
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return __('import.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Validated => 'gray',
            self::Queued, self::Processing => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
