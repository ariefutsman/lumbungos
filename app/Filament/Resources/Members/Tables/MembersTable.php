<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Tables;

use App\Domain\Tenancy\Models\CompanyMember;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'company']))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('user.name')
                    ->label(__('app.member.fields.name'))
                    ->weight('semibold')
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label(__('app.member.fields.email'))
                    ->searchable(),
                TextColumn::make('role')
                    ->label(__('app.member.fields.role'))
                    ->state(fn (CompanyMember $record): ?string => $record->role()?->label())
                    ->badge(),
                TextColumn::make('branches')
                    ->label(__('app.member.fields.branches'))
                    ->state(function (CompanyMember $record): string {
                        $branches = $record->branches();

                        return $branches->isEmpty()
                            ? __('app.member.all_branches')
                            : $branches->pluck('name')->join(', ');
                    }),
                IconColumn::make('is_active')
                    ->label(__('app.member.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('app.member.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
