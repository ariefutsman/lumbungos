<?php

declare(strict_types=1);

namespace App\Domain\Accounting\Setup;

use App\Domain\Accounting\Enums\DocumentType;
use App\Domain\Accounting\Models\DocumentNumberFormat;
use App\Domain\Tenancy\Contracts\CompanySetupStep;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;

/**
 * PRD 4 langkah 6: format penomoran default untuk semua jenis dokumen (PRD 6.4).
 */
final class CreateDefaultDocumentNumberFormats implements CompanySetupStep
{
    public function run(Company $company, User $owner): void
    {
        foreach (DocumentType::cases() as $type) {
            DocumentNumberFormat::query()->create([
                'doc_type' => $type->value,
                'format' => $type->defaultFormat(),
            ]);
        }
    }
}
