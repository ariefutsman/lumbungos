<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningReceivables;

use App\Domain\Sales\Enums\SalesInvoiceKind;
use App\Domain\Sales\Models\SalesInvoice;
use App\Filament\Resources\OpeningReceivables\Pages\CreateOpeningReceivable;
use App\Filament\Resources\OpeningReceivables\Pages\EditOpeningReceivable;
use App\Filament\Resources\OpeningReceivables\Pages\ListOpeningReceivables;
use App\Filament\Resources\OpeningReceivables\Pages\ViewOpeningReceivable;
use App\Filament\Resources\OpeningReceivables\Schemas\OpeningReceivableForm;
use App\Filament\Resources\SalesInvoices\Schemas\SalesInvoiceInfolist;
use App\Filament\Resources\SalesInvoices\Tables\SalesInvoicesTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Saldo awal piutang per faktur (D-062): hanya Owner & Akuntan, sama seperti saldo awal akun.
 */
class OpeningReceivableResource extends Resource
{
    protected static ?string $model = SalesInvoice::class;

    protected static ?string $slug = 'saldo-awal-piutang';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.opening.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.opening.plural');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAnyOpening', SalesInvoice::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('createOpening', SalesInvoice::class) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return OpeningReceivableForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SalesInvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesInvoicesTable::configure($table, opening: true);
    }

    /**
     * @return Builder<SalesInvoice>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->where('kind', SalesInvoiceKind::Opening->value)
            ->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningReceivables::route('/'),
            'create' => CreateOpeningReceivable::route('/create'),
            'view' => ViewOpeningReceivable::route('/{record}'),
            'edit' => EditOpeningReceivable::route('/{record}/edit'),
        ];
    }
}
