<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah kolom tautan pendaftaran, tautan presensi, dan tautan zoom ke tabel kegiatan.
 * Ketiga kolom bersifat opsional (nullable) agar tidak mempengaruhi data yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->text('tautan_pendaftaran')->nullable()->after('tautan_pertemuan');
            $table->text('tautan_presensi')->nullable()->after('tautan_pendaftaran');
            $table->text('tautan_zoom')->nullable()->after('tautan_presensi');
        });
    }

    public function down(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->dropColumn(['tautan_pendaftaran', 'tautan_presensi', 'tautan_zoom']);
        });
    }
};
