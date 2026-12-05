<?php

declare(strict_types=1);

namespace App\Domain\Tax\Enums;

/**
 * Jenis pajak (PRD 9.2).
 */
enum TaxType: string
{
    case Vat = 'vat';
    case Pph21 = 'pph21';
    case Pph23 = 'pph23';
    case Pph42 = 'pph4_2';
    case PphFinalUmkm = 'pph_final_umkm';

    public function label(): string
    {
        return __('tax.type.'.$this->value);
    }

    /**
     * PPh yang dipotong/dipungut per dokumen (bukan PPN, bukan PPh Final UMKM yang dihitung bulanan).
     */
    public function isWithholding(): bool
    {
        return in_array($this, [self::Pph21, self::Pph23, self::Pph42], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
