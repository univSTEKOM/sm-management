<?php

use App\Domain\Laporan\Actions\PerbaruiStatusAwalOtomatis;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('kegiatan:status-awal', function (PerbaruiStatusAwalOtomatis $action) {
    $this->info($action->handle().' status pelatihan awal diperbarui.');
})->purpose('Perbarui status pelatihan awal sesuai tanggal dan jam jadwal');

Schedule::command('kegiatan:status-awal')->everyMinute();

// Database queue (TD-01): Filament database notifications are queued (ShouldQueue). Running the
// worker from the scheduler delivers them within a minute wherever `schedule:run` already runs
// (Dokploy schedule, the `scheduler` service), without a separate long-lived worker process.
// It stops when the queue is empty or after 50 seconds; no two workers overlap.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);
