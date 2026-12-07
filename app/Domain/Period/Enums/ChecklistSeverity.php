<?php

declare(strict_types=1);

namespace App\Domain\Period\Enums;

/**
 * Sifat butir checklist tutup bulan (PRD 11.2): 🔒 memblokir tutup, ⚠️ hanya peringatan.
 */
enum ChecklistSeverity: string
{
    case Blocker = 'blocker';
    case Warning = 'warning';
}
