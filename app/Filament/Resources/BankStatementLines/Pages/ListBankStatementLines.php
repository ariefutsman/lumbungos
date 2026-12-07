<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankStatementLines\Pages;

use App\Domain\CashBank\Actions\DeleteBankStatementAction;
use App\Domain\CashBank\Actions\ImportBankStatementAction;
use App\Domain\CashBank\Models\BankStatement;
use App\Domain\CashBank\Models\CashBankAccount;
use App\Domain\CashBank\Services\BankMatcher;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Pages\CashBank\BankReconciliationPage;
use App\Filament\Resources\BankImportProfiles\BankImportProfileResource;
use App\Filament\Resources\BankStatementLines\BankStatementLineResource;
use App\Filament\Support\BankOptions;
use App\Filament\Support\DomainAction;
use App\Models\User;
use App\Support\Throttle\ActionThrottle;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Set;

class ListBankStatementLines extends ListRecords
{
    protected static string $resource = BankStatementLineResource::class;

    public function getSubheading(): ?string
    {
        return __('bank.statement.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(__('bank.actions.import'))
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => $this->user()->can('create', BankStatement::class))
                ->modalHeading(__('bank.actions.import'))
                ->modalDescription(__('bank.actions.import_help'))
                ->schema([
                    Select::make('cash_bank_account_id')
                        ->label(__('bank.fields.account'))
                        ->options(fn (): array => BankOptions::bankAccounts())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set, mixed $state) => $set('bank_import_profile_id', BankOptions::lastProfileFor($state)))
                        ->native(false),
                    Select::make('bank_import_profile_id')
                        ->label(__('bank.fields.profile'))
                        ->helperText(__('bank.actions.profile_help'))
                        ->options(fn (): array => BankOptions::profiles())
                        ->required()
                        ->native(false),
                    FileUpload::make('file')
                        ->label(__('bank.fields.file'))
                        ->disk(config('import.disk'))
                        ->directory(fn (): string => 'imports/'.app(CurrentCompany::class)->id().'/bank')
                        ->visibility('private')
                        ->storeFileNamesIn('file_name')
                        ->helperText(__('import.page.file_types'))
                        ->maxSize((int) config('import.max_file_kb'))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $statement = DomainAction::run(function () use ($data) {
                        ActionThrottle::hit('imports', $this->user()->id);

                        return app(ImportBankStatementAction::class)->execute(
                            $this->user(),
                            (int) $data['cash_bank_account_id'],
                            (int) $data['bank_import_profile_id'],
                            (string) $data['file'],
                            (string) ($data['file_name'] ?? basename((string) $data['file'])),
                        );
                    });
                    $skipped = (array) $statement->getAttribute('skipped_rows');

                    Notification::make()
                        ->success()
                        ->title(__('bank.actions.imported', ['lines' => $statement->lines_count, 'matched' => $statement->matched_count]))
                        ->body(implode(' ', array_filter([
                            $statement->duplicates_count > 0 ? __('bank.actions.imported_duplicates', ['count' => $statement->duplicates_count]) : null,
                            $skipped !== [] ? __('bank.actions.imported_skipped', ['rows' => implode(', ', array_slice($skipped, 0, 15)).(count($skipped) > 15 ? ', …' : '')]) : null,
                        ])) ?: null)
                        ->persistent()
                        ->send();
                }),
            Action::make('auto_match')
                ->label(__('bank.actions.auto_match'))
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->visible(fn (): bool => BankStatementLineResource::canReconcile())
                ->schema([
                    Select::make('cash_bank_account_id')->label(__('bank.fields.account'))->options(fn (): array => BankOptions::bankAccounts())->required()->native(false),
                ])
                ->action(function (array $data): void {
                    $cashBank = CashBankAccount::query()->accessibleBy($this->user())->findOrFail((int) $data['cash_bank_account_id']);
                    $count = DomainAction::run(fn (): int => app(BankMatcher::class)->autoMatch($cashBank));

                    Notification::make()->success()->title(__('bank.actions.auto_matched', ['count' => $count]))->send();
                }),
            ActionGroup::make([
                Action::make('reconcile')
                    ->label(__('bank.reconciliation.title'))
                    ->icon('heroicon-o-scale')
                    ->visible(fn (): bool => BankReconciliationPage::canAccess())
                    ->url(fn (): string => BankReconciliationPage::getUrl()),
                Action::make('profiles')
                    ->label(__('bank.profile.plural'))
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->visible(fn (): bool => BankImportProfileResource::canViewAny())
                    ->url(fn (): string => BankImportProfileResource::getUrl()),
                Action::make('delete_statement')
                    ->label(__('bank.actions.delete_statement'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => BankStatementLineResource::canReconcile())
                    ->modalDescription(__('bank.actions.delete_statement_help'))
                    ->schema([
                        Select::make('bank_statement_id')
                            ->label(__('bank.fields.statement'))
                            ->options(fn (): array => BankStatement::query()->where('matched_count', 0)->latest('id')->limit(100)->get()
                                ->mapWithKeys(fn (BankStatement $statement): array => [$statement->id => BankStatementLineResource::statementLabel($statement)])->all())
                            ->required()
                            ->native(false),
                    ])
                    ->action(function (array $data): void {
                        DomainAction::run(fn () => app(DeleteBankStatementAction::class)->execute(BankStatement::query()->findOrFail((int) $data['bank_statement_id'])));
                        Notification::make()->success()->title(__('bank.actions.statement_deleted'))->send();
                    }),
            ])->label(__('bank.actions.more'))->button()->color('gray'),
        ];
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
