<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Reporting\Actions\PruneExpiredExportsAction;
use Illuminate\Console\Command;

class PruneReportExportsCommand extends Command
{
    protected $signature = 'lumbungos:prune-exports';

    protected $description = 'Hapus file ekspor laporan yang tautan unduhnya sudah kedaluwarsa';

    public function handle(PruneExpiredExportsAction $action): int
    {
        $this->info(__('reports.export.pruned', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
