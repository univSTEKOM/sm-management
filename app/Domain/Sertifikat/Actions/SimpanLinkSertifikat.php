<?php

namespace App\Domain\Sertifikat\Actions;

use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Events\LinkSertifikatDisimpan;
use App\Domain\Sertifikat\Events\StatusSertifikatDiubah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Support\RiwayatSertifikat;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Admin Sertifikat records or replaces the SPS link of a record (FR-CRT-03 with the owner decisions
 * of 1 and 2 Dec 2026). One link per record: for Pelatihan Awal that SPS holds both the Beasiswa and
 * the Pelatihan certificates. The link is entered once processing started (Admin Sertifikat
 * downloaded the recap); it is never cleared, only replaced, and every change is kept in the history.
 *
 * Owner decision 2 Dec 2026: a saved link makes the record "Sertifikat Tersedia" automatically. The
 * issue date is set when the first link is saved and kept when the link is replaced.
 */
final class SimpanLinkSertifikat
{
    public function handle(User $actor, Sertifikat $sertifikat, string $link): Sertifikat
    {
        Gate::forUser($actor)->authorize('manageLink', $sertifikat);

        $data = Validator::make(
            ['link' => trim($link)],
            ['link' => ['required', 'string', 'max:2000', 'url:http,https', 'regex:/^https?:\/\//i']],
            [
                'required' => ':attribute wajib diisi.',
                'url' => ':attribute harus berupa tautan yang valid (diawali http:// atau https://).',
                'regex' => ':attribute harus diawali http:// atau https://.',
            ],
            ['link' => 'Link SPS'],
        )->validate();

        [$updated, $menjadiTersedia] = DB::transaction(function () use ($actor, $sertifikat, $data) {
            /** @var Sertifikat $locked */
            $locked = Sertifikat::query()->whereKey($sertifikat->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('manageLink', $locked);

            if (! in_array($locked->status_proses, [StatusProsesSertifikat::Diproses, StatusProsesSertifikat::Tersedia], true)) {
                throw DomainRuleViolation::withMessage('Link SPS dapat diinput setelah Admin Sertifikat mengunduh rekap presensi (status "Sertifikat Sedang Diproses").', 'link');
            }

            $sebelum = $locked->hasLink() ? (string) $locked->link : null;

            if ($sebelum === $data['link']) {
                throw DomainRuleViolation::withMessage('Link SPS tidak berubah.', 'link');
            }

            $statusSebelum = $locked->status_proses;

            $locked->forceFill(['link' => $data['link'], 'diinput_oleh' => $actor->id, 'diinput_at' => now()]);
            $locked->status_proses = StatusProsesSertifikat::Tersedia;
            $locked->tanggal_terbit ??= today();
            $locked->version++;
            $locked->save();

            RiwayatSertifikat::catat(
                $locked,
                $actor,
                $sebelum === null ? AksiRiwayatSertifikat::LinkInput : AksiRiwayatSertifikat::LinkGanti,
                $sebelum,
                $data['link'],
            );

            if ($statusSebelum !== StatusProsesSertifikat::Tersedia) {
                RiwayatSertifikat::catat($locked, $actor, AksiRiwayatSertifikat::Status, $statusSebelum->value, StatusProsesSertifikat::Tersedia->value,
                    catatan: 'Otomatis: link SPS disimpan.');
            }

            AuditWriter::record($sebelum === null ? 'sertifikat.link_input' : 'sertifikat.link_ganti', $actor, $locked, null,
                ['link' => $sebelum, 'status_proses' => $statusSebelum->value],
                ['link' => $data['link'], 'status_proses' => StatusProsesSertifikat::Tersedia->value, 'tanggal_terbit' => $locked->tanggal_terbit->toDateString()]);

            return [$locked, $statusSebelum !== StatusProsesSertifikat::Tersedia];
        });

        // Becoming available is announced once; a later replacement has its own notification.
        DB::afterCommit(fn () => $menjadiTersedia
            ? StatusSertifikatDiubah::dispatch($updated->id, $actor->id, StatusProsesSertifikat::Tersedia)
            : LinkSertifikatDisimpan::dispatch($updated->id, $actor->id, true));

        return $updated;
    }
}
