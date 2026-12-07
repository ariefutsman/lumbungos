<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Import\Models\ImportBatch;
use App\Domain\Import\Services\ImportAuthorization;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Riwayat impor (D-093): butuh `import.run`; batch hanya bisa dilihat/diproses bila user juga berhak atas jenis datanya.
 */
class ImportBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ImportRun->value);
    }

    public function view(User $user, ImportBatch $batch): bool
    {
        return ImportAuthorization::allows($user, $batch->type);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ImportRun->value) && ImportAuthorization::options($user) !== [];
    }

    public function run(User $user, ImportBatch $batch): bool
    {
        return $this->view($user, $batch) && $batch->isRunnable();
    }

    public function update(User $user, ImportBatch $batch): bool
    {
        return false;
    }

    public function delete(User $user, ImportBatch $batch): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
