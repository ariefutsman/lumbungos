<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\Permission;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Satu-satunya pintu pemeriksaan hak akses (Gate::before).
 *
 * 1. Mode baca-saja (langganan habis, PRD 4.1): semua aksi tulis ditolak.
 * 2. Permission `modul.aksi` diperiksa lewat spatie/permission untuk perusahaan aktif (teams).
 *
 * Pemeriksaan bawaan spatie dimatikan (`register_permission_check_method = false`) agar
 * langkah 1 tidak bisa dilewati oleh Gate::before milik paket yang terdaftar lebih dulu.
 */
final class AccessGate
{
    /** Kemampuan policy Laravel/Filament yang mengubah data. */
    private const WRITE_ABILITIES = [
        'create', 'update', 'delete', 'deleteAny', 'restore', 'restoreAny',
        'forceDelete', 'forceDeleteAny', 'replicate', 'reorder',
        'attach', 'attachAny', 'detach', 'detachAny',
        'associate', 'associateAny', 'dissociate', 'dissociateAny',
        'post', 'void',
    ];

    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function before(?User $user, string $ability): ?bool
    {
        if ($user === null) {
            return null;
        }

        if ($this->currentCompany->isReadOnly() && $this->isWriteAbility($ability)) {
            return false;
        }

        $permission = Permission::tryFrom($ability);

        if ($permission === null) {
            return null;
        }

        if (! $this->currentCompany->has()) {
            return false;
        }

        try {
            return $user->hasPermissionTo($permission->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public function isWriteAbility(string $ability): bool
    {
        $permission = Permission::tryFrom($ability);

        if ($permission !== null) {
            return ! $permission->isReadOnly();
        }

        return in_array($ability, self::WRITE_ABILITIES, true);
    }
}
