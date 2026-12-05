<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Schemas;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class MemberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('email')
                            ->label(__('app.member.fields.email'))
                            ->email()
                            ->required()
                            ->maxLength(150)
                            ->disabledOn('edit'),
                        TextInput::make('name')
                            ->label(__('app.member.fields.name'))
                            ->maxLength(150)
                            ->disabledOn('edit'),
                        TextInput::make('password')
                            ->label(__('app.member.fields.password'))
                            ->helperText(__('app.member.password_help'))
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->visibleOn('create')
                            ->columnSpanFull(),
                        Select::make('role')
                            ->label(__('app.member.fields.role'))
                            ->options(CompanyRole::options())
                            ->enum(CompanyRole::class)
                            ->required()
                            ->live()
                            ->native(false),
                        Select::make('branch_ids')
                            ->label(__('app.member.fields.branches'))
                            ->helperText(__('app.member.branches_help'))
                            ->multiple()
                            ->options(fn (): array => Branch::query()
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Branch $branch): array => [$branch->id => "{$branch->code} · {$branch->name}"])
                                ->all())
                            ->required(fn (Get $get): bool => $get('role') === CompanyRole::Cashier->value)
                            ->hidden(fn (Get $get): bool => $get('role') === CompanyRole::Owner->value)
                            ->native(false),
                        Toggle::make('is_active')
                            ->label(__('app.member.fields.is_active'))
                            ->default(true)
                            ->visibleOn('edit'),
                    ]),
            ]);
    }
}
