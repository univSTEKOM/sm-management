<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2 Dec 2026: one mentor account teaches one training class (e.g. hukum@... teaches
 * Pengacara Bisnis). Used to fill the mentor when a programme is created; the programme keeps its
 * own mentor_id, so assignment rules and existing data are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('kategori_id')->nullable()->after('cabang_id')
                ->constrained('kategori_pelatihan')->restrictOnDelete();
        });

        // A short-lived draft stored several classes per mentor in `mentor_kategori` (dev databases
        // only). Keep one class per mentor, then remove the draft table.
        if (Schema::hasTable('mentor_kategori')) {
            DB::statement('UPDATE users SET kategori_id = m.kategori_id FROM (SELECT user_id, MIN(kategori_id) AS kategori_id FROM mentor_kategori GROUP BY user_id) m WHERE m.user_id = users.id');
            Schema::drop('mentor_kategori');
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kategori_id');
        });
    }
};
