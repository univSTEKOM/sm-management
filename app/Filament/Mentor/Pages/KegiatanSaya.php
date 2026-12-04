<?php

namespace App\Filament\Mentor\Pages;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Mentor\Support\ItemAgenda;
use App\Filament\Mentor\Support\KelompokSesi;
use App\Filament\Support\BadgeAktivitasMenu;
use App\Filament\Support\RunsDomainAction;
use App\Models\User;
use App\Support\Navigation\AktivitasMenu;
use App\Support\Navigation\MenuAktivitas;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Mentor work page (FR-MNT-04, FR-RPT-01/02). Mentors report progress but do not change schedules
 * (owner decision 28 Nov 2026).
 *
 * Redesign 2 Dec 2026: Perlu Tindakan, then the agenda grouped per programme (KelompokSesi, one
 * entry per programme with its sessions in an expandable list) with initial training as separate
 * entries, then a compact history.
 *
 * Records are loaded in computed properties (not public state) and every
 * action re-resolves its record through the scoped query, then the domain
 * action authorizes again (Implementation Plan 4.11).
 */
class KegiatanSaya extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Kegiatan Saya';

    protected static ?string $title = 'Kegiatan Saya';

    protected static ?string $slug = 'kegiatan-saya';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.mentor.pages.kegiatan-saya';

    use BadgeAktivitasMenu;

    protected static function menuAktivitas(): MenuAktivitas
    {
        return MenuAktivitas::KegiatanSaya;
    }

    /** Sekolah Mantap sessions the mentor executes. */
    protected static function aktivitasBaru(CarbonInterface $sejak): Builder
    {
        return Kegiatan::query()
            ->visibleTo(auth()->user(), 'kegiatan.report')
            ->where('tahap', Tahap::TindakLanjut->value)
            ->whereHas('sekolah', fn ($q) => $q->whereNull('diarsipkan_at'))
            ->where('kegiatan.created_at', '>', $sejak);
    }

    public function mount(): void
    {
        AktivitasMenu::tandaiDitinjau(MenuAktivitas::KegiatanSaya);
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->aktif && $user->role === Role::Mentor;
    }

    /**
     * Perlu Tindakan (redesign 2 Dec 2026): what the mentor must do now.
     *  - sesi: own open Sekolah Mantap sessions whose date has passed (FR-RPT-06). Initial training
     *    is left out: its status follows the schedule or Admin Pusat.
     *  - koordinasi: own programmes still waiting for the coordination result.
     *
     * @return array{sesi: Collection<int, Kegiatan>, koordinasi: Collection<int, ProgramMantap>}
     */
    #[Computed]
    public function perluTindakan(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return [
            'sesi' => $this->sesiMilikSaya()
                ->filter(fn (Kegiatan $k) => $k->status->isOpen() && $k->tanggal->lt(today()))
                ->sortBy(fn (Kegiatan $k) => [$k->tanggal->toDateString(), $k->waktu_mulai])
                ->values(),
            'koordinasi' => ProgramMantap::query()
                ->visibleTo($user, 'program_mantap.coordinate')
                ->whereIn('status', [StatusProgram::MenungguKoordinasi->value, StatusProgram::Koordinasi->value])
                ->whereNull('jumlah_sesi')
                ->whereHas('sekolah', fn ($q) => $q->whereNull('diarsipkan_at'))
                ->with(['sekolah', 'kategori'])
                ->orderBy('created_at')
                ->get(),
        ];
    }

    /**
     * Agenda: one entry per programme (or older series) with an open session, plus each upcoming
     * initial training on its own (every active mentor teaches there, owner decision 1 Dec 2026).
     * Sorted by the next date.
     *
     * @return Collection<int, ItemAgenda>
     */
    #[Computed]
    public function agenda(): Collection
    {
        $program = KelompokSesi::dari($this->sesiMilikSaya())
            ->filter(fn (KelompokSesi $g) => $g->adaSesiTerbuka())
            ->map(fn (KelompokSesi $g) => ItemAgenda::program($g,
                ($g->berikutnya() ?? $g->sesi->first(fn (Kegiatan $k) => $k->status->isOpen()))->tanggal->toDateString()));

        $awal = $this->awalQuery()
            ->whereIn('status', [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value])
            // A 2-day training stays on the agenda until its last day.
            ->where(fn (Builder $q) => $q->whereDate('tanggal', '>=', today())->orWhereDate('tanggal_hari2', '>=', today()))
            ->orderBy('tanggal')->orderBy('waktu_mulai')
            ->limit(30)
            ->get()
            ->map(fn (Kegiatan $k) => ItemAgenda::awal($k));

        return $program->concat($awal)->sortBy(fn (ItemAgenda $i) => $i->tanggal)->values();
    }

    /**
     * Finished work, compact: finished programmes (or series) and finished or cancelled initial
     * trainings, latest first.
     *
     * @return Collection<int, ItemAgenda>
     */
    #[Computed]
    public function riwayat(): Collection
    {
        $program = KelompokSesi::dari($this->sesiMilikSaya())
            ->filter(fn (KelompokSesi $g) => ! $g->adaSesiTerbuka() && $g->tanggalAkhir() !== null)
            ->map(fn (KelompokSesi $g) => ItemAgenda::program($g, $g->tanggalAkhir()->toDateString()));

        $awal = $this->awalQuery()
            ->whereIn('status', [StatusKegiatan::Selesai->value, StatusKegiatan::Dibatalkan->value])
            ->orderByDesc('tanggal')
            ->limit(10)
            ->get()
            ->map(fn (Kegiatan $k) => ItemAgenda::awal($k));

        return $program->concat($awal)->sortByDesc(fn (ItemAgenda $i) => $i->tanggal)->take(10)->values();
    }

    public function reportAction(): Action
    {
        return Action::make('report')
            ->label('Perbarui Status')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->modalHeading('Perbarui Status Kegiatan')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (array $arguments) => [
                'status' => $this->resolve($arguments, 'kegiatan.report')->status->value,
                'version' => $this->resolve($arguments, 'kegiatan.report')->version,
            ])
            ->schema([
                ToggleButtons::make('status')
                    ->options(collect(StatusKegiatan::cases())->mapWithKeys(fn (StatusKegiatan $s) => [$s->value => $s->label()])->all())
                    ->colors([
                        StatusKegiatan::BelumDimulai->value => 'gray',
                        StatusKegiatan::SedangBerlangsung->value => 'info',
                        StatusKegiatan::Selesai->value => 'success',
                        StatusKegiatan::Dibatalkan->value => 'danger',
                    ])
                    ->columns(2)
                    ->required(),
                Textarea::make('catatan')->label('Catatan')->rows(3)->required(),
                Hidden::make('version'),
            ])
            ->action(function (Action $action, array $data, array $arguments): void {
                $kegiatan = $this->resolve($arguments, 'kegiatan.report');

                RunsDomainAction::run($action, fn () => app(ReportKegiatan::class)->handle(
                    auth()->user(),
                    $kegiatan,
                    StatusKegiatan::from($data['status']),
                    (string) $data['catatan'],
                    isset($data['version']) ? (int) $data['version'] : null,
                ), 'Status kegiatan diperbarui');

                unset($this->perluTindakan, $this->agenda, $this->riwayat, $this->sesiMilikSaya);
            });
    }

    /** Scoped lookup: records outside the mentor's assignment resolve to 404. */
    private function resolve(array $arguments, string $ability): Kegiatan
    {
        return Kegiatan::query()
            ->visibleTo(auth()->user(), $ability)
            ->with('sekolah')
            ->findOrFail((int) ($arguments['kegiatan'] ?? 0));
    }

    /**
     * Every Sekolah Mantap session the mentor may report (assigned scope), loaded once per request
     * and grouped by programme for the agenda and the history.
     *
     * @return Collection<int, Kegiatan>
     */
    #[Computed]
    public function sesiMilikSaya(): Collection
    {
        return Kegiatan::query()
            ->visibleTo(auth()->user(), 'kegiatan.report')
            ->where('tahap', Tahap::TindakLanjut->value)
            ->whereHas('sekolah', fn ($q) => $q->whereNull('diarsipkan_at'))
            ->with(['sekolah', 'metode', 'program.kategori'])
            ->orderBy('tanggal')
            ->orderBy('waktu_mulai')
            ->get();
    }

    /**
     * Initial training of every school (read-only here: its status is not the mentor's to set).
     *
     * @return Builder<Kegiatan>
     */
    private function awalQuery(): Builder
    {
        return Kegiatan::query()
            ->visibleTo(auth()->user(), 'kegiatan.view')
            ->where('tahap', Tahap::Awal->value)
            ->whereHas('sekolah', fn ($q) => $q->whereNull('diarsipkan_at'))
            ->with(['sekolah.cabang', 'metode']);
    }
}
