<?php

declare(strict_types=1);

namespace App\Filament\Resources\DocumentNumberFormats;

use App\Domain\Accounting\Actions\UpdateDocumentNumberFormatAction;
use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Services\DocumentNumberFormatter;
use App\Domain\Accounting\Services\DocumentNumberService;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Models\Branch;
use App\Filament\Resources\DocumentNumberFormats\Pages\ListDocumentNumberFormats;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Format penomoran per jenis dokumen (PRD 6.4). Jenis dokumen tetap; hanya formatnya yang bisa diubah.
 */
class DocumentNumberFormatResource extends Resource
{
    protected static ?string $model = DocumentNumberFormat::class;

    protected static ?string $slug = 'penomoran';

    protected static ?int $navigationSort = 50;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('accounting.number_format.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.number_format.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('format')
                ->label(__('accounting.number_format.fields.format'))
                ->helperText(__('accounting.number_format.help'))
                ->required()
                ->maxLength(100)
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                    $error = app(DocumentNumberFormatter::class)->validate((string) $value);

                    if ($error !== null) {
                        $fail(__('accounting.errors.number_format.'.$error));
                    }
                })
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->paginated(false)
            ->description(__('accounting.number_format.change_warning'))
            ->columns([
                TextColumn::make('doc_type')
                    ->label(__('accounting.number_format.fields.doc_type'))
                    ->formatStateUsing(fn (DocumentType $state): string => "{$state->value} · {$state->label()}"),
                TextColumn::make('format')
                    ->label(__('accounting.number_format.fields.format'))
                    ->fontFamily('mono'),
                TextColumn::make('example')
                    ->label(__('accounting.number_format.fields.example'))
                    ->state(fn (DocumentNumberFormat $record): string => app(DocumentNumberService::class)->preview(
                        $record->format,
                        (string) (Branch::query()->orderBy('code')->value('code') ?? 'PST'),
                        app(PeriodService::class)->today(),
                    ))
                    ->fontFamily('mono'),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (Model $record, array $data): Model => app(UpdateDocumentNumberFormatAction::class)->execute($record, (string) $data['format'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentNumberFormats::route('/'),
        ];
    }
}
