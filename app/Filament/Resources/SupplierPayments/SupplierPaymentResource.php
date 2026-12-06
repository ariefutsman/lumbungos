<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupplierPayments;

use App\Domain\Purchasing\Models\SupplierPayment;
use App\Filament\Resources\SupplierPayments\Pages\CreateSupplierPayment;
use App\Filament\Resources\SupplierPayments\Pages\EditSupplierPayment;
use App\Filament\Resources\SupplierPayments\Pages\ListSupplierPayments;
use App\Filament\Resources\SupplierPayments\Pages\ViewSupplierPayment;
use App\Filament\Resources\SupplierPayments\Schemas\SupplierPaymentForm;
use App\Filament\Resources\SupplierPayments\Schemas\SupplierPaymentInfolist;
use App\Filament\Resources\SupplierPayments\Tables\SupplierPaymentsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pembayaran ke supplier (PAY, PRD 7.3, D-077). Baris `payments` bertipe `pay` lewat model SupplierPayment.
 */
class SupplierPaymentResource extends Resource
{
    protected static ?string $model = SupplierPayment::class;

    protected static ?string $slug = 'pembayaran-supplier';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.purchasing');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.payment.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.payment.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return SupplierPaymentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SupplierPaymentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SupplierPaymentsTable::configure($table);
    }

    /**
     * @return Builder<SupplierPayment>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierPayments::route('/'),
            'create' => CreateSupplierPayment::route('/create'),
            'view' => ViewSupplierPayment::route('/{record}'),
            'edit' => EditSupplierPayment::route('/{record}/edit'),
        ];
    }
}
