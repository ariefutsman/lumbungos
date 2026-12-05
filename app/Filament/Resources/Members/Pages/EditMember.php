<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Pages;

use App\Domain\Tenancy\Actions\UpdateCompanyMemberAction;
use App\Domain\Tenancy\Models\CompanyMember;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\Members\MemberResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditMember extends EditRecord
{
    use HandlesDomainExceptions;

    protected static string $resource = MemberResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var CompanyMember $member */
        $member = $this->getRecord();

        return [
            ...$data,
            'name' => $member->user->name,
            'email' => $member->user->email,
            'role' => $member->role()?->value,
            'branch_ids' => $member->branches()->pluck('id')->all(),
        ];
    }

    /**
     * @param  CompanyMember  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $this->runDomainAction(fn () => app(UpdateCompanyMemberAction::class)->execute($actor, $record, [
            'role' => $data['role'],
            'branch_ids' => $data['branch_ids'] ?? [],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]));
    }
}
