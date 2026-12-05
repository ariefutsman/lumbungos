<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members;

use App\Domain\Tenancy\Models\CompanyMember;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Filament\Resources\Members\Tables\MembersTable;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/**
 * Pengguna perusahaan (PRD 5: kelola user & peran).
 */
class MemberResource extends Resource
{
    protected static ?string $model = CompanyMember::class;

    protected static ?string $slug = 'pengguna';

    protected static ?int $navigationSort = 30;

    protected static ?string $tenantRelationshipName = 'members';

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('app.member.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.member.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return MemberForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MembersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'create' => CreateMember::route('/create'),
            'edit' => EditMember::route('/{record}/edit'),
        ];
    }
}
