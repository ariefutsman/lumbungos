<?php

declare(strict_types=1);

namespace App\Domain\CashBank\Services;

use App\Domain\CashBank\DTOs\ParsedStatement;
use App\Domain\CashBank\DTOs\ParsedStatementLine;
use App\Domain\CashBank\Enums\BankAmountMode;
use App\Domain\CashBank\Exceptions\BankException;
use App\Domain\Import\Services\SpreadsheetReader;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Throwable;

/**
 * Mengurai file mutasi bank (.csv/.xlsx) dengan profil impor (PRD 10.2, D-094).
 *
 * - Baris tanpa tanggal valid atau bernominal nol dilewati (judul, saldo awal/akhir, total) dan dilaporkan nomornya.
 * - Baris bertanggal valid tetapi nominalnya tidak terbaca menggagalkan seluruh file: lebih aman daripada diam-diam hilang.
 */
final class StatementParser
{
    public function __construct(private readonly SpreadsheetReader $reader) {}

    /**
     * @param  array<string, mixed>  $settings  pengaturan profil (dinormalkan di sini)
     */
    public function parse(string $absolutePath, string $extension, array $settings): ParsedStatement
    {
        $settings = BankProfileSettings::normalize($settings);
        $delimiter = $settings['delimiter'] === 'tab' ? "\t" : $settings['delimiter'];
        $lines = [];
        $skipped = [];
        $invalid = [];

        foreach ($this->reader->read($absolutePath, $extension, $delimiter) as $row) {
            if ($row['number'] < $settings['start_row']) {
                continue;
            }

            $cell = fn (?string $letter): string => $letter === null ? '' : trim($row['cells'][Coordinate::columnIndexFromString($letter) - 1] ?? '');
            $date = $this->date($cell($settings['date_column']), $settings['date_format']);

            if ($date === null) {
                $skipped[] = $row['number'];

                continue;
            }

            try {
                [$in, $out] = $this->amounts($cell, $settings);
                $balance = $settings['balance_column'] === null || $cell($settings['balance_column']) === ''
                    ? null
                    : Money::of($this->number($cell($settings['balance_column']), $settings['decimal_separator']));
            } catch (MathException|BankException) {
                $invalid[] = $row['number'];

                continue;
            }

            if ($in->isZero() && $out->isZero()) {
                $skipped[] = $row['number'];

                continue;
            }

            $description = trim((string) preg_replace('/\s+/', ' ', implode(' ', array_map($cell, $settings['description_columns']))));

            $lines[] = new ParsedStatementLine(
                row: $row['number'],
                date: $date,
                description: mb_substr($description === '' ? '-' : $description, 0, 500),
                in: $in,
                out: $out,
                balance: $balance,
            );
        }

        if ($invalid !== []) {
            throw BankException::make('amount_unreadable', ['rows' => implode(', ', array_slice($invalid, 0, 20))]);
        }

        return new ParsedStatement($lines, $skipped);
    }

    /**
     * @param  callable(?string): string  $cell
     * @param  array<string, mixed>  $settings
     * @return array{0: Money, 1: Money}
     */
    private function amounts(callable $cell, array $settings): array
    {
        $separator = $settings['decimal_separator'];

        switch (BankAmountMode::from($settings['amount_mode'])) {
            case BankAmountMode::Split:
                $in = $this->number($cell($settings['in_column']), $separator, allowEmpty: true)->abs();
                $out = $this->number($cell($settings['out_column']), $separator, allowEmpty: true)->abs();

                if ($in->isPositive() && $out->isPositive()) {
                    throw BankException::make('amount_both');
                }

                return [Money::of($in), Money::of($out)];

            case BankAmountMode::Signed:
                $amount = $this->number($cell($settings['amount_column']), $separator, allowEmpty: true);

                return $amount->isNegative() ? [Money::zero(), Money::of($amount->abs())] : [Money::of($amount), Money::zero()];

            case BankAmountMode::Flag:
                $amount = $this->number($cell($settings['amount_column']), $separator, allowEmpty: true)->abs();
                $flag = mb_strtoupper($cell($settings['flag_column']));
                $isOut = collect($settings['out_flags'])->contains(fn (string $marker): bool => preg_match('/(^|[^A-Z])'.preg_quote($marker, '/').'([^A-Z]|$)/', $flag) === 1);

                return $isOut ? [Money::zero(), Money::of($amount)] : [Money::of($amount), Money::zero()];
        }
    }

    /**
     * Angka dengan pemisah desimal sesuai profil; pemisah ribuan, simbol mata uang, spasi, dan penanda DB/CR diabaikan.
     * Tanda kurung atau minus di belakang (1.000-) = negatif.
     */
    private function number(string $value, string $decimalSeparator, bool $allowEmpty = false): BigDecimal
    {
        $value = (string) preg_replace('/\b(RP|IDR|CR|DB|DR|D|K|C)\b|\s|\x{00A0}/u', '', mb_strtoupper(trim($value)));
        $negative = str_starts_with($value, '-') || str_ends_with($value, '-') || (str_starts_with($value, '(') && str_ends_with($value, ')'));
        $thousands = $decimalSeparator === ',' ? '.' : ',';

        if (preg_match('/[^0-9.,()\-]/', $value) === 1) {
            throw BankException::make('amount_invalid');
        }

        $value = str_replace(['-', '(', ')', $thousands], '', $value);

        if ($value === '') {
            if ($allowEmpty) {
                return BigDecimal::zero();
            }

            throw BankException::make('amount_invalid');
        }

        $number = BigDecimal::of(str_replace($decimalSeparator, '.', $value));

        if ($number->stripTrailingZeros()->getScale() > 2) {
            throw BankException::make('amount_invalid');
        }

        return $negative ? $number->negated() : $number;
    }

    private function date(string $value, string $format): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        $candidates = array_unique([$value, strtok($value, ' ') ?: $value]);

        foreach ($candidates as $candidate) {
            foreach (array_unique([$format, 'Y-m-d']) as $pattern) {
                try {
                    $date = CarbonImmutable::createFromFormat('!'.$pattern, $candidate);
                } catch (Throwable) {
                    continue;
                }

                $errors = CarbonImmutable::getLastErrors();

                if ($date !== null && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $date->year >= 1990 && $date->year <= 2100) {
                    return $date;
                }
            }
        }

        return null;
    }
}
