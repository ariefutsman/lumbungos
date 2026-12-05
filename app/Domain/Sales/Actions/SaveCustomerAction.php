<?php

declare(strict_types=1);

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Customer;
use App\Domain\Shared\Support\AccountChoice;
use App\Domain\Shared\Support\MasterCode;
use App\Domain\Shared\Support\NumberInput;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/mengubah pelanggan (PRD 7.1). Batas kredit kosong = tanpa batas.
 */
final class SaveCustomerAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Customer $customer = null): Customer
    {
        return DB::transaction(function () use ($data, $customer): Customer {
            $customer ??= new Customer;

            $customer->fill([
                'code' => MasterCode::unique(Customer::class, $data['code'] ?? null, $customer),
                'name' => MasterCode::required($data['name'] ?? null),
                'npwp' => MasterCode::text($data['npwp'] ?? null),
                'nik' => MasterCode::text($data['nik'] ?? null),
                'address' => MasterCode::text($data['address'] ?? null),
                'phone' => MasterCode::text($data['phone'] ?? null),
                'email' => MasterCode::text($data['email'] ?? null),
                'credit_limit' => NumberInput::money($data['credit_limit'] ?? null),
                'payment_term_days' => NumberInput::days($data['payment_term_days'] ?? null),
                'is_pkp' => (bool) ($data['is_pkp'] ?? false),
                'receivable_account_id' => AccountChoice::validated('receivable_account_id', $data['receivable_account_id'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => MasterCode::text($data['notes'] ?? null),
            ])->save();

            return $customer;
        });
    }
}
