<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision 4 Dec 2026 (BR-SCH-02 revised): a school is a partner once its initial training is
 * Selesai (on that training's date) or, when it only takes Pelatihan Sekolah Mantap, once its first
 * session is scheduled (on the day it was scheduled); the earlier date counts. tanggal_mitra is a
 * derived cache (ProgressRecalculator), so only that column is recomputed, and only on rows whose
 * value differs. No schema change, no activity or history row is touched. Idempotent.
 * LEAST ignores NULL in PostgreSQL. kegiatan.created_at is stored in the application timezone
 * (timestamp without time zone), matching ProgressRecalculator.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE sekolah s
            SET tanggal_mitra = h.tgl
            FROM (
                SELECT s2.id, LEAST(
                    (SELECT min(k.tanggal) FROM kegiatan k
                     WHERE k.sekolah_id = s2.id AND k.tahap = 'awal' AND k.status = 'selesai'),
                    (SELECT min(k.created_at)::date FROM kegiatan k
                     WHERE k.sekolah_id = s2.id AND k.tahap = 'tindak_lanjut' AND k.status <> 'dibatalkan')
                ) AS tgl
                FROM sekolah s2
            ) h
            WHERE h.id = s.id AND s.tanggal_mitra IS DISTINCT FROM h.tgl
        SQL);
    }

    /** Previous meaning: the date of the finished initial training. */
    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE sekolah s
            SET tanggal_mitra = h.tgl
            FROM (
                SELECT s2.id,
                    (SELECT min(k.tanggal) FROM kegiatan k
                     WHERE k.sekolah_id = s2.id AND k.tahap = 'awal' AND k.status = 'selesai') AS tgl
                FROM sekolah s2
            ) h
            WHERE h.id = s.id AND s.tanggal_mitra IS DISTINCT FROM h.tgl
        SQL);
    }
};
