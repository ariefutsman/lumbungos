<?php

declare(strict_types=1);

namespace App\Filament\Resources\ImportBatches;

use App\Domain\Import\Actions\RunImportAction;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportBatch;
use App\Filament\Resources\ImportBatches\Pages\ListImportBatches;
use App\Filament\Resources\ImportBatches\Pages\ViewImportBatch;
use App\Filament\Support\DomainAction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Riwayat impor (PRD 10.1): jenis, file, jumlah baris, sukses, gagal, user, waktu; pratinjau error & proses.
 */
class ImportBatchResource extends Resource
{
    protected static ?string $model = ImportBatch::class;

    protected static ?string $slug = 'riwayat-impor';

    protected static ?int $navigationSort = 81;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('import.batch.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('import.batch.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('import.batch.summary'))
                ->columns(['default' => 2, 'md' => 4])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('type')->label(__('import.fields.type'))->formatStateUsing(fn (ImportType $state): string => $state->label()),
                    TextEntry::make('status')->label(__('import.fields.status'))->badge()
                        ->formatStateUsing(fn (ImportStatus $state): string => $state->label())
                        ->color(fn (ImportStatus $state): string => $state->color()),
                    TextEntry::make('file_name')->label(__('import.fields.file')),
                    TextEntry::make('options')->label(__('import.fields.options'))
                        ->state(fn (ImportBatch $record): string => self::optionsLabel($record))
                        ->placeholder('–'),
                    TextEntry::make('total_rows')->label(__('import.fields.total_rows')),
                    TextEntry::make('valid_rows')->label(__('import.fields.valid_rows')),
                    TextEntry::make('success_rows')->label(__('import.fields.success_rows'))
                        ->visible(fn (ImportBatch $record): bool => $record->processed_at !== null),
                    TextEntry::make('failed_rows')->label(__('import.fields.failed_rows'))
                        ->visible(fn (ImportBatch $record): bool => $record->processed_at !== null),
                    TextEntry::make('creator.name')->label(__('import.fields.user')),
                    TextEntry::make('created_at')->label(__('import.fields.uploaded_at'))->dateTime('d/m/Y H:i'),
                    TextEntry::make('processed_at')->label(__('import.fields.processed_at'))->dateTime('d/m/Y H:i')->placeholder('–'),
                    TextEntry::make('next')
                        ->label(__('import.batch.next_step'))
                        ->state(fn (ImportBatch $record): string => self::nextStep($record))
                        ->columnSpanFull(),
                    TextEntry::make('failure')->label(__('import.fields.failure'))->color('danger')
                        ->visible(fn (ImportBatch $record): bool => filled($record->failure))
                        ->columnSpanFull(),
                ]),
            Section::make(__('import.batch.errors'))
                ->description(fn (ImportBatch $record): string => __('import.batch.errors_help', ['count' => $record->errorCount()]))
                ->visible(fn (ImportBatch $record): bool => $record->errorCount() > 0)
                ->columnSpanFull()
                ->schema([
                    View::make('filament.inventory.document-lines')
                        ->viewData(fn (ImportBatch $record): array => [
                            'compact' => true,
                            'columns' => [
                                'row' => ['label' => __('import.fields.row')],
                                'column' => ['label' => __('import.fields.column')],
                                'message' => ['label' => __('import.fields.message')],
                            ],
                            'rows' => collect($record->errors ?? [])->take(500)->map(fn (array $error): array => [
                                'row' => $error['row'],
                                'column' => $error['column'] ?? '–',
                                'message' => $error['message'],
                            ])->all(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('creator'))
            ->emptyStateHeading(__('import.batch.empty'))
            ->poll(fn (): ?string => ImportBatch::query()->whereIn('status', [ImportStatus::Queued->value, ImportStatus::Processing->value])->exists() ? '5s' : null)
            ->columns([
                TextColumn::make('created_at')->label(__('import.fields.uploaded_at'))->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('type')->label(__('import.fields.type'))->formatStateUsing(fn (ImportType $state): string => $state->label()),
                TextColumn::make('file_name')->label(__('import.fields.file'))->limit(40),
                TextColumn::make('status')->label(__('import.fields.status'))->badge()
                    ->formatStateUsing(fn (ImportStatus $state): string => $state->label())
                    ->color(fn (ImportStatus $state): string => $state->color()),
                TextColumn::make('total_rows')->label(__('import.fields.total_rows'))->alignEnd(),
                TextColumn::make('success_rows')->label(__('import.fields.success_rows'))->alignEnd()
                    ->state(fn (ImportBatch $record): string => $record->processed_at === null ? '–' : (string) $record->success_rows),
                TextColumn::make('failed_rows')->label(__('import.fields.failed_rows'))->alignEnd()
                    ->state(fn (ImportBatch $record): int => $record->processed_at === null ? count(array_unique(array_column($record->errors ?? [], 'row'))) : $record->failed_rows)
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('creator.name')->label(__('import.fields.user')),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('import.fields.type'))->options(ImportType::options()),
                SelectFilter::make('status')->label(__('import.fields.status'))->options(ImportStatus::options()),
            ])
            ->recordActions([
                ViewAction::make(),
                self::runAction(),
                self::errorFileAction(),
            ])
            ->toolbarActions([]);
    }

    public static function runAction(): Action
    {
        return Action::make('run')
            ->label(__('import.actions.run'))
            ->icon('heroicon-o-play')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(__('import.actions.run_heading'))
            ->modalDescription(fn (ImportBatch $record): string => $record->type->isAtomic()
                ? __('import.actions.run_atomic', ['count' => $record->valid_rows])
                : __('import.actions.run_rows', ['count' => $record->valid_rows, 'failed' => $record->total_rows - $record->valid_rows]))
            ->visible(function (ImportBatch $record): bool {
                /** @var User|null $user */
                $user = auth()->user();

                return $user?->can('run', $record) ?? false;
            })
            ->action(function (ImportBatch $record): void {
                /** @var User $user */
                $user = auth()->user();
                DomainAction::run(fn () => app(RunImportAction::class)->execute($user, $record));

                Notification::make()->success()->title(__('import.actions.queued'))->send();
            });
    }

    public static function errorFileAction(): Action
    {
        return Action::make('error_file')
            ->label(__('import.actions.error_file'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (ImportBatch $record): bool => filled($record->error_file_path) && Storage::disk(config('import.disk'))->exists($record->error_file_path))
            ->action(fn (ImportBatch $record): StreamedResponse => Storage::disk(config('import.disk'))
                ->download((string) $record->error_file_path, 'error-impor-'.$record->id.'.xlsx'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImportBatches::route('/'),
            'view' => ViewImportBatch::route('/{record}'),
        ];
    }

    private static function optionsLabel(ImportBatch $record): string
    {
        $options = $record->options ?? [];

        return collect([
            isset($options['date']) ? __('import.fields.date').': '.CarbonImmutable::parse($options['date'])->format('d/m/Y') : null,
            isset($options['post']) ? ($options['post'] ? __('import.fields.post') : __('import.fields.draft')) : null,
        ])->filter()->implode(' · ') ?: '–';
    }

    private static function nextStep(ImportBatch $record): string
    {
        return match (true) {
            $record->status === ImportStatus::Validated && $record->isRunnable() && $record->errorCount() === 0 => __('import.batch.next_ready'),
            $record->status === ImportStatus::Validated && $record->isRunnable() => __('import.batch.next_partial'),
            $record->status === ImportStatus::Validated => __('import.batch.next_fix'),
            default => $record->status->label(),
        };
    }
}
