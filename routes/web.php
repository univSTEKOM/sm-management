<?php

use App\Http\Controllers\MouDownloadController;
use App\Http\Controllers\PanelRedirectController;
use App\Http\Controllers\RekapPresensiDownloadController;
use Illuminate\Support\Facades\Route;

// TD-12 (revisi): one panel per role (/superadmin, /pusat, /cabang, /mentor).
Route::get('/', [PanelRedirectController::class, 'home'])->name('home');
Route::get('/login', [PanelRedirectController::class, 'home'])->name('login');
// Former shared admin panel: old bookmarks move to the same path in the user's own panel.
Route::get('/admin/{path?}', [PanelRedirectController::class, 'legacyAdmin'])->where('path', '.*')->name('legacy.admin');

Route::get('/mou/{sekolah}/download', [MouDownloadController::class, 'download'])
    ->middleware(['auth', 'web'])
    ->name('mou.download');

// Pengelolaan Sertifikat: attendance recap files are private and authorized per request.
Route::get('/rekap-presensi/{rekap}/download', [RekapPresensiDownloadController::class, 'download'])
    ->middleware(['auth', 'web'])
    ->name('rekap-presensi.download');
