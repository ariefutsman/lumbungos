<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankStatementLines;

use App\Domain\CashBank\Actions\CreateTransactionFromBankLineAction;
use App\Domain\CashBank\Enums\BankLineStatus;
use App\Domain\CashBank\Enums\BankTransactionKind;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\BankStatementLine;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\CashBank\Services\BankRuleSuggester;
use App\Filament\Resources\BankStatementLines\Pages\ListBankStatementLines;
use App\Filament\Support\BankOptions;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\CashOptions;
use App\Filament\Support\DomainAction;
use App\Filament\Support\MoneyColumn;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\PurchaseOptions;
use App\Filament\Support\SalesOptions;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mutasi bank (PRD 10.2): baris mutasi hasil impor, status cocok, dan tindakan pencocokan.
 */
class BankStatementLineResource extends Resource
{
    protected static ?string $model = BankStatementLine::class;

    protected static ?string $slug = 'mutasi-bank';

    protected static ?int $navigationSort = 50;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.cash_bank');
    }

    public static function getNavigationLabel(): string
    {
        return __('bank.statement.title');
    }

    public static function getModelLabel(): string
    {
        return __('bank.statement.line');
    }

    public static function getPluralModelLabel(): string
    {
        return __('bank.statement.title');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Hanya mutasi rekening yang boleh diakses user (rekening bersama atau di cabangnya).
     *
     * @return Builder<BankStatementLine>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();

        return parent::getEloquentQuery()->when($user !== null, fn (Builder $query) => $query->whereIn(
            'cash_bank_account_id',
            CashBankAccount::query()->accessibleBy($user)->select('id'),
        ));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['cashBankAccount.account', 'journalLine.journal', 'statement']))
            ->emptyStateHeading(__('bank.statement.empty'))
            ->emptyStateDescription(__('bank.statement.empty_help'))
            ->columns([
                TextColumn::make('date')->label(__('bank.fields.date'))->date('d/m/Y')->sortable(),
                TextColumn::make('cashBankAccount.account.code')
                    ->label(__('bank.fields.account'))
                    ->state(fn (BankStatementLine $record): string => $record->cashBankAccount?->account?->code ?? '–')
                    ->toggleable(isToggledHiddenByDefault: count(BankOptions::bankAccounts()) <= 1),
                TextColumn::make('description')->label(__('bank.fields.description'))->wrap()->searchable(query: fn (Builder $query, string $search): Builder => $query->where('description', 'ILIKE', '%'.$search.'%')),
                MoneyColumn::make('amount_in')->label(__('bank.fields.in'))
                    ->formatStateUsing(fn ($state) => $state->isZero() ? '' : Rupiah::display($state)),
                MoneyColumn::make('amount_out')->label(__('bank.fields.out'))
                    ->formatStateUsing(fn ($state) => $state->isZero() ? '' : Rupiah::display($state)),
                MoneyColumn::make('balance')->label(__('bank.fields.balance'))->placeholder('–')->toggleable(),
                TextColumn::make('status')->label(__('bank.fields.status'))->badge()
                    ->formatStateUsing(fn (BankLineStatus $state): string => $state->label())
                    ->color(fn (BankLineStatus $state): string => $state->color()),
                TextColumn::make('journalLine.journal.number')
                    ->label(__('bank.fields.book'))
                    ->state(fn (BankStatementLine $record): ?string => $record->journalLine === null ? null : implode(' · ', array_filter([$record->journalLine->journal?->number, $record->journalLine->journal?->reference])))
                    ->description(fn (BankStatementLine $record): ?string => $record->journalLine?->date->format('d/m/Y'))
                    ->wrap()
                    ->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('cash_bank_account_id')->label(__('bank.fields.account'))->options(fn (): array => BankOptions::bankAccounts()),
                SelectFilter::make('status')->label(__('bank.fields.status'))->options(BankLineStatus::options()),
                SelectFilter::make('bank_statement_id')->label(__('bank.fields.statement'))
                    ->options(fn (): array => BankStatement::query()->latest('id')->limit(100)->get()
                        ->mapWithKeys(fn (BankStatement $statement): array => [$statement->id => self::statementLabel($statement)])->all()),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label(__('bank.fields.from'))->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label(__('bank.fields.until'))->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('date', '<=', $date))),
            ])
            ->recordActions([
                self::matchAction(),
                self::createTransactionAction(),
                ActionGroup::make([
                    Action::make('ignore')
                        ->label(__('bank.actions.ignore'))
                        ->icon('heroicon-o-eye-slash')
                        ->requiresConfirmation()
                        ->modalDescription(__('bank.actions.ignore_help'))
                        ->visible(fn (BankStatementLine $record): bool => self::canReconcile() && $record->status === BankLineStatus::Unmatched)
                        ->action(fn (BankStatementLine $record) => DomainAction::run(fn () => app(BankMatcher::class)->ignore($record, true))),
                    Action::make('unignore')
                        ->label(__('bank.actions.unignore'))
                        ->icon('heroicon-o-eye')
                        ->visible(fn (BankStatementLine $record): bool => self::canReconcile() && $record->status === BankLineStatus::Ignored)
                        ->action(fn (BankStatementLine $record) => DomainAction::run(fn () => app(BankMatcher::class)->ignore($record, false))),
                    Action::make('unmatch')
                        ->label(__('bank.actions.unmatch'))
                        ->icon('heroicon-o-link-slash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription(__('bank.actions.unmatch_help'))
                        ->visible(fn (BankStatementLine $record): bool => self::canReconcile() && $record->status->isMatched())
                        ->action(fn (BankStatementLine $record) => DomainAction::run(fn () => app(BankMatcher::class)->unmatch($record))),
                ]),
            ])
            ->toolbarActions([]);
    }

    public static function matchAction(): Action
    {
        return Action::make('match')
            ->label(__('bank.actions.match'))
            ->icon('heroicon-o-link')
            ->visible(fn (BankStatementLine $record): bool => self::canReconcile() && $record->status === BankLineStatus::Unmatched)
            ->modalHeading(fn (BankStatementLine $record): string => __('bank.actions.match_heading', ['amount' => Rupiah::display($record->amount()), 'date' => $record->date->format('d/m/Y')]))
            ->modalDescription(fn (BankStatementLine $record): string => $record->description)
            ->schema(fn (BankStatementLine $record): array => [
                Select::make('journal_line_id')
                    ->label(__('bank.fields.candidate'))
                    ->helperText(__('bank.actions.match_help'))
                    ->options(BankOptions::candidates($record))
                    ->noOptionsMessage(__('bank.actions.no_candidates'))
                    ->required()
                    ->native(false),
            ])
            ->action(function (BankStatementLine $record, array $data): void {
                DomainAction::run(fn () => app(BankMatcher::class)->match(self::user(), $record, (int) $data['journal_line_id']));
                Notification::make()->success()->title(__('bank.actions.matched'))->send();
            });
    }

    public static function createTransactionAction(): Action
    {
        return Action::make('create_transaction')
            ->label(__('bank.actions.create'))
            ->icon('heroicon-o-plus-circle')
            ->color('gray')
            ->visible(fn (BankStatementLine $record): bool => self::canReconcile() && $record->status === BankLineStatus::Unmatched)
            ->modalHeading(fn (BankStatementLine $record): string => __('bank.actions.create_heading', ['amount' => Rupiah::display($record->amount()), 'date' => $record->date->format('d/m/Y')]))
            ->modalDescription(fn (BankStatementLine $record): string => $record->description)
            ->fillForm(fn (BankStatementLine $record): array => [
                'kind' => $record->isIncoming() ? BankTransactionKind::CashIn->value : BankTransactionKind::CashOut->value,
                'branch_id' => $record->cashBankAccount?->branch_id ?? BranchOptions::defaultForCurrentUser(),
                'account_id' => app(BankRuleSuggester::class)->suggest($record)?->account_id,
                'notes' => $record->description,
                'allocations' => [],
            ])
            ->schema(fn (BankStatementLine $record): array => [
                Select::make('kind')->label(__('bank.fields.kind'))->options(BankTransactionKind::options($record->isIncoming()))->required()->live()->native(false),
                Select::make('branch_id')->label(__('sales.fields.branch'))->options(fn (): array => BranchOptions::forCurrentUser())->required()->native(false),
                Select::make('account_id')
                    ->label(__('bank.fields.counter_account'))
                    ->helperText(fn (): ?string => app(BankRuleSuggester::class)->suggest($record) !== null ? __('bank.actions.rule_suggested') : null)
                    ->options(fn (): array => CashOptions::lineAccounts())
                    ->searchable()
                    ->required()
                    ->visible(fn (Get $get): bool => in_array($get('kind'), [BankTransactionKind::CashIn->value, BankTransactionKind::CashOut->value], true)),
                Select::make('customer_id')
                    ->label(__('sales.fields.customer'))
                    ->options(fn (): array => SalesOptions::customers())
                    ->searchable()
                    ->required()
                    ->live()
                    ->visible(fn (Get $get): bool => $get('kind') === BankTransactionKind::Receipt->value),
                Select::make('supplier_id')
                    ->label(__('purchasing.fields.supplier'))
                    ->options(fn (): array => PurchaseOptions::suppliers())
                    ->searchable()
                    ->required()
                    ->live()
                    ->visible(fn (Get $get): bool => $get('kind') === BankTransactionKind::SupplierPayment->value),
                Repeater::make('allocations')
                    ->label(__('bank.fields.allocations'))
                    ->helperText(__('bank.actions.allocation_help'))
                    ->visible(fn (Get $get): bool => in_array($get('kind'), [BankTransactionKind::Receipt->value, BankTransactionKind::SupplierPayment->value], true))
                    ->schema([
                        Select::make('invoice_id')
                            ->label(__('bank.fields.invoice'))
                            ->options(fn (Get $get): array => $get('../../kind') === BankTransactionKind::Receipt->value
                                ? SalesOptions::openInvoices($get('../../customer_id'))
                                : PurchaseOptions::openInvoices($get('../../supplier_id')))
                            ->required()
                            ->native(false),
                        MoneyInput::make('amount')->label(__('bank.fields.amount'))->required(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->reorderable(false),
                TextInput::make('notes')->label(__('bank.fields.notes'))->maxLength(1000),
            ])
            ->action(function (BankStatementLine $record, array $data): void {
                $kind = BankTransactionKind::from((string) $data['kind']);
                $key = $kind === BankTransactionKind::Receipt ? 'sales_invoice_id' : 'purchase_invoice_id';
                $data['allocations'] = array_map(fn (array $row): array => [$key => $row['invoice_id'] ?? null, 'amount' => $row['amount'] ?? null, 'withholding' => '0'], (array) ($data['allocations'] ?? []));

                DomainAction::run(fn () => app(CreateTransactionFromBankLineAction::class)->execute(self::user(), $record, $kind, $data));
                Notification::make()->success()->title(__('bank.actions.created'))->send();
            });
    }

    public static function statementLabel(BankStatement $statement): string
    {
        return implode(' · ', array_filter([
            $statement->period_start?->format('d/m/Y').' – '.$statement->period_end?->format('d/m/Y'),
            $statement->file_name,
        ]));
    }

    public static function canReconcile(): bool
    {
        return auth()->user()?->can('reconcile', BankStatementLine::class) ?? false;
    }

    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankStatementLines::route('/'),
        ];
    }
}
