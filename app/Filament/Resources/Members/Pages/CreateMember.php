<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Pages;

use App\Domain\Tenancy\Actions\AddCompanyMemberAction;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Members\MemberResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

class CreateMember extends CreateRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = MemberResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(#[SensitiveParameter] array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $this->runDomainAction(fn () => app(AddCompanyMemberAction::class)->execute($actor, [
            'name' => $data['name'] ?? null,
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
            'role' => $data['role'],
            'branch_ids' => $data['branch_ids'] ?? [],
        ]));
    }
}
