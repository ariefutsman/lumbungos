<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankRules;

use App\Domain\CashBank\Enums\BankRuleDirection;
use App\Domain\CashBank\Models\BankRule;
use App\Filament\Resources\BankRules\Pages\CreateBankRule;
use App\Filament\Resources\BankRules\Pages\EditBankRule;
use App\Filament\Resources\BankRules\Pages\ListBankRules;
use App\Filament\Support\CashOptions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aturan bank (PRD 10.2): kata kunci keterangan mutasi → saran akun lawan saat membuat transaksi dari mutasi.
 */
class BankRuleResource extends Resource
{
    protected static ?string $model = BankRule::class;

    protected static ?string $slug = 'aturan-bank';

    protected static ?int $navigationSort = 70;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('bank.rule.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('bank.rule.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->description(__('bank.rule.help'))
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('keyword')->label(__('bank.rule.fields.keyword'))->helperText(__('bank.rule.fields.keyword_help'))->required()->maxLength(100),
                    Select::make('direction')->label(__('bank.rule.fields.direction'))->options(BankRuleDirection::options())->default(BankRuleDirection::Any->value)->required()->native(false),
                    Select::make('account_id')->label(__('bank.rule.fields.account'))->options(fn (): array => CashOptions::lineAccounts())->searchable()->required(),
                    TextInput::make('priority')->label(__('bank.rule.fields.priority'))->helperText(__('bank.rule.fields.priority_help'))->integer()->minValue(0)->default(100)->required(),
                    Toggle::make('is_active')->label(__('bank.rule.fields.is_active'))->default(true),
                    TextInput::make('notes')->label(__('bank.rule.fields.notes'))->maxLength(255)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderBy('priority')->orderBy('id'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('account'))
            ->columns([
                TextColumn::make('priority')->label(__('bank.rule.fields.priority'))->alignEnd()->sortable(),
                TextColumn::make('keyword')->label(__('bank.rule.fields.keyword'))->searchable()->description(fn (BankRule $record): ?string => $record->notes),
                TextColumn::make('direction')->label(__('bank.rule.fields.direction'))->formatStateUsing(fn (BankRuleDirection $state): string => $state->label())->badge()->color('gray'),
                TextColumn::make('account.code')->label(__('bank.rule.fields.account'))->state(fn (BankRule $record): string => $record->account?->label() ?? '–'),
                IconColumn::make('is_active')->label(__('bank.rule.fields.is_active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankRules::route('/'),
            'create' => CreateBankRule::route('/create'),
            'edit' => EditBankRule::route('/{record}/edit'),
        ];
    }
}
