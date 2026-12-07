<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exports;

use App\Domain\Reporting\DTOs\ReportDocument;
use App\Domain\Reporting\Enums\ColumnFormat;
use App\Domain\Reporting\Enums\RowStyle;
use App\Domain\Reporting\Services\ReportFormatter;
use App\Domain\Tenancy\Services\CurrentCompany;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel laporan: satu sheet, semua tabel berurutan. Angka ditulis bertipe numerik dari string desimal
 * (tanpa float) dengan format ribuan Indonesia di Excel.
 */
final class ExcelReportExporter
{
    private const MONEY_FORMAT = '#,##0.00;-#,##0.00';

    private const QUANTITY_FORMAT = '#,##0.####';

    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function write(ReportDocument $document, string $path): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $document->title) ?? 'Laporan', 0, 31));

        $row = 1;
        $sheet->setCellValue('A'.$row, $this->currentCompany->getOrFail()->name);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true);
        $row++;
        $sheet->setCellValue('A'.$row, $document->title);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(14);
        $row++;

        foreach ($document->subtitle as $line) {
            $sheet->setCellValue('A'.$row, $line);
            $row++;
        }

        $maxColumns = 1;

        foreach ($document->sections as $section) {
            $row++;
            $maxColumns = max($maxColumns, count($section->columns));

            if ($section->title !== null) {
                $sheet->setCellValue('A'.$row, $section->title);
                $sheet->getStyle('A'.$row)->getFont()->setBold(true);
                $row++;
            }

            foreach ($section->columns as $index => $column) {
                $cell = Coordinate::stringFromColumnIndex($index + 1).$row;
                $sheet->setCellValue($cell, $column->label);
                $style = $sheet->getStyle($cell);
                $style->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F3D3E');
            }

            $row++;

            foreach ($section->rows as $reportRow) {
                foreach ($section->columns as $index => $column) {
                    $cell = Coordinate::stringFromColumnIndex($index + 1).$row;
                    $raw = ReportFormatter::raw($reportRow->cells[$index] ?? null, $column->format);

                    if ($raw === null) {
                        continue;
                    }

                    if ($column->format->isNumeric()) {
                        $sheet->setCellValueExplicit($cell, $raw, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(match ($column->format) {
                            ColumnFormat::Quantity => self::QUANTITY_FORMAT,
                            ColumnFormat::Integer => '#,##0',
                            default => self::MONEY_FORMAT,
                        });
                    } else {
                        $text = $index === 0 && $reportRow->indent > 0 ? str_repeat('  ', $reportRow->indent).$raw : $raw;
                        $sheet->setCellValueExplicit($cell, $text, DataType::TYPE_STRING);
                    }
                }

                if ($reportRow->style !== RowStyle::Normal) {
                    $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex(count($section->columns)).$row)->getFont()->setBold(true);
                }

                $row++;
            }

            if ($section->note !== null) {
                $sheet->setCellValue('A'.$row, $section->note);
                $sheet->getStyle('A'.$row)->getFont()->setItalic(true);
                $row++;
            }
        }

        for ($index = 1; $index <= $maxColumns; $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
    }
}
