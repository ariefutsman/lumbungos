<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Shared\Support\MasterCode;
use App\Domain\Shared\Support\NumberInput;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/mengubah supplier (PRD 7.1).
 */
final class SaveSupplierAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Supplier $supplier = null): Supplier
    {
        return DB::transaction(function () use ($data, $supplier): Supplier {
            $supplier ??= new Supplier;

            $supplier->fill([
                'code' => MasterCode::unique(Supplier::class, $data['code'] ?? null, $supplier),
                'name' => MasterCode::required($data['name'] ?? null),
                'npwp' => MasterCode::text($data['npwp'] ?? null),
                'address' => MasterCode::text($data['address'] ?? null),
                'contact_person' => MasterCode::text($data['contact_person'] ?? null),
                'phone' => MasterCode::text($data['phone'] ?? null),
                'email' => MasterCode::text($data['email'] ?? null),
                'payment_term_days' => NumberInput::days($data['payment_term_days'] ?? null),
                'is_pkp' => (bool) ($data['is_pkp'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => MasterCode::text($data['notes'] ?? null),
            ])->save();

            return $supplier;
        });
    }
}
