<?php

declare(strict_types=1);

namespace App\Filament\Resources\Warehouses\Schemas;

use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Warehouse;
use App\Filament\Support\UniqueCompanyCode;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class WarehouseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('branch_id')
                            ->label(__('app.warehouse.fields.branch'))
                            ->options(fn (): array => self::branchOptions())
                            ->in(fn (): array => array_keys(self::branchOptions()))
                            ->required()
                            ->searchable()
                            ->native(false),
                        TextInput::make('code')
                            ->label(__('app.warehouse.fields.code'))
                            ->required()
                            ->maxLength(20)
                            ->regex('/^[A-Za-z0-9-]+$/')
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->rule(fn (?Model $record): UniqueCompanyCode => new UniqueCompanyCode(Warehouse::class, $record)),
                        TextInput::make('name')
                            ->label(__('app.warehouse.fields.name'))
                            ->required()
                            ->maxLength(150)
                            ->columnSpanFull(),
                        Textarea::make('address')
                            ->label(__('app.warehouse.fields.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label(__('app.warehouse.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    /**
     * Cabang aktif yang boleh diakses user.
     *
     * @return array<int, string>
     */
    public static function branchOptions(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return Branch::query()
            ->accessibleBy($user)
            ->active()
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Branch $branch): array => [$branch->id => "{$branch->code} · {$branch->name}"])
            ->all();
    }
}
