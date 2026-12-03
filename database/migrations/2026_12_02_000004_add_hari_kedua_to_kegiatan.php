<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2 Dec 2026: Pelatihan Awal lasts 2 days (may become 1 day again), chosen per
 * schedule; day 2 may have other hours. It stays ONE activity (one per school, one certificate),
 * with an optional second day. Existing rows stay 1-day (all columns null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->date('tanggal_hari2')->nullable()->after('waktu_selesai');
            $table->time('waktu_mulai_hari2')->nullable()->after('tanggal_hari2');
            $table->time('waktu_selesai_hari2')->nullable()->after('waktu_mulai_hari2');
        });

        DB::statement("ALTER TABLE kegiatan ADD CONSTRAINT kegiatan_hari2_check CHECK (
            (tanggal_hari2 IS NULL AND waktu_mulai_hari2 IS NULL AND waktu_selesai_hari2 IS NULL)
            OR (tahap = 'awal' AND tanggal_hari2 > tanggal AND waktu_mulai_hari2 IS NOT NULL
                AND waktu_selesai_hari2 IS NOT NULL AND waktu_selesai_hari2 > waktu_mulai_hari2)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kegiatan DROP CONSTRAINT IF EXISTS kegiatan_hari2_check');

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->dropColumn(['tanggal_hari2', 'waktu_mulai_hari2', 'waktu_selesai_hari2']);
        });
    }
};
