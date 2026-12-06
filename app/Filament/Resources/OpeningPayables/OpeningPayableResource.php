<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpeningPayables;

use App\Domain\Purchasing\Enums\PurchaseInvoiceKind;
use App\Domain\Purchasing\Models\PurchaseInvoice;
use App\Filament\Resources\OpeningPayables\Pages\CreateOpeningPayable;
use App\Filament\Resources\OpeningPayables\Pages\EditOpeningPayable;
use App\Filament\Resources\OpeningPayables\Pages\ListOpeningPayables;
use App\Filament\Resources\OpeningPayables\Pages\ViewOpeningPayable;
use App\Filament\Resources\OpeningPayables\Schemas\OpeningPayableForm;
use App\Filament\Resources\PurchaseInvoices\Schemas\PurchaseInvoiceInfolist;
use App\Filament\Resources\PurchaseInvoices\Tables\PurchaseInvoicesTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Saldo awal utang per faktur supplier (D-076): hanya Owner & Akuntan, sama seperti saldo awal akun.
 */
class OpeningPayableResource extends Resource
{
    protected static ?string $model = PurchaseInvoice::class;

    protected static ?string $slug = 'saldo-awal-utang';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.purchasing');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.opening.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.opening.plural');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAnyOpening', PurchaseInvoice::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('createOpening', PurchaseInvoice::class) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return OpeningPayableForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PurchaseInvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseInvoicesTable::configure($table, opening: true);
    }

    /**
     * @return Builder<PurchaseInvoice>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->where('kind', PurchaseInvoiceKind::Opening->value)
            ->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningPayables::route('/'),
            'create' => CreateOpeningPayable::route('/create'),
            'view' => ViewOpeningPayable::route('/{record}'),
            'edit' => EditOpeningPayable::route('/{record}/edit'),
        ];
    }
}
