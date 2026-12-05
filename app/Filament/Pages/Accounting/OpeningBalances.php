<?php

declare(strict_types=1);

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Actions\SaveOpeningBalancesAction;
use App\Domain\Accounting\Enums\AccountMappingKey;
use App\Domain\Accounting\Enums\JournalOrigin;
use App\Domain\Accounting\Enums\JournalStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Accounting\Services\AccountMappingService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Enums\Permission;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Support\BranchOptions;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use App\Support\Formatting\Rupiah;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Saldo awal akun neraca per cabang (PRD 7.8 bagian 1, D-032).
 *
 * @property-read Schema $form
 */
class OpeningBalances extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'saldo-awal';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->can(Permission::JournalCreate->value)
            && $user->can(Permission::JournalPost->value);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.accounting');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.opening_balance.title');
    }

    public function getTitle(): string
    {
        return __('accounting.opening_balance.title');
    }

    public function getSubheading(): ?string
    {
        return __('accounting.opening_balance.subheading');
    }

    public function mount(): void
    {
        $this->form->fill($this->stateFor(BranchOptions::defaultForCurrentUser()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('branch_id')
                            ->label(__('accounting.journal.fields.branch'))
                            ->options(fn (): array => BranchOptions::forCurrentUser())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                foreach ($this->stateFor(filled($state) ? (int) $state : null) as $key => $value) {
                                    if ($key !== 'branch_id') {
                                        $set($key, $value);
                                    }
                                }
                            })
                            ->native(false),
                        DatePicker::make('date')
                            ->label(__('accounting.opening_balance.date'))
                            ->helperText(__('accounting.opening_balance.date_help'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Html::make(fn (Get $get): ?HtmlString => $this->existingNotice(filled($get('branch_id')) ? (int) $get('branch_id') : null))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('accounting.opening_balance.lines'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('accounting.journal.fields.account'))->markAsRequired()->width('50%'),
                                TableColumn::make(__('accounting.journal.fields.debit'))->alignment(Alignment::End)->width('25%'),
                                TableColumn::make(__('accounting.journal.fields.credit'))->alignment(Alignment::End)->width('25%'),
                            ])
                            ->schema([
                                Select::make('account_id')
                                    ->label(__('accounting.journal.fields.account'))
                                    ->options(fn (): array => $this->accountOptions())
                                    ->searchable()
                                    ->required(),
                                MoneyInput::make('debit')->label(__('accounting.journal.fields.debit'))->prefix(null)->live(onBlur: true)->extraInputAttributes(['class' => 'lumbung-money']),
                                MoneyInput::make('credit')->label(__('accounting.journal.fields.credit'))->prefix(null)->live(onBlur: true)->extraInputAttributes(['class' => 'lumbung-money']),
                            ])
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->addActionLabel(__('accounting.journal.add_line'))
                            ->live(),
                        Html::make(fn (Get $get): HtmlString => $this->totals((array) $get('lines'))),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        try {
            $journal = $this->runDomainAction(fn () => app(SaveOpeningBalancesAction::class)->execute($this->user(), $state));
        } catch (Halt) {
            return;
        }

        Notification::make()
            ->success()
            ->title($journal === null
                ? __('accounting.opening_balance.cleared')
                : __('accounting.opening_balance.saved', ['number' => $journal->number]))
            ->send();

        $this->form->fill($this->stateFor((int) $state['branch_id']));
    }

    /**
     * @return list<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('accounting.opening_balance.save'))
                ->submit('save'),
        ];
    }

    /**
     * Isi form dari jurnal saldo awal cabang yang sudah ada (tanpa baris Saldo Awal Ekuitas yang dihitung otomatis).
     *
     * @return array<string, mixed>
     */
    private function stateFor(?int $branchId): array
    {
        $journal = $branchId === null ? null : $this->existing($branchId);
        $equityId = app(AccountMappingService::class)->accountId(AccountMappingKey::OpeningBalanceEquity);

        $lines = $journal?->lines()->get()
            ->reject(fn (JournalLine $line): bool => $line->account_id === $equityId)
            ->map(fn (JournalLine $line): array => [
                'account_id' => $line->account_id,
                'debit' => $line->debit->isZero() ? null : $line->debit->toDecimalString(),
                'credit' => $line->credit->isZero() ? null : $line->credit->toDecimalString(),
            ])
            ->values()
            ->all();

        return [
            'branch_id' => $branchId,
            'date' => $journal?->date->toDateString() ?? app(PeriodService::class)->today()->startOfMonth()->subDay()->toDateString(),
            'lines' => $lines === null || $lines === [] ? [['account_id' => null, 'debit' => null, 'credit' => null]] : $lines,
        ];
    }

    private function existing(int $branchId): ?Journal
    {
        return Journal::query()
            ->where('origin', JournalOrigin::OpeningBalance->value)
            ->where('branch_id', $branchId)
            ->where('status', JournalStatus::Posted->value)
            ->first();
    }

    private function existingNotice(?int $branchId): ?HtmlString
    {
        $journal = $branchId === null ? null : $this->existing($branchId);

        if ($journal === null) {
            return null;
        }

        return new HtmlString('<p class="lumbung-note">'.e(__('accounting.opening_balance.existing', [
            'number' => $journal->number,
            'date' => $journal->date->format('d/m/Y'),
        ])).'</p>');
    }

    /**
     * Akun neraca detail aktif, kecuali Saldo Awal Ekuitas (diisi otomatis).
     *
     * @return array<int, string>
     */
    private function accountOptions(): array
    {
        $equityId = app(AccountMappingService::class)->accountId(AccountMappingKey::OpeningBalanceEquity);

        return Account::query()
            ->postable()
            ->whereIn('type', ['asset', 'liability', 'equity'])
            ->when($equityId !== null, fn ($query) => $query->whereKeyNot($equityId))
            ->orderByRaw('code COLLATE "C"')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])
            ->all();
    }

    /**
     * @param  array<mixed>  $lines
     */
    private function totals(array $lines): HtmlString
    {
        $debit = Money::zero();
        $credit = Money::zero();

        foreach ($lines as $line) {
            $debit = $debit->plus(self::amount($line['debit'] ?? null));
            $credit = $credit->plus(self::amount($line['credit'] ?? null));
        }

        $difference = $debit->minus($credit);

        return new HtmlString(view('filament.accounting.opening-balance-totals', [
            'debit' => Rupiah::display($debit),
            'credit' => Rupiah::display($credit),
            // Selisih debit lebih besar masuk ke kredit Saldo Awal Ekuitas, dan sebaliknya.
            'equityDebit' => $difference->isNegative() ? Rupiah::display($difference->abs()) : '',
            'equityCredit' => $difference->isPositive() ? Rupiah::display($difference) : '',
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

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
