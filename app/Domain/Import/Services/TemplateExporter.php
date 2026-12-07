<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\Enums\ImportType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Template `.xlsx` per jenis impor: sheet "Data" (header + satu baris contoh) dan sheet "Petunjuk".
 * Semua kolom data berformat teks agar kode berawalan nol dan tanggal tidak diubah Excel.
 */
final class TemplateExporter
{
    /**
     * @return string path file sementara
     */
    public function export(ImportType $type): string
    {
        $columns = $type->importer()->columns();
        $spreadsheet = new Spreadsheet;

        $data = $spreadsheet->getActiveSheet()->setTitle(__('import.template.data_sheet'));
        $this->writeData($data, $columns);

        $guide = $spreadsheet->createSheet()->setTitle(__('import.template.guide_sheet'));
        $this->writeGuide($guide, $type, $columns);

        $spreadsheet->setActiveSheetIndex(0);

        return self::save($spreadsheet, 'template');
    }

    public static function fileName(ImportType $type): string
    {
        return 'template-impor-'.str_replace('_', '-', $type->value).'.xlsx';
    }

    public static function save(Spreadsheet $spreadsheet, string $prefix): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), $prefix.'-');
        @unlink($base);
        $path = $base.'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    /**
     * Header: kunci kolom, ditandai `*` bila wajib.
     *
     * @param  list<ImportColumn>  $columns
     */
    public static function header(Worksheet $sheet, array $columns, int $extra = 0): void
    {
        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($letter.'1', $column->key.($column->required ? '*' : ''));
            $sheet->getStyle($letter.':'.$letter)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }

        $last = Coordinate::stringFromColumnIndex(count($columns) + $extra);
        $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
    }

    /**
     * @param  list<ImportColumn>  $columns
     */
    private function writeData(Worksheet $sheet, array $columns): void
    {
        self::header($sheet, $columns);

        foreach ($columns as $index => $column) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($index + 1).'2', $column->example, 'str');
        }

        $sheet->getStyle('A2:'.Coordinate::stringFromColumnIndex(count($columns)).'2')->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
    }

    /**
     * @param  list<ImportColumn>  $columns
     */
    private function writeGuide(Worksheet $sheet, ImportType $type, array $columns): void
    {
        $sheet->setCellValue('A1', __('import.template.title', ['type' => $type->label()]));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $row = 2;

        foreach ((array) __('import.template.notes') as $note) {
            $sheet->setCellValue('A'.$row++, '• '.$note);
        }

        foreach ((array) __('import.template.type_notes.'.$type->value) as $note) {
            $sheet->setCellValue('A'.$row++, '• '.$note);
        }

        $row++;
        $sheet->fromArray([__('import.template.column'), __('import.template.required'), __('import.template.example'), __('import.template.hint')], null, 'A'.$row);
        $sheet->getStyle('A'.$row.':D'.$row)->getFont()->setBold(true);

        foreach ($columns as $column) {
            $row++;
            $sheet->setCellValueExplicit('A'.$row, $column->key, 'str');
            $sheet->setCellValue('B'.$row, $column->required ? __('import.bool.yes') : __('import.bool.no'));
            $sheet->setCellValueExplicit('C'.$row, $column->example, 'str');
            $sheet->setCellValue('D'.$row, $column->hint);
        }

        foreach (['A' => 22, 'B' => 8, 'C' => 22, 'D' => 90] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
    }
}
