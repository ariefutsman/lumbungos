<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\Models\Company;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perusahaan yang ditangguhkan Super Admin tidak bisa diakses (403).
 */
class EnsureCompanyIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Company && ! $tenant->is_active) {
            abort(403, __('app.company.suspended_message'));
        }

        return $next($request);
    }
}
