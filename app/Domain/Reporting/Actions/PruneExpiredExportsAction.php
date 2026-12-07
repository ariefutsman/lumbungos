<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Actions;

use Illuminate\Support\Facades\Storage;

/**
 * Menghapus file hasil ekspor di antrean yang tautan unduhnya sudah kedaluwarsa (`reports.download_link_days`).
 */
final class PruneExpiredExportsAction
{
    /**
     * @return int jumlah file yang dihapus
     */
    public function execute(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDays((int) config('reports.download_link_days'))->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles('exports') as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
                $deleted++;
            }
        }

        foreach (array_reverse($disk->allDirectories('exports')) as $directory) {
            if ($disk->allFiles($directory) === []) {
                $disk->deleteDirectory($directory);
            }
        }

        return $deleted;
    }
}
