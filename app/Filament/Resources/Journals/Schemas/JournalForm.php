<?php

declare(strict_types=1);

namespace App\Filament\Resources\Journals\Schemas;

use App\Domain\Accounting\Models\Account;
use App\Domain\Period\Services\PeriodService;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyInput;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Form jurnal umum manual (PRD 7.5): satu cabang per jurnal (D-031), baris debit/kredit dengan total langsung.
 */
class JournalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->description(__('accounting.journal.draft_help'))
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('accounting.journal.fields.date'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn (): string => app(PeriodService::class)->today()->toDateString())
                            ->required(),
                        Select::make('branch_id')
                            ->label(__('accounting.journal.fields.branch'))
                            ->options(fn (): array => BranchOptions::forCurrentUser())
                            ->default(fn (): ?int => BranchOptions::defaultForCurrentUser())
                            ->required()
                            ->native(false),
                        TextInput::make('reference')
                            ->label(__('accounting.journal.fields.reference'))
                            ->maxLength(100),
                        Textarea::make('description')
                            ->label(__('accounting.journal.fields.description'))
                            ->required()
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('accounting.journal.fields.lines'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('accounting.journal.fields.account'))->markAsRequired()->width('38%'),
                                TableColumn::make(__('accounting.journal.fields.memo'))->width('22%'),
                                TableColumn::make(__('accounting.journal.fields.debit'))->alignment(Alignment::End)->width('20%'),
                                TableColumn::make(__('accounting.journal.fields.credit'))->alignment(Alignment::End)->width('20%'),
                            ])
                            ->schema([
                                Select::make('account_id')
                                    ->label(__('accounting.journal.fields.account'))
                                    ->options(fn (): array => self::accountOptions())
                                    ->searchable()
                                    ->required(),
                                TextInput::make('memo')
                                    ->label(__('accounting.journal.fields.memo'))
                                    ->maxLength(255),
                                MoneyInput::make('debit')
                                    ->label(__('accounting.journal.fields.debit'))
                                    ->prefix(null)
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                                MoneyInput::make('credit')
                                    ->label(__('accounting.journal.fields.credit'))
                                    ->prefix(null)
                                    ->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'lumbung-money']),
                            ])
                            ->defaultItems(2)
                            ->minItems(2)
                            ->reorderable(false)
                            ->addActionLabel(__('accounting.journal.add_line'))
                            ->live(),
                        Html::make(fn (Get $get): HtmlString => self::totals((array) $get('lines'))),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function accountOptions(): array
    {
        return Account::query()
            ->postable()
            ->orderByRaw('code COLLATE "C"')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }

    /**
     * @param  array<mixed>  $lines
     */
    private static function totals(array $lines): HtmlString
    {
        $debit = Money::zero();
        $credit = Money::zero();

        foreach ($lines as $line) {
            $debit = $debit->plus(self::amount($line['debit'] ?? null));
            $credit = $credit->plus(self::amount($line['credit'] ?? null));
        }

        $difference = $debit->minus($credit)->abs();
        $balanced = $difference->isZero() && $debit->isPositive();

        return new HtmlString(view('filament.accounting.journal-totals', [
            'debit' => Rupiah::display($debit),
            'credit' => Rupiah::display($credit),
            'difference' => Rupiah::display($difference),
            'balanced' => $balanced,
            'empty' => $debit->isZero() && $credit->isZero(),
        ])->render());
    }

    private static function amount(mixed $value): Money
    {
        if (! is_string($value) || preg_match('/^\d{1,18}(\.\d{1,2})?$/', trim($value)) !== 1) {
            return Money::zero();
        }

        try {
            return Money::of(trim($value));
        } catch (Throwable) {
            return Money::zero();
        }
    }
}
