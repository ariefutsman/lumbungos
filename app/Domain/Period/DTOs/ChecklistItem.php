<?php

declare(strict_types=1);

namespace App\Domain\Period\DTOs;

use App\Domain\Period\Enums\ChecklistSeverity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu butir checklist tutup bulan. `details` berisi data yang menyebabkan butir gagal (mis. dokumen draft),
 * masing-masing dengan model sumbernya agar UI bisa menautkan ke halamannya.
 */
final readonly class ChecklistItem
{
    /**
     * @param  list<array{label: string, date: ?CarbonImmutable, model: ?Model}>  $details
     */
    public function __construct(
        public string $key,
        public ChecklistSeverity $severity,
        public bool $passed,
        public string $message,
        public array $details = [],
    ) {}

    public function blocks(): bool
    {
        return ! $this->passed && $this->severity === ChecklistSeverity::Blocker;
    }

    public function warns(): bool
    {
        return ! $this->passed && $this->severity === ChecklistSeverity::Warning;
    }

    public function title(): string
    {
        return __('period.checklist.'.$this->key.'.title');
    }
}
