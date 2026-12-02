@php
    use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;

    /** @var \App\Domain\Sertifikat\Models\Sertifikat $sertifikat */
    $sertifikat = $getRecord();
    $sekarang = $sertifikat->status_proses;

    // The last stage, once reached, is a finished state (green check), not a step still in progress.
    $tuntas = fn (StatusProsesSertifikat $tahap) => $tahap->urutan() < $sekarang->urutan()
        || ($tahap === $sekarang && $tahap === StatusProsesSertifikat::Tersedia);

    $keterangan = [
        StatusProsesSertifikat::MenungguRekap->value => 'Menunggu Superadmin mengunggah rekap presensi.',
        StatusProsesSertifikat::RekapTersedia->value => 'Menunggu Admin Sertifikat mengunduh rekap.',
        StatusProsesSertifikat::Diproses->value => 'Admin Sertifikat menyiapkan sertifikat dan link SPS.',
        StatusProsesSertifikat::Tersedia->value => 'Link SPS sudah dapat dibuka.',
    ];
@endphp

<ol class="grid grid-cols-1 gap-2 md:grid-cols-4" data-testid="sertifikat-tahapan">
    @foreach (StatusProsesSertifikat::cases() as $tahap)
        @php
            $selesai = $tuntas($tahap);
            $aktif = $tahap === $sekarang && ! $selesai;
        @endphp
        <li @class([
            'flex items-start gap-3 rounded-lg border px-3 py-2.5 text-sm',
            'border-success-500 bg-success-50 dark:bg-success-500/10' => $selesai && $tahap === $sekarang,
            'border-gray-200 dark:border-white/10' => ! ($selesai && $tahap === $sekarang) && ! $aktif,
            'border-info-500 bg-info-50 dark:bg-info-500/10' => $aktif && $tahap === StatusProsesSertifikat::RekapTersedia,
            'border-warning-500 bg-warning-50 dark:bg-warning-500/10' => $aktif && $tahap === StatusProsesSertifikat::Diproses,
            'border-gray-400 bg-gray-50 dark:bg-white/5' => $aktif && $tahap === StatusProsesSertifikat::MenungguRekap,
        ]) @if ($tahap === $sekarang) aria-current="step" @endif>
            <span @class([
                'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                'bg-success-500 text-white' => $selesai,
                'bg-info-500 text-white' => $aktif && $tahap === StatusProsesSertifikat::RekapTersedia,
                'bg-warning-500 text-white' => $aktif && $tahap === StatusProsesSertifikat::Diproses,
                'bg-gray-500 text-white' => $aktif && $tahap === StatusProsesSertifikat::MenungguRekap,
                'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400' => ! $selesai && ! $aktif,
            ])>{{ $selesai ? '✓' : $tahap->urutan() }}</span>
            <span class="flex flex-col gap-0.5">
                <span @class([
                    'font-semibold text-gray-950 dark:text-white' => $tahap === $sekarang,
                    'text-gray-700 dark:text-gray-300' => $tahap !== $sekarang && $selesai,
                    'text-gray-500 dark:text-gray-400' => $tahap !== $sekarang && ! $selesai,
                ])>{{ $tahap->label() }}</span>
                @if ($tahap === $sekarang)
                    <span class="text-xs text-gray-600 dark:text-gray-400">{{ $keterangan[$tahap->value] }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ol>
