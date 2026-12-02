<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengelolaan Sertifikat (owner decision 1 Dec 2026). The existing `sertifikat` table stays the
 * single certificate record; no school, schedule or programme data is copied.
 *
 *  - Unit: one Pelatihan Awal per school (tahap awal, program_id NULL) and one per finished
 *    Program Sekolah Mantap (tahap tindak_lanjut, program_id set). Rows of the former follow-up
 *    series (tahap tindak_lanjut, program_id NULL) stay valid: one per school.
 *  - One SPS link per record in the existing `link` column (author `diinput_oleh`, time
 *    `diinput_at`). For Pelatihan Awal that one SPS holds both the Beasiswa and the Pelatihan
 *    certificates (owner clarification 2 Dec 2026), so no second link column exists.
 *  - `status_proses`: menunggu_rekap → rekap_tersedia → diproses → tersedia.
 *  - `sertifikat_rekap`: every uploaded attendance file version (append-only, old files kept).
 *  - `sertifikat_riwayat`: upload, replacement, status and link history (append-only).
 *
 * Existing rows are kept: they become `menunggu_rekap`, or `tersedia` when a link was already recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sertifikat', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('tahap')->constrained('program_mantap')->restrictOnDelete();
            $table->string('status_proses')->default('menunggu_rekap')->after('kegiatan_acuan_id');
            $table->index('status_proses');
        });

        DB::statement("UPDATE sertifikat SET status_proses = 'tersedia' WHERE link IS NOT NULL");

        // One record per unit instead of one per school and stage.
        Schema::table('sertifikat', function (Blueprint $table) {
            $table->dropUnique(['sekolah_id', 'tahap']);
        });

        DB::statement("CREATE UNIQUE INDEX sertifikat_satu_awal ON sertifikat (sekolah_id) WHERE tahap = 'awal'");
        DB::statement("CREATE UNIQUE INDEX sertifikat_satu_rangkaian ON sertifikat (sekolah_id) WHERE tahap = 'tindak_lanjut' AND program_id IS NULL");
        DB::statement('CREATE UNIQUE INDEX sertifikat_satu_program ON sertifikat (program_id) WHERE program_id IS NOT NULL');

        DB::statement("ALTER TABLE sertifikat ADD CONSTRAINT sertifikat_program_tl_check CHECK (program_id IS NULL OR tahap = 'tindak_lanjut')");
        DB::statement("ALTER TABLE sertifikat ADD CONSTRAINT sertifikat_status_proses_check CHECK (status_proses IN ('menunggu_rekap','rekap_tersedia','diproses','tersedia'))");

        // Programmes finished before this feature get their record now; the reference session is the
        // last non-cancelled session (latest date, then latest end time).
        DB::statement(<<<'SQL'
            INSERT INTO sertifikat (sekolah_id, tahap, program_id, kegiatan_acuan_id, status_proses, version, created_at, updated_at)
            SELECT DISTINCT ON (p.id) p.sekolah_id, 'tindak_lanjut', p.id, k.id, 'menunggu_rekap', 1, now(), now()
            FROM program_mantap p
            JOIN kegiatan k ON k.program_id = p.id AND k.status <> 'dibatalkan'
            WHERE p.status = 'selesai'
            ORDER BY p.id, k.tanggal DESC, k.waktu_selesai DESC, k.id DESC
        SQL);

        Schema::create('sertifikat_rekap', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sertifikat_id')->constrained('sertifikat')->restrictOnDelete();
            $table->unsignedInteger('versi');
            $table->text('path');
            $table->string('nama_asli');
            $table->unsignedBigInteger('ukuran')->nullable();
            $table->foreignId('diunggah_oleh')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['sertifikat_id', 'versi']);
        });

        DB::statement("ALTER TABLE sertifikat_rekap ADD CONSTRAINT sertifikat_rekap_ekstensi_check CHECK (lower(nama_asli) ~ '\\.(pdf|xls|xlsx|csv)$')");

        Schema::create('sertifikat_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sertifikat_id')->constrained('sertifikat')->restrictOnDelete();
            $table->string('aksi');
            $table->text('sebelum')->nullable();
            $table->text('sesudah')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('oleh')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('sertifikat_id');
        });

        DB::statement("ALTER TABLE sertifikat_riwayat ADD CONSTRAINT sertifikat_riwayat_aksi_check CHECK (aksi IN ('rekap_unggah','rekap_ganti','status','link_input','link_ganti'))");

        foreach (['sertifikat_rekap', 'sertifikat_riwayat'] as $history) {
            DB::unprepared("CREATE TRIGGER {$history}_no_update_delete BEFORE UPDATE OR DELETE ON {$history} FOR EACH ROW EXECUTE FUNCTION history_append_only()");
        }
    }

    /** Programme records are removed so the former one-per-stage index can be restored. */
    public function down(): void
    {
        foreach (['sertifikat_rekap', 'sertifikat_riwayat'] as $history) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$history}_no_update_delete ON {$history}");
        }

        Schema::dropIfExists('sertifikat_riwayat');
        Schema::dropIfExists('sertifikat_rekap');

        DB::statement('DELETE FROM sertifikat WHERE program_id IS NOT NULL');

        foreach (['sertifikat_program_tl_check', 'sertifikat_status_proses_check'] as $check) {
            DB::statement("ALTER TABLE sertifikat DROP CONSTRAINT IF EXISTS {$check}");
        }

        foreach (['sertifikat_satu_awal', 'sertifikat_satu_rangkaian', 'sertifikat_satu_program'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }

        Schema::table('sertifikat', function (Blueprint $table) {
            $table->unique(['sekolah_id', 'tahap']);
            $table->dropIndex(['status_proses']);
            $table->dropColumn('status_proses');
            $table->dropConstrainedForeignId('program_id');
        });
    }
};
