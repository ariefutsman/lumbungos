<?php

declare(strict_types=1);

namespace App\Filament\Resources\Receipts;

use App\Domain\Sales\Enums\PaymentType;
use App\Domain\Sales\Models\Payment;
use App\Filament\Resources\Receipts\Pages\CreateReceipt;
use App\Filament\Resources\Receipts\Pages\EditReceipt;
use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\Receipts\Schemas\ReceiptForm;
use App\Filament\Resources\Receipts\Schemas\ReceiptInfolist;
use App\Filament\Resources\Receipts\Tables\ReceiptsTable;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Penerimaan pembayaran pelanggan (RCV, PRD 7.2, D-059).
 */
class ReceiptResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $slug = 'penerimaan-pembayaran';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.receipt.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.receipt.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return ReceiptForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ReceiptInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReceiptsTable::configure($table);
    }

    /**
     * @return Builder<Payment>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return parent::getEloquentQuery()->where('type', PaymentType::Receive->value)->accessibleBy($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReceipts::route('/'),
            'create' => CreateReceipt::route('/create'),
            'view' => ViewReceipt::route('/{record}'),
            'edit' => EditReceipt::route('/{record}/edit'),
        ];
    }
}
