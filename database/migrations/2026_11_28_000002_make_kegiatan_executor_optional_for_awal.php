<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 28 Nov 2026: the initial training needs no mentor assigned to the school.
 * Follow-up sessions still require an executing mentor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->unsignedBigInteger('mentor_pelaksana_id')->nullable()->change();
        });

        DB::statement("ALTER TABLE kegiatan ADD CONSTRAINT kegiatan_pelaksana_tl_check CHECK (tahap = 'awal' OR mentor_pelaksana_id IS NOT NULL)");
    }

    /** Fails on purpose while initial trainings without an executor exist. */
    public function down(): void
    {
        DB::statement('ALTER TABLE kegiatan DROP CONSTRAINT kegiatan_pelaksana_tl_check');

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->unsignedBigInteger('mentor_pelaksana_id')->nullable(false)->change();
        });
    }
};
