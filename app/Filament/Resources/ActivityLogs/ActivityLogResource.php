<?php

declare(strict_types=1);

namespace App\Filament\Resources\ActivityLogs;

use App\Domain\Audit\Models\Activity;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Log audit hanya-baca (PRD 13, D-091): siapa, kapan, apa, dan nilai sebelum/sesudah.
 */
class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'log-audit';

    protected static ?int $navigationSort = 90;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('audit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('audit.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('audit.label'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('created_at')
                        ->label(__('audit.fields.time'))
                        ->dateTime('d/m/Y H:i:s'),
                    TextEntry::make('user.name')
                        ->label(__('audit.fields.user'))
                        ->placeholder(__('audit.system')),
                    TextEntry::make('event')
                        ->label(__('audit.fields.event'))
                        ->badge()
                        ->state(fn (Activity $record): string => $record->eventLabel())
                        ->color(fn (Activity $record): string => self::eventColor($record->event)),
                    TextEntry::make('log_name')
                        ->label(__('audit.fields.module'))
                        ->state(fn (Activity $record): string => $record->moduleLabel()),
                    TextEntry::make('subject')
                        ->label(__('audit.fields.subject'))
                        ->state(fn (Activity $record): string => $record->subjectLabel()),
                    TextEntry::make('description')
                        ->label(__('audit.fields.description'))
                        ->state(fn (Activity $record): string => $record->description === $record->event ? '–' : $record->description),
                    TextEntry::make('properties')
                        ->label(__('audit.fields.properties'))
                        ->state(fn (Activity $record): ?string => $record->properties?->isNotEmpty() ? json_encode($record->properties->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null)
                        ->placeholder('–')
                        ->fontFamily('mono')
                        ->columnSpanFull(),
                ]),
            Section::make(__('audit.fields.changes'))
                ->columnSpanFull()
                ->schema([
                    View::make('filament.inventory.document-lines')
                        ->viewData(fn (Activity $record): array => [
                            'columns' => [
                                'attribute' => ['label' => __('audit.fields.attribute')],
                                'old' => ['label' => __('audit.fields.old')],
                                'new' => ['label' => __('audit.fields.new')],
                            ],
                            'rows' => collect($record->changeRows())->map(fn (array $pair, string $attribute): array => [
                                'attribute' => $attribute,
                                'old' => self::display($pair[0]),
                                'new' => self::display($pair[1]),
                            ])->values()->all(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'subject']))
            ->emptyStateHeading(__('audit.empty'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('audit.fields.time'))
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label(__('audit.fields.user'))
                    ->placeholder(__('audit.system')),
                TextColumn::make('event')
                    ->label(__('audit.fields.event'))
                    ->badge()
                    ->state(fn (Activity $record): string => $record->eventLabel())
                    ->color(fn (Activity $record): string => self::eventColor($record->event)),
                TextColumn::make('log_name')
                    ->label(__('audit.fields.module'))
                    ->state(fn (Activity $record): string => $record->moduleLabel()),
                TextColumn::make('subject')
                    ->label(__('audit.fields.subject'))
                    ->state(fn (Activity $record): string => $record->subjectLabel()),
                TextColumn::make('changes_count')
                    ->label(__('audit.fields.changed'))
                    ->state(fn (Activity $record): string => implode(', ', array_slice(array_keys($record->changeRows()), 0, 4)).(count($record->changeRows()) > 4 ? ', …' : ''))
                    ->color('gray')
                    ->wrap(),
            ])
            ->filters([
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label(__('audit.filters.from'))->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label(__('audit.filters.until'))->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', $date.' 00:00:00'))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<=', $date.' 23:59:59'))),
                SelectFilter::make('causer_id')
                    ->label(__('audit.fields.user'))
                    ->options(fn (): array => app(CurrentCompany::class)->getOrFail()->users()->orderBy('name')->pluck('name', 'users.id')->all()),
                SelectFilter::make('event')
                    ->label(__('audit.fields.event'))
                    ->options(fn (): array => __('audit.events')),
                SelectFilter::make('log_name')
                    ->label(__('audit.fields.module'))
                    ->options(fn (): array => __('audit.modules')),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view' => ViewActivityLog::route('/{record}'),
        ];
    }

    private static function eventColor(?string $event): string
    {
        return match ($event) {
            'created' => 'success',
            'posted', 'closed' => 'info',
            'reopened' => 'warning',
            'voided', 'deleted' => 'danger',
            'updated' => 'warning',
            default => 'gray',
        };
    }

    private static function display(mixed $value): string
    {
        return match (true) {
            $value === null => '–',
            is_bool($value) => $value ? __('audit.yes') : __('audit.no'),
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }
}
