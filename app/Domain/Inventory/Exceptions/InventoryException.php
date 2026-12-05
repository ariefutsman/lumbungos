<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Exceptions;

use DomainException;

/**
 * Pelanggaran aturan persediaan. Pesan dari `lang/id/inventory.php` bagian `errors`.
 */
final class InventoryException extends DomainException
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $key, array $replace = []): self
    {
        return new self(__('inventory.errors.'.$key, $replace));
    }
}
