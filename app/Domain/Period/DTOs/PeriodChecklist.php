<?php

declare(strict_types=1);

namespace App\Domain\Period\DTOs;

use App\Domain\Period\Models\Period;

/**
 * Hasil checklist sebelum tutup bulan (PRD 11.2).
 */
final readonly class PeriodChecklist
{
    /**
     * @param  list<ChecklistItem>  $items
     */
    public function __construct(
        public Period $period,
        public array $items,
    ) {}

    public function canClose(): bool
    {
        return $this->blockers() === [];
    }

    /**
     * @return list<ChecklistItem>
     */
    public function blockers(): array
    {
        return array_values(array_filter($this->items, fn (ChecklistItem $item): bool => $item->blocks()));
    }

    /**
     * @return list<ChecklistItem>
     */
    public function warnings(): array
    {
        return array_values(array_filter($this->items, fn (ChecklistItem $item): bool => $item->warns()));
    }

    public function item(string $key): ?ChecklistItem
    {
        foreach ($this->items as $item) {
            if ($item->key === $key) {
                return $item;
            }
        }

        return null;
    }
}
