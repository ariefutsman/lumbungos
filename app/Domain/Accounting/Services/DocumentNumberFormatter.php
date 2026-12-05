<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Services;

use DateTimeInterface;

/**
 * Format nomor dokumen (PRD 6.4), mis. `INV/{BRANCH}/{YYYY}/{MM}/{SEQ:5}` → `INV/PST/2026/12/00001`.
 *
 * Token: {BRANCH} kode cabang, {YYYY} tahun 4 digit, {YY} tahun 2 digit, {MM} bulan 2 digit, {SEQ:n} nomor urut n digit (1–10).
 * Urutan di-reset bulanan bila ada {MM}, tahunan bila ada {YYYY}/{YY}, dan per cabang bila ada {BRANCH} (D-030).
 */
final class DocumentNumberFormatter
{
    public const MAX_LENGTH = 50;

    private const BRANCH_CODE_MAX = 20;

    private const TOKEN_PATTERN = '/\{([^{}]*)\}/';

    /**
     * Kunci pesan galat (`accounting.errors.number_format.*`) atau null bila format valid.
     */
    public function validate(string $format): ?string
    {
        $format = trim($format);

        if ($format === '') {
            return 'empty';
        }

        if (preg_match('/[^A-Za-z0-9\/\-._{}:]/', $format) === 1) {
            return 'characters';
        }

        preg_match_all(self::TOKEN_PATTERN, $format, $matches);
        $sequences = 0;

        foreach ($matches[1] as $token) {
            if (preg_match('/^SEQ:(\d{1,2})$/', $token, $seq) === 1) {
                $digits = (int) $seq[1];

                if ($digits < 1 || $digits > 10) {
                    return 'sequence_digits';
                }

                $sequences++;

                continue;
            }

            if (! in_array($token, ['BRANCH', 'YYYY', 'YY', 'MM'], true)) {
                return 'unknown_token';
            }
        }

        if ($sequences !== 1) {
            return 'sequence_required';
        }

        // Sisa kurung kurawal di luar token yang dikenal.
        if (str_contains((string) preg_replace(self::TOKEN_PATTERN, '', $format), '{') || str_contains((string) preg_replace(self::TOKEN_PATTERN, '', $format), '}')) {
            return 'unknown_token';
        }

        $longest = $this->render($format, str_repeat('X', self::BRANCH_CODE_MAX), new \DateTimeImmutable('2099-12-01'), 1);

        if (mb_strlen($longest) > self::MAX_LENGTH) {
            return 'too_long';
        }

        return null;
    }

    public function usesBranch(string $format): bool
    {
        return str_contains($format, '{BRANCH}');
    }

    public function resetsMonthly(string $format): bool
    {
        return str_contains($format, '{MM}');
    }

    public function resetsYearly(string $format): bool
    {
        return str_contains($format, '{YYYY}') || str_contains($format, '{YY}');
    }

    public function render(string $format, string $branchCode, DateTimeInterface $date, int $sequence): string
    {
        return (string) preg_replace_callback(self::TOKEN_PATTERN, function (array $match) use ($branchCode, $date, $sequence): string {
            return match (true) {
                $match[1] === 'BRANCH' => $branchCode,
                $match[1] === 'YYYY' => $date->format('Y'),
                $match[1] === 'YY' => $date->format('y'),
                $match[1] === 'MM' => $date->format('m'),
                str_starts_with($match[1], 'SEQ:') => str_pad((string) $sequence, (int) substr($match[1], 4), '0', STR_PAD_LEFT),
                default => $match[0],
            };
        }, trim($format));
    }
}
