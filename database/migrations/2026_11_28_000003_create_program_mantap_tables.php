<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pelatihan Sekolah Mantap as a staged programme: initial data by Admin Pusat, coordination by the
 * assigned mentor, official sessions (kegiatan) by Admin Pusat, then an append-only progress log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_mantap', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolah')->restrictOnDelete();
            $table->foreignId('kategori_id')->constrained('kategori_pelatihan')->restrictOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->restrictOnDelete();
            // Contact of this programme; empty means the school's primary contact.
            $table->string('narahubung_nama')->nullable();
            $table->string('narahubung_wa', 30)->nullable();
            $table->string('status')->default('menunggu_koordinasi');
            // Planned number of sessions, set with the official schedule.
            $table->unsignedSmallInteger('jumlah_sesi')->nullable();
            // Latest coordination report.
            $table->boolean('bersedia')->nullable();
            $table->text('jadwal_diinginkan')->nullable();
            $table->string('waktu_diinginkan')->nullable();
            $table->unsignedSmallInteger('jumlah_sesi_diusulkan')->nullable();
            $table->text('kebutuhan_teknis')->nullable();
            $table->timestampTz('dikoordinasikan_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['mentor_id', 'status']);
            $table->index('status');
        });

        DB::statement("ALTER TABLE program_mantap ADD CONSTRAINT program_mantap_status_check CHECK (status IN ('menunggu_koordinasi','koordinasi','menunggu_penjadwalan','terjadwal','berlangsung','selesai'))");
        DB::statement('ALTER TABLE program_mantap ADD CONSTRAINT program_mantap_jumlah_check CHECK (jumlah_sesi IS NULL OR jumlah_sesi >= 1)');
        // One unfinished programme per school and class.
        DB::statement("CREATE UNIQUE INDEX program_mantap_satu_berjalan ON program_mantap (sekolah_id, kategori_id) WHERE status <> 'selesai'");

        Schema::create('program_mantap_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('program_mantap')->restrictOnDelete();
            $table->string('aktivitas');
            $table->date('tanggal_aktivitas');
            $table->string('status_sebelum')->nullable();
            $table->string('status_sesudah');
            $table->foreignId('kegiatan_id')->nullable()->constrained('kegiatan')->restrictOnDelete();
            $table->text('catatan')->nullable();
            $table->jsonb('data')->nullable();
            $table->foreignId('oleh')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('program_id');
        });

        DB::unprepared('CREATE TRIGGER program_mantap_log_no_update_delete BEFORE UPDATE OR DELETE ON program_mantap_log FOR EACH ROW EXECUTE FUNCTION history_append_only()');

        Schema::table('kegiatan', function (Blueprint $table) {
            // NULL for initial trainings and for sessions made before programmes existed.
            $table->foreignId('program_id')->nullable()->constrained('program_mantap')->restrictOnDelete();
            $table->index('program_id');
        });

        DB::statement("ALTER TABLE kegiatan ADD CONSTRAINT kegiatan_program_tl_check CHECK (program_id IS NULL OR tahap = 'tindak_lanjut')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kegiatan DROP CONSTRAINT kegiatan_program_tl_check');

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
        });

        Schema::dropIfExists('program_mantap_log');
        Schema::dropIfExists('program_mantap');
    }
};
