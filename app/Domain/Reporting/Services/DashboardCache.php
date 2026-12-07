<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache widget dasbor per perusahaan (DESIGN 6.5). Kunci memuat versi perusahaan; versi dinaikkan setiap jurnal
 * diposting atau di-void sehingga semua cache dasbor perusahaan itu langsung usang.
 */
final class DashboardCache
{
    /**
     * @template T
     *
     * @param  list<mixed>  $parts
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(int $companyId, string $name, array $parts, Closure $callback): mixed
    {
        $key = sprintf('dashboard:%d:v%d:%s:%s', $companyId, $this->version($companyId), $name, md5(serialize($parts)));

        return Cache::remember($key, (int) config('reports.dashboard_cache_seconds'), $callback);
    }

    public function flush(int $companyId): void
    {
        Cache::forever($this->versionKey($companyId), $this->version($companyId) + 1);
    }

    private function version(int $companyId): int
    {
        return (int) Cache::get($this->versionKey($companyId), 1);
    }

    private function versionKey(int $companyId): string
    {
        return "dashboard:{$companyId}:version";
    }
}
