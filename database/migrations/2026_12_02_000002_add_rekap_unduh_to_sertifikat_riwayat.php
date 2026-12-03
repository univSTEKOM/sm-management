<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision 2 Dec 2026: every recap download is recorded in the certificate history; the first
 * download by Admin Sertifikat starts the processing. Only the allowed `aksi` values change;
 * existing rows (including former manual `status` entries) stay valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE sertifikat_riwayat DROP CONSTRAINT IF EXISTS sertifikat_riwayat_aksi_check');
        DB::statement("ALTER TABLE sertifikat_riwayat ADD CONSTRAINT sertifikat_riwayat_aksi_check CHECK (aksi IN ('rekap_unggah','rekap_ganti','rekap_unduh','status','link_input','link_ganti'))");
    }

    /** Fails on purpose while download entries exist (the history is append-only). */
    public function down(): void
    {
        DB::statement('ALTER TABLE sertifikat_riwayat DROP CONSTRAINT IF EXISTS sertifikat_riwayat_aksi_check');
        DB::statement("ALTER TABLE sertifikat_riwayat ADD CONSTRAINT sertifikat_riwayat_aksi_check CHECK (aksi IN ('rekap_unggah','rekap_ganti','status','link_input','link_ganti'))");
    }
};
