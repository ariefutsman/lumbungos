<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\CashBank\Enums\BankAmountMode;
use App\Domain\CashBank\Exceptions\BankException;

/**
 * Pengaturan profil impor mutasi (D-094). Kolom memakai huruf kolom spreadsheet (A, B, …).
 *
 * - `start_row`: nomor baris data pertama (baris di atasnya = judul/header).
 * - `date_column`, `date_format` (format PHP, mis. d/m/Y), `description_columns` (digabung dengan spasi).
 * - `amount_mode`: split (`in_column` + `out_column`), signed (`amount_column`), atau flag (`amount_column` + `flag_column` + `out_flags`).
 * - `balance_column` (opsional), `decimal_separator` (`,` atau `.`), `delimiter` CSV (opsional; kosong = ditebak).
 */
final class BankProfileSettings
{
    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function normalize(array $settings): array
    {
        $column = fn (mixed $value): ?string => blank($value) ? null : mb_strtoupper(trim((string) $value));
        $list = fn (mixed $value): array => array_values(array_filter(array_map(
            fn (mixed $item): string => mb_strtoupper(trim((string) $item)),
            is_array($value) ? $value : explode(',', (string) $value),
        ), fn (string $item): bool => $item !== ''));

        $normalized = [
            'start_row' => max(1, (int) ($settings['start_row'] ?? 2)),
            'date_column' => $column($settings['date_column'] ?? null),
            'date_format' => trim((string) ($settings['date_format'] ?? 'd/m/Y')) ?: 'd/m/Y',
            'description_columns' => $list($settings['description_columns'] ?? []),
            'amount_mode' => BankAmountMode::tryFrom((string) ($settings['amount_mode'] ?? ''))?->value,
            'in_column' => $column($settings['in_column'] ?? null),
            'out_column' => $column($settings['out_column'] ?? null),
            'amount_column' => $column($settings['amount_column'] ?? null),
            'flag_column' => $column($settings['flag_column'] ?? null),
            'out_flags' => $list($settings['out_flags'] ?? ['DB', 'D', 'DEBIT']),
            'balance_column' => $column($settings['balance_column'] ?? null),
            'decimal_separator' => ($settings['decimal_separator'] ?? '.') === ',' ? ',' : '.',
            'delimiter' => in_array($settings['delimiter'] ?? null, [',', ';', 'tab', '|'], true) ? $settings['delimiter'] : null,
        ];

        self::validate($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function validate(array $settings): void
    {
        $columns = array_filter([
            $settings['date_column'],
            $settings['in_column'],
            $settings['out_column'],
            $settings['amount_column'],
            $settings['flag_column'],
            $settings['balance_column'],
            ...$settings['description_columns'],
        ]);

        foreach ($columns as $letter) {
            if (preg_match('/^[A-Z]{1,2}$/', $letter) !== 1) {
                throw BankException::make('profile_column_invalid', ['column' => $letter]);
            }
        }

        $required = match (BankAmountMode::tryFrom((string) $settings['amount_mode'])) {
            BankAmountMode::Split => ['in_column', 'out_column'],
            BankAmountMode::Signed => ['amount_column'],
            BankAmountMode::Flag => ['amount_column', 'flag_column'],
            null => throw BankException::make('profile_amount_mode'),
        };

        if ($settings['date_column'] === null || $settings['description_columns'] === []) {
            throw BankException::make('profile_incomplete');
        }

        foreach ($required as $key) {
            if ($settings[$key] === null) {
                throw BankException::make('profile_incomplete');
            }
        }
    }
}
