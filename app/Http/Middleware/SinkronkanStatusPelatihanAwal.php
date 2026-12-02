<?php

namespace App\Http\Middleware;

use App\Domain\Laporan\Actions\PerbaruiStatusAwalOtomatis;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Initial training status follows its schedule (owner decision 30 Nov 2026). The scheduler
 * (`kegiatan:status-awal`, every minute) is the main trigger; this middleware is the fallback for
 * environments where it does not run: at most once a minute, a panel request brings every
 * initial training up to date before the page is rendered, so users never see a stale status.
 *
 * It never breaks the page: a failure is reported and the request continues.
 */
class SinkronkanStatusPelatihanAwal
{
    public const CACHE_KEY = 'kegiatan:status-awal:sinkron';

    public function __construct(private readonly PerbaruiStatusAwalOtomatis $perbarui) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Cache::add(self::CACHE_KEY, now()->getTimestamp(), 60)) {
            try {
                $this->perbarui->handle();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $next($request);
    }
}
