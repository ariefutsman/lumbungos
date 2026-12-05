<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Pages;

use App\Domain\Tenancy\Actions\CreateBranchAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Branches\BranchResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBranch extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = BranchResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->runDomainAction(fn () => app(CreateBranchAction::class)->execute($data));
    }
}
