<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\DTOs\ImportColumn;
use App\Domain\Import\DTOs\ImportError;
use App\Domain\Import\DTOs\ImportRow;
use App\Domain\Import\Models\ImportBatch;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * File error (PRD 10.1): baris yang gagal dengan kolom template yang sama ditambah kolom "Kesalahan",
 * sehingga bisa diperbaiki lalu diunggah ulang (kolom "Kesalahan" diabaikan saat impor).
 */
final class ErrorFileExporter
{
    /**
     * @param  list<ImportRow>  $rows
     * @param  list<ImportError>  $errors
     * @return string|null path relatif di disk impor (null bila tidak ada error per baris)
     */
    public function export(ImportBatch $batch, array $rows, array $errors): ?string
    {
        /** @var list<ImportColumn> $columns */
        $columns = $batch->type->importer()->columns();
        $messages = [];

        foreach ($errors as $error) {
            $messages[$error->row][] = ($error->column !== null ? $error->column.': ' : '').$error->message;
        }

        if ($messages === []) {
            return null;
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle(__('import.template.data_sheet'));
        TemplateExporter::header($sheet, $columns, extra: 1);

        $errorColumn = Coordinate::stringFromColumnIndex(count($columns) + 1);
        $sheet->setCellValue($errorColumn.'1', __('import.error_file.column'));
        $sheet->getColumnDimension($errorColumn)->setWidth(80);
        $sheet->getStyle($errorColumn.'1')->getFont()->getColor()->setRGB('B91C1C');

        $line = 2;

        foreach ($rows as $row) {
            if (! isset($messages[$row->number])) {
                continue;
            }

            foreach ($columns as $index => $column) {
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($index + 1).$line, $row->get($column->key), 'str');
            }

            $sheet->setCellValue($errorColumn.$line, __('import.error_file.row', ['row' => $row->number]).' '.implode('; ', array_unique($messages[$row->number])));
            $line++;
        }

        $temporary = TemplateExporter::save($spreadsheet, 'import-error');
        $path = 'imports/'.$batch->company_id.'/errors/batch-'.$batch->id.'.xlsx';
        Storage::disk(config('import.disk'))->put($path, (string) file_get_contents($temporary));
        @unlink($temporary);

        return $path;
    }
}
