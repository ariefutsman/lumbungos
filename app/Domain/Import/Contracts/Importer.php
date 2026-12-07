<?php

declare(strict_types=1);

namespace App\Domain\Import\Contracts;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportContext;
use App\Models\User;

/**
 * Satu jenis impor (PRD 10.1). Setiap baris/kelompok diteruskan ke action domain yang sama dengan input manual,
 * sehingga aturan validasinya identik.
 */
interface Importer
{
    public function type(): ImportType;

    /**
     * @return list<ImportColumn>
     */
    public function columns(): array;

    /**
     * Hak impor jenis ini, selain `import.run` (D-093).
     */
    public function authorize(User $user): bool;

    /**
     * Proses semua baris. Setiap unit (baris atau kelompok) dijalankan lewat `$context->attempt()`
     * agar error dicatat per baris dan unit lain tetap diperiksa.
     *
     * @param  list<ImportRow>  $rows
     * @param  array<string, mixed>  $options
     */
    public function process(User $actor, array $rows, array $options, ImportContext $context): void;
}
