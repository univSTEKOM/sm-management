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
