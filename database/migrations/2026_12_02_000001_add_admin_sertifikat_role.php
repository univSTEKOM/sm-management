<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 1 Dec 2026: role Admin Sertifikat. The users role check of
 * 2026_11_22_000001_create_master_tables only allowed the first four roles.
 *
 * Owner clarification 2 Dec 2026: one SPS link per certificate record. A database that ran an early
 * draft of 2026_12_01_000001 may still hold the separate beasiswa link columns; they are removed here
 * (the draft never shipped, so no real data is lost).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('superadmin','admin_pusat','admin_cabang','mentor','admin_sertifikat'))");

        if (Schema::hasColumn('sertifikat', 'link_beasiswa')) {
            DB::statement('ALTER TABLE sertifikat DROP CONSTRAINT IF EXISTS sertifikat_beasiswa_awal_check');
            DB::statement('ALTER TABLE sertifikat DROP CONSTRAINT IF EXISTS sertifikat_link_beasiswa_check');

            Schema::table('sertifikat', function (Blueprint $table) {
                $table->dropConstrainedForeignId('link_beasiswa_diinput_oleh');
                $table->dropColumn(['link_beasiswa', 'link_beasiswa_diinput_at']);
            });
        }

        if (Schema::hasColumn('sertifikat_riwayat', 'jenis')) {
            DB::statement('ALTER TABLE sertifikat_riwayat DROP CONSTRAINT IF EXISTS sertifikat_riwayat_jenis_check');

            // The history table is append-only; its trigger fires on row changes, not on ALTER TABLE.
            Schema::table('sertifikat_riwayat', function (Blueprint $table) {
                $table->dropColumn('jenis');
            });
        }
    }

    /** Fails on purpose while Admin Sertifikat accounts exist: deactivate or change them first. */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('superadmin','admin_pusat','admin_cabang','mentor'))");
    }
};
