<?php

declare(strict_types=1);

namespace App\Domain\Audit\Models;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Scopes\CompanyScope;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * Catatan audit log per perusahaan (PRD 13, D-091).
 *
 * - `company_id` diisi dari subjek (perusahaan itu sendiri atau `company_id` subjek), lalu dari perusahaan aktif.
 * - Dibaca lewat CompanyScope (gagal-tertutup), sehingga tenant lain tidak pernah melihat log ini.
 * - Hanya-baca: tidak ada fitur ubah/hapus log di aplikasi.
 *
 * @property int|null $company_id
 */
class Activity extends BaseActivity
{
    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Activity $activity): void {
            if ($activity->company_id !== null) {
                return;
            }

            $subject = $activity->subject;

            $activity->company_id = match (true) {
                $subject instanceof Company => $subject->id,
                $subject !== null && $subject->getAttribute('company_id') !== null => (int) $subject->getAttribute('company_id'),
                default => app(CurrentCompany::class)->id(),
            };
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    public function eventLabel(): string
    {
        $key = 'audit.events.'.($this->event ?? 'note');

        return __($key) === $key ? (string) $this->event : __($key);
    }

    public function moduleLabel(): string
    {
        $key = 'audit.modules.'.($this->log_name ?? 'default');

        return __($key) === $key ? (string) $this->log_name : __($key);
    }

    public function subjectLabel(): string
    {
        if ($this->subject_type === null) {
            return '–';
        }

        $type = class_basename($this->subject_type);
        $key = 'audit.subjects.'.$type;
        $label = __($key) === $key ? $type : __($key);
        $subject = $this->subject;
        $identifier = match (true) {
            $subject === null => '#'.$this->subject_id,
            filled($subject->getAttribute('number')) => (string) $subject->getAttribute('number'),
            default => collect([$subject->getAttribute('code'), $subject->getAttribute('name')])->filter(fn (mixed $value): bool => is_string($value) && $value !== '')->implode(' · ') ?: '#'.$this->subject_id,
        };

        return $label.' · '.$identifier;
    }

    /**
     * Perubahan per atribut: [atribut => [sebelum, sesudah]].
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function changeRows(): array
    {
        $new = (array) ($this->attribute_changes?->get('attributes') ?? []);
        $old = (array) ($this->attribute_changes?->get('old') ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $rows[$key] = [$old[$key] ?? null, $new[$key] ?? null];
        }

        return $rows;
    }
}
