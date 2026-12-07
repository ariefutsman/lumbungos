<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Exceptions\ImportException;
use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;

/**
 * Hak impor (D-093): `import.run` ditambah hak atas data tujuan (mis. Admin hanya master pelanggan/supplier/produk).
 */
final class ImportAuthorization
{
    public static function allows(User $user, ImportType $type): bool
    {
        return $user->can(Permission::ImportRun->value) && $type->importer()->authorize($user);
    }

    public static function ensure(User $user, ImportType $type): void
    {
        if (! self::allows($user, $type)) {
            throw ImportException::make('forbidden');
        }
    }

    /**
     * @return array<string, string>
     */
    public static function options(User $user): array
    {
        return collect(ImportType::cases())
            ->filter(fn (ImportType $type): bool => self::allows($user, $type))
            ->mapWithKeys(fn (ImportType $type): array => [$type->value => $type->label()])
            ->all();
    }
}
