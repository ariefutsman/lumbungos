<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables\Schemas;

use App\Domain\Period\Services\PeriodService;
use App\Domain\Purchasing\Models\Supplier;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\PurchaseOptions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Satu faktur supplier lama yang belum lunas: nomor faktur supplier di referensi, sisa utang, dan jatuh temponya.
 */
class OpeningPayableForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('purchasing.opening.help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('sales.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('supplier_id')
                            ->label(__('purchasing.fields.supplier'))
                            ->options(fn (): array => PurchaseOptions::suppliers())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, mixed $state) => $set('payment_term_days', blank($state) ? null : Supplier::query()->whereKey((int) $state)->value('payment_term_days'))),
                        Select::make('branch_id')
                            ->label(__('sales.fields.branch'))
                            ->options(fn (): array => BranchOptions::forCurrentUser())
                            ->default(fn (): ?int => BranchOptions::defaultForCurrentUser())
                            ->required()
                            ->native(false),
                        TextInput::make('reference')
                            ->label(__('purchasing.fields.reference'))
                            ->maxLength(100),
                        TextInput::make('payment_term_days')
                            ->label(__('sales.fields.payment_term_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650),
                        DatePicker::make('due_date')
                            ->label(__('sales.fields.due_date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->helperText(__('sales.fields.due_date_help')),
                        MoneyInput::make('opening_amount')
                            ->label(__('purchasing.fields.opening_amount'))
                            ->required()
                            ->extraInputAttributes(['class' => 'lumbung-money']),
                        Textarea::make('notes')
                            ->label(__('sales.fields.notes'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpan(2),
                    ]),
            ]);
    }
}
