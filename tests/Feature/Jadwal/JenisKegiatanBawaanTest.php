<?php

/*
 * Owner decision 2 Dec 2026: every activity is a training; the forms no longer ask for the kind and
 * new schedules get "Pelatihan". The master data and the column stay.
 */

use App\Domain\Jadwal\Support\KegiatanRules;
use App\Domain\Master\Models\JenisKegiatan;

beforeEach(function () {
    $this->pendampingan = JenisKegiatan::firstOrCreate(['nama' => 'Pendampingan']);
    $this->pelatihan = JenisKegiatan::firstOrCreate(['nama' => 'Pelatihan']);
    $this->waktu = ['tanggal' => '2026-12-10', 'waktu_mulai' => '09:00', 'waktu_selesai' => '11:00'];
});

test('a schedule without a kind gets Pelatihan', function () {
    expect(KegiatanRules::validate($this->waktu)['jenis_kegiatan_id'])->toBe($this->pelatihan->id);
});

test('an explicit kind is kept (existing callers and data)', function () {
    expect(KegiatanRules::validate($this->waktu + ['jenis_kegiatan_id' => $this->pendampingan->id])['jenis_kegiatan_id'])
        ->toBe($this->pendampingan->id);
});

test('when Pelatihan is deactivated the first active kind is used', function () {
    $this->pelatihan->update(['aktif' => false]);

    expect(JenisKegiatan::bawaanId())->toBe($this->pendampingan->id);
});
