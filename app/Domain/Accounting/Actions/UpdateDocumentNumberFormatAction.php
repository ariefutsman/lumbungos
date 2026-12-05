<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Accounting\Services\DocumentNumberFormatter;

final class UpdateDocumentNumberFormatAction
{
    public function __construct(private readonly DocumentNumberFormatter $formatter) {}

    public function execute(DocumentNumberFormat $format, string $value): DocumentNumberFormat
    {
        $value = trim($value);

        if ($error = $this->formatter->validate($value)) {
            throw AccountingException::make('number_format.'.$error);
        }

        $format->update(['format' => $value]);

        return $format;
    }
}
