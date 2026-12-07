<?php

declare(strict_types=1);

namespace App\Domain\Period\Services;

use App\Domain\Tenancy\Models\CompanySetting;

/**
 * Pengaturan tutup buku per perusahaan (PRD 11.3 langkah 3), disimpan di `company_settings`.
 */
final class ClosingSettings
{
    /** Tutup saldo Prive ke Modal saat tutup tahun; bawaan nonaktif (D-098). */
    public const CLOSE_DRAWING_TO_CAPITAL = 'accounting.close_drawing_to_capital';

    public function closeDrawingToCapital(): bool
    {
        return (bool) CompanySetting::query()->where('key', self::CLOSE_DRAWING_TO_CAPITAL)->value('value');
    }

    public function setCloseDrawingToCapital(bool $enabled): void
    {
        CompanySetting::query()->updateOrCreate(['key' => self::CLOSE_DRAWING_TO_CAPITAL], ['value' => $enabled]);
    }
}
