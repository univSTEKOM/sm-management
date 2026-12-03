<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2 Dec 2026: the coordination report names its outcome (four choices) instead of
 * only "bersedia yes/no". `bersedia` stays (scheduling still reads it); existing reports are mapped
 * without losing data: bersedia → bersedia, not bersedia → belum_pasti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_mantap', function (Blueprint $table) {
            $table->string('hasil_koordinasi')->nullable()->after('bersedia');
        });

        DB::statement("ALTER TABLE program_mantap ADD CONSTRAINT program_mantap_hasil_koordinasi_check CHECK (hasil_koordinasi IS NULL OR hasil_koordinasi IN ('bersedia','minta_perubahan_jadwal','belum_pasti','tidak_dapat_melanjutkan'))");
        DB::statement("UPDATE program_mantap SET hasil_koordinasi = CASE WHEN bersedia THEN 'bersedia' ELSE 'belum_pasti' END WHERE bersedia IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE program_mantap DROP CONSTRAINT IF EXISTS program_mantap_hasil_koordinasi_check');

        Schema::table('program_mantap', function (Blueprint $table) {
            $table->dropColumn('hasil_koordinasi');
        });
    }
};
