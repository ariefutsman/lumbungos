<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Inventory\Models\Product;
use App\Domain\Shared\Support\AccountChoice;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;

/**
 * Bagian form "Akun override" untuk kategori dan produk (D-035).
 */
final class AccountOverrideFields
{
    public static function section(): Section
    {
        return Section::make(__('master.accounts.section'))
            ->description(__('master.accounts.help'))
            ->columns(2)
            ->columnSpanFull()
            ->collapsible()
            ->schema(array_map(
                fn (string $column): Select => self::select($column, $column),
                Product::ACCOUNT_OVERRIDES,
            ));
    }

    public static function select(string $name, string $purpose, ?string $label = null): Select
    {
        return Select::make($name)
            ->label($label ?? __('master.accounts.'.$name))
            ->options(fn (): array => AccountChoice::options($purpose))
            ->placeholder(__('master.default_account'))
            ->searchable();
    }
}
