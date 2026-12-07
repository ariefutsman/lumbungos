<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Exceptions\ImportException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Membaca `.xlsx` / `.csv` menjadi baris teks (D-092).
 *
 * - Sel tanggal Excel → `Y-m-d`; sel angka → teks desimal (presisi 6 angka di belakang koma, tanpa notasi ilmiah).
 * - Hanya sheet pertama yang dibaca. Baris yang semua selnya kosong dilewati.
 */
final class SpreadsheetReader
{
    /**
     * @return list<array{number: int, cells: list<string>}>
     */
    public function read(string $absolutePath, string $extension, ?string $delimiter = null): array
    {
        try {
            $spreadsheet = $this->load($absolutePath, mb_strtolower($extension), $delimiter);
        } catch (ImportException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ImportException::make('file_unreadable');
        }

        $sheet = $spreadsheet->getSheet(0);
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            $iterator = $row->getCellIterator('A', $sheet->getHighestDataColumn());
            $iterator->setIterateOnlyExistingCells(false);

            foreach ($iterator as $cell) {
                $cells[] = $this->text($cell);
            }

            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }

            if ($cells !== []) {
                $rows[] = ['number' => $row->getRowIndex(), 'cells' => $cells];
            }
        }

        $spreadsheet->disconnectWorksheets();

        return $rows;
    }

    private function load(string $path, string $extension, ?string $delimiter): Spreadsheet
    {
        if ($extension === 'csv' || $extension === 'txt') {
            $reader = new Csv;
            $reader->setInputEncoding(Csv::GUESS_ENCODING);
            $reader->setDelimiter($delimiter ?? $this->guessDelimiter($path));

            return $reader->load($path);
        }

        if ($extension !== 'xlsx' && $extension !== 'xls') {
            throw ImportException::make('file_type');
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);

        return $reader->load($path);
    }

    private function guessDelimiter(string $path): string
    {
        $handle = fopen($path, 'r') ?: throw ImportException::make('file_unreadable');
        $sample = '';

        for ($i = 0; $i < 20 && ($line = fgets($handle)) !== false; $i++) {
            $sample .= $line;
        }

        fclose($handle);
        $counts = [';' => substr_count($sample, ';'), "\t" => substr_count($sample, "\t"), ',' => substr_count($sample, ',')];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function text(Cell $cell): string
    {
        $value = $cell->getValue();

        if ($value === null) {
            return '';
        }

        if ((is_int($value) || is_float($value)) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject($value)->format('Y-m-d');
        }

        if (is_float($value)) {
            $text = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

            return $text === '-0' ? '0' : $text;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return trim((string) ($cell->getWorksheet() instanceof Worksheet && str_starts_with((string) $value, '=') ? $cell->getCalculatedValue() : $value));
    }
}
