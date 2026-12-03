<?php

/*
 * Guards the static permission matrix (TD-08) against drift from PRD v1.3
 * section 9. The expected table below is written independently of
 * AccessConfig; any change to either side makes this test fail.
 *
 * Legend: A = all, C = own branch, T = assigned mentor, PJ = responsible
 * mentor, AK = Admin Cabang accounts only, - = denied.
 */

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Master\Models\AppSetting;
use App\Domain\Master\Models\Cabang;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Fixtures;

const PRD_MATRIX = [
    // Owner decisions 30 Nov 2026: Superadmin `A` everywhere; mentor READS every school, schedule
    // and statistic but WRITES only where assigned; Admin Pusat manages Admin Cabang accounts only (AK).
    // Programmes: `T` = the mentor assigned to the programme (PHASE_LOG 28 Nov 2026 item 6), not the
    // school's responsible mentor `PJ` ("Program tidak mensyaratkan mentor penanggung jawab sekolah").
    //                                SA   AP   AC   M
    'sekolah.view' => ['A', 'A', 'C', 'A'],  // M: read only
    'sekolah.create' => ['A', 'A', 'C', '-'],
    'sekolah.update' => ['A', 'A', 'C', '-'],
    'sekolah.correct_cabang' => ['A', '-', '-', '-'],
    'sekolah.transfer' => ['A', '-', '-', '-'],
    'sekolah.archive' => ['A', 'A', 'C', '-'],
    // Not in PRD v1.3: owner decision 26 Nov 2026 (PHASE_LOG D-03 updated), Superadmin and Admin Pusat.
    'sekolah.mou' => ['A', 'A', '-', '-'],
    'sekolah.kategori' => ['A', 'A', 'C', '-'],
    'narahubung.manage' => ['A', 'A', 'C', '-'],
    'narahubung.propose' => ['A', '-', '-', 'T'],
    'narahubung.decide' => ['A', 'A', 'C', '-'],
    'penugasan.assign' => ['A', 'A', '-', '-'],  // AP: A-02 (asumsi)
    'kegiatan.assign_pelaksana' => ['A', 'A', '-', '-'],
    'kontak_awal.record' => ['A', '-', '-', 'T'],
    'kegiatan.view' => ['A', 'A', 'C', 'A'],  // M: read only, other mentors included
    // Owner decision 28 Nov 2026: only Admin Pusat (and Superadmin) writes official schedules.
    'program_mantap.view' => ['A', 'A', '-', 'T'],
    'program_mantap.manage' => ['A', 'A', '-', '-'],
    'program_mantap.coordinate' => ['A', '-', '-', 'T'],
    'awal.create' => ['A', 'A', '-', '-'],
    'tl.create' => ['A', 'A', '-', '-'],
    'tl.create_after_last' => ['A', 'A', '-', '-'],
    'kegiatan.reschedule' => ['A', 'A', '-', '-'],
    'kegiatan.delete' => ['A', 'A', '-', '-'],
    'kegiatan.report' => ['A', '-', '-', 'T'],
    'kegiatan.admin_status' => ['A', 'A', '-', '-'],
    'laporan.view_detail' => ['A', 'A', 'C', 'T'],
    'rangkaian.set_last' => ['A', 'A', '-', '-'],
    'rangkaian.reopen' => ['A', 'A', '-', '-'],
    'sertifikat.view_status' => ['A', 'A', 'C', 'A'],
    'sertifikat.open_link' => ['A', 'A', 'C', 'T'],
    // Pengelolaan Sertifikat (owner decision 1 Dec 2026). Links and status belong to Admin Sertifikat
    // (column below), replacing BR-CRT-03; Admin Pusat monitors and downloads only.
    'sertifikat.kelola' => ['A', 'A', '-', '-'],
    'sertifikat.rekap_upload' => ['A', '-', '-', '-'],
    'sertifikat.rekap_download' => ['A', 'A', '-', '-'],
    'sertifikat.update_status' => ['-', '-', '-', '-'],
    'sertifikat.manage_link' => ['-', '-', '-', '-'],
    'sertifikat.riwayat' => ['A', '-', '-', '-'],
    'dashboard.view' => ['A', 'A', 'C', 'A'],
    'dashboard.branch_compare' => ['A', 'A', 'A', '-'],
    'klasemen.view' => ['A', 'A', 'A', 'A'],  // aggregate counts per category, no school data
    'users.manage' => ['A', 'AK', '-', '-'],
    'roles.assign' => ['A', 'AK', '-', '-'],
    'master.manage' => ['A', '-', '-', '-'],
    'audit.view' => ['A', '-', '-', '-'],
];

const SCOPE_CODES = [
    AccessConfig::ALL => 'A',
    AccessConfig::CABANG => 'C',
    AccessConfig::ASSIGNED => 'T',
    AccessConfig::RESPONSIBLE => 'PJ',
    AccessConfig::AKUN_CABANG => 'AK',
    AccessConfig::NONE => '-',
];

test('AccessConfig covers exactly the PRD abilities', function () {
    expect(AccessConfig::abilities())->toEqualCanonicalizing(array_keys(PRD_MATRIX));
});

test('every role scope matches PRD section 9 and the owner decisions', function (string $ability) {
    $roles = [Role::Superadmin, Role::AdminPusat, Role::AdminCabang, Role::Mentor];

    foreach ($roles as $i => $role) {
        expect(SCOPE_CODES[AccessConfig::scope($ability, $role)])
            ->toBe(PRD_MATRIX[$ability][$i], "{$ability} for {$role->value}");
    }
})->with(array_keys(PRD_MATRIX));

test('owner decision 30 Nov 2026: superadmin holds every ability with scope all, except the certificate work of 1 Dec 2026', function () {
    // Owner decision 1 Dec 2026: Admin Sertifikat alone sets the processing status and the SPS links.
    $milikAdminSertifikat = ['sertifikat.update_status', 'sertifikat.manage_link'];

    foreach (array_diff(AccessConfig::abilities(), $milikAdminSertifikat) as $ability) {
        expect(AccessConfig::scope($ability, Role::Superadmin))->toBe(AccessConfig::ALL, $ability);
    }

    foreach ($milikAdminSertifikat as $ability) {
        expect(AccessConfig::scope($ability, Role::Superadmin))->toBe(AccessConfig::NONE, $ability);
    }
});

test('owner decision 1 Dec 2026: admin sertifikat holds only the certificate abilities', function () {
    $milik = [
        'sertifikat.kelola' => AccessConfig::ALL,
        'sertifikat.rekap_download' => AccessConfig::ALL,
        'sertifikat.update_status' => AccessConfig::ALL,
        'sertifikat.manage_link' => AccessConfig::ALL,
        'sertifikat.riwayat' => AccessConfig::ALL,
        'sertifikat.open_link' => AccessConfig::ALL,
    ];

    foreach (AccessConfig::abilities() as $ability) {
        expect(AccessConfig::scope($ability, Role::AdminSertifikat))->toBe($milik[$ability] ?? AccessConfig::NONE, $ability);
    }
});

test('owner decision 30 Nov 2026: mentor reads everything listed, writes only where assigned', function () {
    $bacaSemua = ['sekolah.view', 'kegiatan.view', 'sertifikat.view_status', 'dashboard.view', 'klasemen.view'];
    // Read abilities that expose operational detail of another mentor stay assignment-bound.
    $bacaTerbatas = ['laporan.view_detail', 'sertifikat.open_link', 'program_mantap.view', 'dashboard.branch_compare'];

    foreach ($bacaSemua as $ability) {
        expect(AccessConfig::scope($ability, Role::Mentor))->toBe(AccessConfig::ALL, $ability);
    }

    foreach (array_diff(AccessConfig::abilities(), $bacaSemua, $bacaTerbatas) as $ability) {
        expect(AccessConfig::scope($ability, Role::Mentor))->toBeIn([AccessConfig::ASSIGNED, AccessConfig::NONE], "write {$ability}");
    }
});

describe('policies enforce role, branch and assignment', function () {
    beforeEach(function () {
        $this->cabangA = Cabang::factory()->create();
        $this->cabangB = Cabang::factory()->create();
        $this->mentorPj = User::factory()->mentor()->create();
        $this->mentorPelaksana = User::factory()->mentor()->create();
        $this->mentorLain = User::factory()->mentor()->create();
        $this->sekolah = Fixtures::sekolah($this->cabangA, $this->mentorPj);
        $this->kegiatan = Fixtures::kegiatan($this->sekolah, $this->mentorPelaksana);

        $this->users = [
            'superadmin' => User::factory()->superadmin()->create(),
            'admin_pusat' => User::factory()->adminPusat()->create(),
            'admin_cabang_sendiri' => User::factory()->adminCabang($this->cabangA)->create(),
            'admin_cabang_lain' => User::factory()->adminCabang($this->cabangB)->create(),
            'mentor_pj' => $this->mentorPj,
            'mentor_pelaksana' => $this->mentorPelaksana,
            'mentor_lain' => $this->mentorLain,
            'nonaktif_pusat' => User::factory()->adminPusat()->nonaktif()->create(),
        ];
    });

    test('kegiatan abilities', function (string $ability, array $allowed) {
        foreach ($this->users as $name => $user) {
            expect(Gate::forUser($user)->allows($ability, $this->kegiatan))
                ->toBe(in_array($name, $allowed, true), "{$ability} for {$name}");
        }
    })->with([
        'reschedule' => ['reschedule', ['superadmin', 'admin_pusat']],
        'updateDetail' => ['updateDetail', ['superadmin', 'admin_pusat']],
        'report' => ['report', ['superadmin', 'mentor_pj', 'mentor_pelaksana']],
        'adminStatus' => ['adminStatus', ['superadmin', 'admin_pusat']],
        'view (every mentor reads)' => ['view', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri', 'mentor_pj', 'mentor_pelaksana', 'mentor_lain']],
        'viewDetail' => ['viewDetail', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri', 'mentor_pj', 'mentor_pelaksana']],
        'delete (never via generic delete)' => ['delete', []],
    ]);

    test('sekolah abilities', function (string $ability, array $allowed) {
        foreach ($this->users as $name => $user) {
            expect(Gate::forUser($user)->allows($ability, $this->sekolah))
                ->toBe(in_array($name, $allowed, true), "{$ability} for {$name}");
        }
    })->with([
        'view (every mentor reads)' => ['view', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri', 'mentor_pj', 'mentor_pelaksana', 'mentor_lain']],
        'update' => ['update', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri']],
        'archive' => ['archive', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri']],
        'recordMou' => ['recordMou', ['superadmin', 'admin_pusat']],
        'viewMou' => ['viewMou', ['superadmin', 'admin_pusat']],
        'correctCabang (school has activities)' => ['correctCabang', []],
        'createAwal' => ['createAwal', ['superadmin', 'admin_pusat']],
        'createTl' => ['createTl', ['superadmin', 'admin_pusat']],
        'createProgram' => ['createProgram', ['superadmin', 'admin_pusat']],
        'createTlAfterLast' => ['createTlAfterLast', ['superadmin', 'admin_pusat']],
        'decideNarahubung' => ['decideNarahubung', ['superadmin', 'admin_pusat', 'admin_cabang_sendiri']],
        'proposeNarahubung' => ['proposeNarahubung', ['superadmin', 'mentor_pj', 'mentor_pelaksana']],
        'delete' => ['delete', []],
    ]);

    test('users.manage / roles.assign: superadmin manages every account, admin pusat only admin cabang accounts', function (string $ability, string $targetRole, array $allowed) {
        $target = match ($targetRole) {
            'superadmin' => User::factory()->superadmin()->create(),
            'admin_pusat' => User::factory()->adminPusat()->create(),
            'admin_cabang' => User::factory()->adminCabang($this->cabangB)->create(),
            'mentor' => User::factory()->mentor()->create(),
        };

        foreach ($this->users as $name => $user) {
            expect(Gate::forUser($user)->allows($ability, $target))
                ->toBe(in_array($name, $allowed, true), "{$ability} on {$targetRole} for {$name}");
        }
    })->with(['view', 'update', 'assignRole', 'deactivate', 'resetPassword'])->with([
        'superadmin target' => ['superadmin', ['superadmin']],
        'admin pusat target' => ['admin_pusat', ['superadmin']],
        'admin cabang target' => ['admin_cabang', ['superadmin', 'admin_pusat']],
        'mentor target' => ['mentor', ['superadmin']],
    ]);

    test('audit.view: only an active superadmin opens the audit log', function () {
        foreach ($this->users as $name => $user) {
            expect(Gate::forUser($user)->allows('viewAny', AuditLog::class))
                ->toBe($name === 'superadmin', "audit for {$name}");
        }
    });

    test('accounts are never deleted through the generic delete ability', function () {
        $target = User::factory()->mentor()->create();

        foreach ($this->users as $name => $user) {
            expect(Gate::forUser($user)->allows('delete', $target))->toBeFalse("delete for {$name}");
        }
    });

    test('master.manage: only an active superadmin manages master data and settings', function () {
        $cabang = Cabang::factory()->create();

        foreach ($this->users as $name => $user) {
            $expected = $name === 'superadmin';
            expect(Gate::forUser($user)->allows('viewAny', Cabang::class))->toBe($expected, "viewAny for {$name}")
                ->and(Gate::forUser($user)->allows('update', $cabang))->toBe($expected, "update for {$name}")
                ->and(Gate::forUser($user)->allows('manageSettings', AppSetting::class))->toBe($expected, "settings for {$name}");
        }
    });

    test('superadmin may correct the branch only while the school has no activity', function () {
        $kosong = Fixtures::sekolah($this->cabangA);

        expect(Gate::forUser($this->users['superadmin'])->allows('correctCabang', $kosong))->toBeTrue()
            ->and(Gate::forUser($this->users['admin_pusat'])->allows('correctCabang', $kosong))->toBeFalse();
    });

    test('closed activities and archived schools refuse writes', function () {
        $this->kegiatan->update(['status' => StatusKegiatan::Dibatalkan]);
        expect(Gate::forUser($this->users['admin_pusat'])->allows('reschedule', $this->kegiatan->fresh()))->toBeFalse();

        $this->sekolah->update(['diarsipkan_at' => now(), 'alasan_arsip' => 'Mundur']);
        $open = Fixtures::kegiatan($this->sekolah->fresh(), $this->mentorPelaksana);
        expect(Gate::forUser($this->mentorPelaksana)->allows('report', $open))->toBeFalse()
            ->and(Gate::forUser($this->users['admin_pusat'])->allows('update', $this->sekolah->fresh()))->toBeFalse();
    });
});
