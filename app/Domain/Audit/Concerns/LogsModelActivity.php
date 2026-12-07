<?php

declare(strict_types=1);

namespace App\Domain\Audit\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Audit otomatis model header master & dokumen (PRD 13, NFR audit, D-091).
 *
 * - Dibuat/diubah/dihapus: hanya atribut yang berubah, nilai sebelum & sesudah dalam bentuk mentah database
 *   (uang tetap desimal string, tidak pernah float).
 * - Perubahan status draft → posted dicatat sebagai event `posted`; ke void (atau `voided_at` terisi) sebagai `voided`;
 *   periode/tahun buku open → closed sebagai `closed`, closed → open sebagai `reopened` (alasannya ikut tercatat).
 * - Baris dokumen tidak dicatat per baris; jumlah barisnya disimpan di properti `lines_count`.
 *
 * @mixin Model
 */
trait LogsModelActivity
{
    use LogsActivity;

    /** Atribut yang tidak pernah dicatat. */
    private const AUDIT_EXCEPT = ['created_at', 'updated_at', 'company_id', 'password', 'remember_token'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(self::AUDIT_EXCEPT)
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName(static::auditLogName());
    }

    /**
     * Nilai mentah database apa adanya (enum = string, uang = desimal string, tanggal = string), tanpa cast.
     *
     * @return array<string, mixed>
     */
    protected static function resolveAttributeValue(Model $model, string $attribute, LogOptions $options): array
    {
        $value = $model->getAttributeFromArray($attribute);

        return [$attribute => $value instanceof \BackedEnum ? $value->value : $value];
    }

    /**
     * Nama log = modul domain, mis. `sales`, `inventory`.
     */
    public static function auditLogName(): string
    {
        return Str::lower((string) Str::of(static::class)->after('App\\Domain\\')->before('\\'));
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        $new = (array) ($activity->attribute_changes?->get('attributes') ?? []);
        $old = (array) ($activity->attribute_changes?->get('old') ?? []);

        if ($eventName === 'updated') {
            $event = match (true) {
                ($new['status'] ?? null) === 'void', ($new['voided_at'] ?? null) !== null && ($old['voided_at'] ?? null) === null => 'voided',
                ($new['status'] ?? null) === 'posted' && ($old['status'] ?? null) === 'draft' => 'posted',
                ($new['status'] ?? null) === 'closed' && ($old['status'] ?? null) === 'open' => 'closed',
                ($new['status'] ?? null) === 'open' && ($old['status'] ?? null) === 'closed' => 'reopened',
                default => null,
            };

            if ($event !== null) {
                $activity->event = $event;
                $activity->description = $event;
            }
        }

        if (method_exists($this, 'lines') && $this->exists) {
            $activity->properties = ($activity->properties ?? collect())->put('lines_count', $this->lines()->count());
        }
    }
}
