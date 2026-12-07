<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Enums;

/**
 * Asal jurnal: jurnal umum manual, saldo awal, pembalik, dokumen sumber (faktur, pembayaran, dst.),
 * jurnal penutup tahunan (PRD 11.3), atau jurnal PPh Final UMKM bulanan (PRD 9.3).
 */
enum JournalOrigin: string
{
    case Manual = 'manual';
    case OpeningBalance = 'opening_balance';
    case Reversal = 'reversal';
    case Document = 'document';
    case Closing = 'closing';
    case PphFinalUmkm = 'pph_final_umkm';

    public function label(): string
    {
        return __('accounting.journal_origin.'.$this->value);
    }

    /**
     * Draft jurnal yang boleh dihapus dari menu Jurnal Umum. Draft PPh Final UMKM (baris per cabang) tidak diubah
     * lewat form jurnal umum; isinya diperbarui dengan menghitung ulang dari halaman Tutup Buku.
     */
    public function isDeletableDraft(): bool
    {
        return in_array($this, [self::Manual, self::PphFinalUmkm], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
