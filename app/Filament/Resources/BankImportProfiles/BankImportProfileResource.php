<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankImportProfiles;

use App\Domain\CashBank\Actions\SaveBankImportProfileAction;
use App\Domain\CashBank\Enums\BankAmountMode;
use App\Domain\CashBank\Models\BankImportProfile;
use App\Filament\Resources\BankImportProfiles\Pages\CreateBankImportProfile;
use App\Filament\Resources\BankImportProfiles\Pages\EditBankImportProfile;
use App\Filament\Resources\BankImportProfiles\Pages\ListBankImportProfiles;
use App\Filament\Support\DomainAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Profil impor mutasi bank (D-094): mapping kolom & format per bank. Preset bawaan perlu diverifikasi dengan file asli.
 */
class BankImportProfileResource extends Resource
{
    protected static ?string $model = BankImportProfile::class;

    protected static ?string $slug = 'profil-impor-bank';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getModelLabel(): string
    {
        return __('bank.profile.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('bank.profile.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $mode = fn (Get $get): ?BankAmountMode => BankAmountMode::tryFrom((string) $get('settings.amount_mode'));
        $column = fn (string $name, string $label): TextInput => TextInput::make('settings.'.$name)
            ->label($label)
            ->maxLength(2)
            ->placeholder('A')
            ->dehydrateStateUsing(fn (?string $state): ?string => blank($state) ? null : mb_strtoupper(trim($state)));

        return $schema->components([
            Section::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->label(__('bank.profile.fields.name'))->required()->maxLength(100),
                    TextInput::make('bank')->label(__('bank.profile.fields.bank'))->maxLength(20),
                    Textarea::make('notes')->label(__('bank.profile.fields.notes'))->rows(2)->columnSpanFull(),
                ]),
            Section::make(__('bank.profile.columns'))
                ->description(__('bank.profile.columns_help'))
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('settings.start_row')->label(__('bank.profile.fields.start_row'))->helperText(__('bank.profile.fields.start_row_help'))->integer()->minValue(1)->default(2)->required(),
                    $column('date_column', __('bank.profile.fields.date_column'))->required(),
                    Select::make('settings.date_format')
                        ->label(__('bank.profile.fields.date_format'))
                        ->options(['d/m/Y' => '31/12/2026', 'd/m/y' => '31/12/26', 'd-m-Y' => '31-12-2026', 'Y-m-d' => '2026-12-31', 'm/d/Y' => '12/31/2026', 'd M Y' => '31 Dec 2026', 'd.m.Y' => '31.12.2026'])
                        ->default('d/m/Y')
                        ->required()
                        ->native(false),
                    TagsInput::make('settings.description_columns')->label(__('bank.profile.fields.description_columns'))->helperText(__('bank.profile.fields.description_columns_help'))->required()->columnSpan(2),
                    $column('balance_column', __('bank.profile.fields.balance_column'))->helperText(__('bank.profile.fields.balance_column_help')),
                    Select::make('settings.amount_mode')->label(__('bank.profile.fields.amount_mode'))->options(BankAmountMode::options())->required()->live()->native(false)->columnSpan(2),
                    Select::make('settings.decimal_separator')->label(__('bank.profile.fields.decimal_separator'))->options([',' => __('bank.profile.decimal_comma'), '.' => __('bank.profile.decimal_dot')])->default('.')->required()->native(false),
                    $column('in_column', __('bank.profile.fields.in_column'))->visible(fn (Get $get): bool => $mode($get) === BankAmountMode::Split)->required(),
                    $column('out_column', __('bank.profile.fields.out_column'))->visible(fn (Get $get): bool => $mode($get) === BankAmountMode::Split)->required(),
                    $column('amount_column', __('bank.profile.fields.amount_column'))->visible(fn (Get $get): bool => in_array($mode($get), [BankAmountMode::Signed, BankAmountMode::Flag], true))->required(),
                    $column('flag_column', __('bank.profile.fields.flag_column'))->helperText(__('bank.profile.fields.flag_column_help'))->visible(fn (Get $get): bool => $mode($get) === BankAmountMode::Flag)->required(),
                    TagsInput::make('settings.out_flags')->label(__('bank.profile.fields.out_flags'))->default(['DB', 'D'])->visible(fn (Get $get): bool => $mode($get) === BankAmountMode::Flag),
                    Select::make('settings.delimiter')->label(__('bank.profile.fields.delimiter'))->options([',' => __('bank.profile.delimiter_comma'), ';' => __('bank.profile.delimiter_semicolon'), 'tab' => 'Tab', '|' => '|'])->placeholder(__('bank.profile.delimiter_auto'))->native(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label(__('bank.profile.fields.name'))->searchable()
                    ->description(fn (BankImportProfile $record): ?string => $record->notes),
                TextColumn::make('bank')->label(__('bank.profile.fields.bank'))->placeholder('–'),
                TextColumn::make('settings.amount_mode')->label(__('bank.profile.fields.amount_mode'))
                    ->formatStateUsing(fn (?string $state): string => BankAmountMode::tryFrom((string) $state)?->label() ?? '–'),
                IconColumn::make('is_preset')->label(__('bank.profile.fields.is_preset'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('copy')
                    ->label(__('bank.profile.copy'))
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->visible(fn (): bool => static::canCreate())
                    ->action(function (BankImportProfile $record): void {
                        $copy = DomainAction::run(fn () => app(SaveBankImportProfileAction::class)->execute([
                            'name' => mb_substr($record->name, 0, 85).' '.__('bank.profile.copy_suffix'),
                            'bank' => $record->bank,
                            'settings' => $record->settings,
                            'notes' => null,
                        ]));

                        Notification::make()->success()->title(__('bank.profile.copied'))->send();
                        redirect(static::getUrl('edit', ['record' => $copy]));
                    }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankImportProfiles::route('/'),
            'create' => CreateBankImportProfile::route('/create'),
            'edit' => EditBankImportProfile::route('/{record}/edit'),
        ];
    }
}
