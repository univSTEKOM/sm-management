# Log Fase Implementasi

Ringkasan hasil per fase, asumsi baru, dan pekerjaan yang masih terbuka. Acuan: `docs/IMPLEMENTATION_PLAN.md` v1.4 Bagian 8.

## Fase 0 — Spike (SP-01 s.d. SP-06)

Lihat `docs/SPIKE_REPORT.md`. Diterima pemilik produk 23 Nov 2026.

## Fase 2 — Master & Pengguna (T-10, T-11) — 23 Nov 2026

### Hasil

| Deliverable | Implementasi | Bukti test |
|---|---|---|
| Seeder master (35 kab/kota, 6 kategori, Pelatihan/Pendampingan, Online/Offline, lokasi kampus) | `MasterDataSeeder` (idempoten) | `MasterDataActionTest` BR-USR-03 |
| Resources master (SA) | `app/Filament/Admin/Resources/Master/*` (Cabang, Kabupaten/Kota, Kategori Pelatihan, Jenis Kegiatan, Metode Kegiatan), grup menu "Data Master" | `MasterResourceTest` |
| Tanpa delete untuk data terpakai (FR-MST-02) | `DeleteMasterData` hanya untuk data yang tidak direferensikan (`MasterRegistry::isUsed`); data terpakai dinonaktifkan (`SetMasterDataAktif`); FK `RESTRICT` sebagai cadangan | `MasterDataActionTest` FR-MST-02 (4 test), `MasterResourceTest` |
| Data master nonaktif tidak ditawarkan untuk input baru | Validasi di `RegisterSekolah`, `UpdateSekolah`, `RescheduleKegiatan`, `CreateUser`/`UpdateUser`; dropdown hanya aktif (nilai lama tetap boleh dipertahankan) | `MasterResourceTest`, `UserActionTest` |
| Halaman Setting (`UpdateAppSetting`) | `PengaturanAplikasi` (lokasi kampus pusat) | `MasterDataActionTest`, `MasterResourceTest` |
| `UserResource` (SA) | `app/Filament/Admin/Resources/Users` + action `CreateUser`, `UpdateUser`, `DeactivateUser`, `ActivateUser`, `ResetUserPassword` | `UserActionTest` (18 kasus), `UserResourceTest` (17 kasus) |
| Reset password | Password sementara, wajib ganti, reset penghitung gagal login, semua sesi diakhiri, password tidak masuk audit | `UserActionTest` FR-AUTH-03 |
| Nonaktif dengan pencabutan sesi | Baris `sessions` dihapus + `remember_token` dirotasi (`SessionRevoker`); sesi yang tersisa ditolak panel (403) | `UserActionTest` FR-USR-02, `UserResourceTest` AC-AUTH-03 |
| Ganti password sendiri (sisa Fase 1) | `App\Filament\Auth\EditProfile` + `ChangeOwnPassword`; menghapus `wajib_ganti_password`; sesi saat ini tetap valid | `UserResourceTest` FR-AUTH-03 (HTTP), Playwright |
| Audit | `master.create/update/activate/deactivate/delete`, `setting.update`, `user.create/update/activate/deactivate/reset_password/password_change`; `login_gagal` mencatat `alasan: akun_nonaktif` | Semua test di atas memeriksa entri audit |

Exit criteria:
- **AC-USR-01 lulus**: AP dan AC mendapat 403 di halaman pengguna, langsung di komponen maupun di domain action.
- **AC-USR-02 lulus**: AP, AC, dan mentor mendapat 403 di 5 halaman master dan halaman Setting.
- **AC-USR-03 lulus**: laporan mentor yang dinonaktifkan tetap tercatat atas namanya.
- **AC-AUTH-03 lulus**: login akun nonaktif ditolak dan diaudit, riwayat lama tetap ada, dan sesi yang masih berjalan kehilangan akses.
- **FR-MST-02 terverifikasi.**
- **Audit tercatat.**

Tambahan dari keputusan 23 Nov 2026:
- **Butir 5:** IT-02..IT-13 kini juga diuji di panel kedua, yaitu blok `second panel` di `SP06IdleTimeoutTest` (11 test). IT-01/IT-07 sudah mencakup kedua panel. Dengan ini IT-01..IT-13 terverifikasi di kedua panel pada level HTTP.
- **Butir 1 dan 2:** `AGENTS.md`/`CLAUDE.md` diganti dengan instruksi proyek. Prosedur sinkronisasi Composer ada di sana, ditambah `scripts/check-vendor-sync.sh`.

### Angka pengujian

- **Pest:** 217 passed, 0 failed (1.018 assertions). Sebelumnya 120.
- **Playwright:** 4 passed (2 × SP-04 mobile 360, 2 × Fase 2 desktop).
- **Larastan level 5:** 0 error. **Pint:** bersih.

### Perbaikan selama fase

1. **Test menghapus database dev.** Sebelum fase ini, `DB_DATABASE` dari env container (`$_SERVER`) mengalahkan `<env force>` di `phpunit.xml`.
   - Perbaikan: `<server name="DB_DATABASE" force="true">`.
   - Pengaman: `tests/TestCase.php` menolak menjalankan test pada database yang namanya tidak berakhiran `_test`.
2. **Batas memori test.** Proses test kehabisan memori 128 MB karena manifest ikon membesar seiring jumlah test dalam satu proses. Perbaikan: `memory_limit=512M` khusus test di `phpunit.xml`.
3. **Flag wajib ganti password tidak pernah dihapus.** Halaman profil bawaan tidak menghapus `wajib_ganti_password`, sehingga akun baru akan terkunci di halaman profil. Perbaikan: halaman profil kustom.
4. **Kode BPS factory bentrok.** Kode kabupaten di factory bisa bentrok dengan kode hasil seed. Factory sekarang memakai `99xx`.

### Asumsi baru (perlu konfirmasi)

| ID | Asumsi | Alasan (paling aman) |
|---|---|---|
| F2-A01 | Tabel `kabupaten_kota` diberi kolom `aktif`. PRD 16.10 tidak mencantumkannya, tetapi FR-MST-02 berlaku untuk seluruh data master | Tanpa kolom ini, kabupaten yang terpakai tidak bisa dinonaktifkan maupun dihapus |
| F2-A02 | Data master yang belum pernah dipakai boleh dihapus SA | FR-MST-02 hanya melarang penghapusan data terpakai |
| F2-A03 | SA tidak dapat mengubah role, menonaktifkan, atau me-reset password **akunnya sendiri** lewat menu Pengguna. Password sendiri diganti lewat Profil | Mencegah sistem terkunci tanpa Superadmin aktif |
| F2-A04 | Mentor yang masih punya penugasan aktif **ditolak** saat dinonaktifkan atau diganti role-nya sampai ditugaskan ulang. Modal menampilkan peringatan dan jumlah sekolahnya | PRD E4: "peringatan dan paksa penugasan ulang sebelum nonaktif". Action penugasan dibuat di Fase 3, jadi sampai saat itu penugasan diakhiri lewat Fase 3 |
| F2-A05 | Pengguna tidak dapat mengubah nama/email sendiri di Profil, hanya password | BR-USR-01: hanya SA yang mengubah akun |
| F2-A06 | Perubahan role, atau perubahan cabang Admin Cabang, mengakhiri semua sesi pengguna itu | Hak akses baru berlaku segera |
| F2-A07 | `cabang_id` mentor opsional (informasi saja), tidak memengaruhi scope; untuk SA/AP selalu kosong | PRD 16.4 |
| F2-A08 | Mengaktifkan kembali Admin Cabang ditolak bila cabangnya nonaktif | Mencegah AC aktif tanpa cabang aktif |

### Masih terbuka

- **Lockout login (TD-09)** belum diimplementasikan. Catatan risiko: Filament membatasi login 5 percobaan per menit **per IP**. Di kantor atau kampus dengan satu IP publik bersama, beberapa pengguna yang login bersamaan bisa ikut tertahan. Ini perlu diputuskan bersama TD-09.
- **Pesan login gagal** masih bawaan Filament ("Kredensial yang diberikan tidak dapat ditemukan."), sedangkan AC-AUTH-02 meminta "Email/username atau password salah". Ini sisa Fase 1.
- **Sisa Fase 1** yang belum dikerjakan: CI pipeline, environment staging dan backup harian (TD-06), serta navigasi per role yang lengkap.
- **SP-04:** uji perangkat fisik dan tinjauan pengguna (sebelum MVP dinyatakan siap). **SP-07:** saat fase kalender. **LS-05:** saat ada komponen `#[Locked]`.

## Fase 3 — Sekolah, Narahubung & Mentor (T-12, T-12a, T-13, T-14) — 23 Nov 2026

### Keputusan pemilik produk (23 Nov 2026)

- **D-01 Label MOU.** Setiap sekolah diberi label "Sudah MOU" atau "Belum MOU".
- **D-02 Status pelatihan keseluruhan.** Statusnya diturunkan dari data dan hanya untuk tampilan; tidak disimpan atau diinput.
  - *Belum dimulai:* belum ada kegiatan (awal maupun TL) yang Sedang Berlangsung atau Selesai.
  - *Sedang berlangsung:* sudah ada kegiatan yang berjalan atau selesai, tetapi program belum selesai.
  - *Sudah selesai:* posisi tahap Selesai Program (PRD 15.3).
  - Label "Sudah Berjalan / Hampir Selesai / Selesai" tidak dipakai.
- **D-03 MOU dicatat manual oleh Admin Pusat.** Status "Sudah MOU" bergantung pada apakah admin sudah memasukkan dokumen MOU.
  - Ability baru `sekolah.mou` hanya untuk Admin Pusat (ALL). SA, AC dan M tidak punya akses.
  - Ability ini ditambahkan ke `AccessConfig` dan ke golden matrix `PermissionMatrixTest` dengan komentar sumber keputusan.

### Hasil

- **MOU.** Migrasi `2026_11_23_000002_add_mou_to_sekolah` menambah kolom berikut:
  - `mou_dokumen_url` (CHECK `^https?://`);
  - `mou_tanggal`, `mou_dicatat_oleh`, `mou_dicatat_at`.

  Action `RecordSekolahMou` punya dua operasi, keduanya diaudit:
  - `handle`: mencatat atau memperbarui MOU;
  - `revoke`: membatalkan MOU, wajib dengan alasan.
- **Status turunan.**
  - Enum `StatusPelatihan` (D-02) dan `StatusSertifikat` (PRD 15.4; "Belum Berlaku" ditampilkan sebagai "Belum Tersedia").
  - Progres TL "x/y sesi selesai" (PRD 15.5).
  - Hitungan diambil lewat `withCount` (`Sekolah::ringkasanCounts()`); scope `whereStatusPelatihan` dipakai untuk filter.
- **Domain actions.**
  - `ArchiveSekolah`: wajib alasan; ditolak jika masih ada kegiatan terbuka.
  - `CorrectSekolahCabang`: hanya SA; hanya jika sekolah belum punya kegiatan apa pun; wajib alasan; mencatat `sekolah_cabang_koreksi` dan audit.
  - `ManageNarahubung`: add, update, deactivate, setUtama. Selalu ada tepat satu narahubung utama aktif. Setiap perubahan menulis `narahubung_riwayat` dan memakai optimistic lock.
  - `ProposeNarahubungChange` dan `DecideNarahubungProposal`: persetujuan diterapkan lewat `ManageNarahubung`, dan riwayat menyimpan `usulan_id`; penolakan wajib alasan.
  - `AssignMentor`: SA dan AP; penugasan lama ditutup dengan alasan; mentor boleh lintas cabang.
  - `RegisterSekolah` kini juga menulis riwayat narahubung pertama dan memvalidasi format nomor WA.
- **Event dan notifikasi.**
  - Event `UsulanNarahubungDiajukan`, `UsulanNarahubungDiputuskan` dan `MentorDitugaskan` dikirim setelah commit.
  - Listener `SendSekolahNotifications` mengirim notifikasi database Filament ke AP dan AC cabang (usulan), ke pengusul (keputusan), dan ke mentor (penugasan). Aktor tidak menerima notifikasi atas tindakannya sendiri.
- **Panel admin — Daftar Sekolah Mitra** (grup navigasi "Sekolah Mitra").
  - Kolom: No, nama + kabupaten, jenjang, cabang, MOU, status pelatihan, posisi tahap + progres TL, penanggung jawab, narahubung (jabatan, WA dengan tautan wa.me), sertifikat Awal/TL.
  - Filter (AND): cabang, kabupaten, jenjang, posisi, status pelatihan, mentor, kategori, MOU, sertifikat, arsip.
  - Jumlah query per halaman tetap (diuji: N+1 terdeteksi lewat uji mutasi).
- **Panel admin — Detail Sekolah.**
  - Tab: Ringkasan, Penugasan Mentor, Progres & Catatan, Riwayat (narahubung dan koreksi cabang), Sertifikat.
  - Relation manager: Narahubung, Pelatihan Awal, Tindak Lanjut. Kegiatan dipisah per tahap (AC-SCH-09).
  - Header action: Tetapkan/Ganti Mentor, Edit; di grup "Lainnya": Catat/Perbarui MOU, Batalkan MOU, Koreksi Cabang, Arsipkan. Setiap action tampil sesuai policy.
- **Antrean usulan.** `UsulanNarahubungResource` (`/admin/usulan-narahubung`):
  - badge jumlah usulan terbuka; aksi Setujui dan Tolak;
  - ber-scope `narahubung.decide`, sehingga AC hanya melihat cabangnya dan SA tidak punya akses.
- **Panel mentor.** Menu "Sekolah":
  - default filter "Sekolah Saya"; filter bisa dikosongkan untuk melihat semua sekolah (A-01);
  - detail memakai infolist yang sama, plus action "Usulkan Perubahan Narahubung" (hanya untuk sekolah yang ditugaskan);
  - tab Progres & Catatan dan tautan sertifikat hanya tampil untuk sekolah yang ditugaskan.

### Angka pengujian

- Pest: 269 lulus (1286 assertion). Termasuk `SekolahActionTest`, `SekolahResourceTest` dan `SekolahRegistrationTest`, dengan nama test memuat ID AC-SCH.
- Playwright: 5 lulus.
  - Spec baru `fase3-narahubung`: mentor mengusulkan narahubung, AP menyetujui, narahubung tampil di detail sekolah.
  - Spec ini menunggu 61 detik karena rate limit login 5 per menit per IP.
- AC-SCH-06: query daftar sekolah (scope, filter status, eager load, paginasi 25) pada 5.002 sekolah berjalan 124–347 ms di container dev. Data diukur di dalam transaksi yang di-rollback.
- Larastan level 5: 0 error. Pint: bersih.

### Asumsi baru (perlu konfirmasi)

| ID | Asumsi | Alasan |
|---|---|---|
| F3-A01 | Dokumen MOU disimpan sebagai tautan (http/https), sama seperti sertifikat; tanggal MOU opsional | Tidak ada fitur unggah berkas di MVP |
| F3-A02 | Tautan dokumen MOU terlihat oleh role admin yang berhak melihat sekolah; mentor hanya melihat status Sudah/Belum MOU | Paling sedikit kewenangan |
| F3-A03 | Arsip ditolak selama sekolah masih punya kegiatan Belum Dimulai/Sedang Berlangsung | Mengikuti K-09 v1.3: kegiatan diselesaikan atau dibatalkan dulu |
| F3-A04 | Pembatalan MOU wajib alasan, dan alasannya disimpan di audit | Jejak perubahan status |
| F3-A05 | Usulan perubahan untuk narahubung yang sudah nonaktif tidak bisa disetujui, hanya ditolak | Mencegah menghidupkan data nonaktif tanpa sengaja |
| F3-A06 | Nomor WA divalidasi longgar: angka, spasi, tanda hubung, awalan +, minimal 7 digit. Tautan wa.me mengubah awalan 0 menjadi 62 | Format nomor di lapangan beragam |
| F3-A07 | Penggantian mentor tanpa alasan dicatat dengan keterangan "Diganti" | Alasan tidak diwajibkan PRD |
| F3-A08 | AC-SCH-17 ("ditolak 403") dipenuhi dengan 404 dari query ber-scope | Sesuai arsitektur (Implementation Plan 4.5): record di luar scope tidak boleh terkonfirmasi ada |

### Masih terbuka / di luar fase ini

- **Dashboard dan klasemen** (UI brief bagian Dashboard) menunggu Fase 8.
- **Menu Jadwal** (Awal, TL, Kalender) dan halaman jadwal lintas sekolah (AC read-only) menunggu Fase 4.
- **Pengelolaan tautan sertifikat** menunggu Fase 6.
- **Kontak awal** (`kontak_awal.record`) belum punya UI.
- **Item terbuka dari Fase 2** tetap berlaku: TD-09 lockout, AC-AUTH-02, CI/staging/backup, SP-04 di perangkat fisik, SP-07, LS-05.

## Tindak lanjut Fase 1/2: kebijakan login (TD-09, AC-AUTH-02)

Keputusan pemilik: F2-A01..A03 disetujui (status aktif Kab/Kota; SA tidak mengubah role/menonaktifkan/mereset akunnya sendiri; password hanya lewat Profil). F2-A04..A08 **belum disetujui**, menunggu keputusan setelah detailnya dibaca.

Diimplementasikan (`app/Support/Auth/LoginThrottle.php`, `app/Filament/Auth/Login.php`, dipakai kedua panel):

| Lapisan | Aturan |
|---|---|
| Per akun (semua IP) | 5 kegagalan berturut-turut mengunci akun 15 menit (`gagal_login`, `dikunci_sampai`); password benar pun ditolak selama terkunci; kunci kedaluwarsa memulai hitungan baru; login sukses mereset |
| Per akun + IP | 5 kegagalan / 15 menit; berlaku juga untuk email yang tidak ada, dengan respons identik (tidak membocorkan keberadaan akun) |
| Per IP | 50 kegagalan / 15 menit untuk menahan tebakan massal; cukup longgar agar banyak staf di satu IP publik tidak saling terblokir |

- Throttle bawaan Filament (5/menit/IP) dimatikan; hanya kegagalan yang dihitung, login sukses tidak memakai jatah.
- Pesan gagal: "Email/username atau password salah." (sama untuk akun ada/tidak). Percobaan gagal diaudit `login_gagal`; percobaan yang diblokir diaudit `login_diblokir`.
- Konsekuensi yang diterima: pihak lain dapat mengunci akun korban 15 menit dengan 5 tebakan (inheren pada TD-09). Pemulihan: tunggu 15 menit atau SA mereset password.
- Spec E2E Fase 3 tidak lagi menunggu 61 detik.
- Tests: `tests/Feature/Auth/LoginThrottleTest.php` (10 test, termasuk pengguna dengan IP sama tidak saling terblokir).

CI (`.github/workflows/ci.yml`), skrip backup (`scripts/backup-db.sh`) dan catatan staging (`docs/ops/STAGING_DAN_BACKUP.md`) dibuat; staging belum ada (butuh keputusan host/domain/kredensial), CI belum pernah dijalankan di GitHub.

## Fase 4: Penjadwalan (T-15, T-16, T-17)

### Audit sebelum implementasi
Sudah ada dari fase sebelumnya dan tidak diulang: tabel `kegiatan` (indeks unik satu pelatihan awal aktif per sekolah, satu penanda sesi terakhir), `RescheduleKegiatan` + riwayat versi + optimistic lock, `KegiatanPolicy`, `ScopeResolver::applyToKegiatanQuery`, ability `awal.create`, `tl.create`, `tl.create_after_last`, `kegiatan.assign_pelaksana` di `AccessConfig`, `ProgressRecalculator`, Relation Manager Awal/TL, halaman mentor "Kegiatan Saya". Yang belum ada: action pembuatan jadwal Awal dan sesi TL, Tunjuk Pelaksana, ubah nama sesi, notifikasi jadwal, halaman Jadwal lintas sekolah. Listener `JadwalDiubah` ternyata belum ada, sehingga BR-ACT-07 belum terpenuhi; dilengkapi di fase ini.

### Hasil
- Domain (`app/Domain/Jadwal/Actions`): `CreateJadwalAwal`, `CreateSesiTindakLanjut`, `AssignPelaksanaKegiatan`, `UpdateKegiatanDetail`, validasi bersama `KegiatanRules`. Matriks permission (`AccessConfig`) tidak diubah; ditambah ability Policy yang memetakan ke ability yang sudah ada (`createAwal`, `createTl`, `createTlAfterLast`, `assignPelaksanaBaru`, `updateDetail`, `assignPelaksana`).
- Notifikasi (`SendSekolahNotifications`): jadwal baru (pelaksana, AP, AC cabang), jadwal diubah (oleh mentor ke admin; oleh admin ke pelaksana), pelaksana ditunjuk. Pelaku tidak menerima notifikasinya sendiri.
- UI admin: halaman **Jadwal** lintas sekolah (tab Pelatihan Awal / Tindak Lanjut, filter status, mentor, cabang, rentang tanggal, tanpa aksi); di detail sekolah: Jadwalkan Pelatihan Awal, Tambah Sesi TL, Tunjuk Pelaksana, Ubah Detail, Riwayat Jadwal, ringkasan "Online x · Offline y (acuan juklak 4+1)".
- UI mentor: Tambah Sesi Tindak Lanjut di detail sekolah (mentor penanggung jawab saja); jadwal ulang tetap dari Kegiatan Saya.
- Test (akhir, setelah pemeriksaan tambahan): Pest 360 lulus (1771 assertion), Playwright 6 lulus, Larastan 0 error, Pint bersih.
- Status pelatihan sekolah memakai progres kegiatan yang sama (`StatusPelatihan::derive`), diuji dari jadwal dibuat sampai sesi berlangsung.

### Konflik yang perlu keputusan pemilik
**K4-01 (DISETUJUI pemilik, 24 Nov 2026).** Halaman Jadwal lintas sekolah read-only untuk semua role; Admin Cabang tetap membuat dan menjadwal ulang di sekolah cabangnya sendiri sesuai matriks, tidak di cabang lain; pengelolaan lewat detail sekolah. Uraian awal konflik:

**K4-01. "Admin Cabang read-only" vs PRD.** Arahan Fase 4 meminta Admin Cabang melihat jadwal lintas sekolah read-only. PRD 13.4/13.5 dan `AccessConfig` memberi Admin Cabang hak membuat dan menjadwal ulang di cabangnya (`awal.create`, `tl.create`, `kegiatan.reschedule`). Matriks tidak diubah. Penyelesaian sementara: halaman Jadwal lintas sekolah read-only untuk **semua** role, sedangkan membuat dan menjadwal ulang dilakukan dari detail sekolah sesuai matriks (AC tetap bisa di cabangnya). Bila pemilik ingin AC benar-benar tanpa hak tulis, itu perubahan matriks (`awal.create`, `tl.create`, `kegiatan.reschedule`, `kegiatan.delete` untuk `admin_cabang` menjadi NONE) dan perlu keputusan.

### Asumsi baru
| ID | Asumsi | Dasar |
|---|---|---|
| F4-A01 | Lokasi pelatihan awal diambil dari pengaturan "lokasi kampus pusat"; bila kosong, jadwal ditolak dengan pesan. Detail ruang opsional ditambahkan setelah tanda "—" | FR-JDA-03 |
| F4-A02 | Penambahan sesi TL ditolak setelah rangkaian "Selesai Program" sampai AP membukanya kembali | BR-TL-09 |
| F4-A03 | Penanda sesi terakhir yang sesinya Dibatalkan dianggap tidak berlaku, sehingga mentor boleh menambah sesi | BR-TL-12 |
| F4-A04 | Setelah sesi terakhir berlaku ditetapkan, hanya AP yang menambah sesi (SA dan AC juga ditolak, mengikuti `tl.create_after_last`) | Matriks |
| F4-A05 | Mentor tidak mengubah nama sesi, jenis, atau keterangan; hanya jadwal (tanggal, waktu, lokasi, tautan) | C-04 |
| F4-A06 | Nomor urut tidak dipakai ulang: sesi Dibatalkan tetap memegang nomornya, sesi baru = nomor terbesar + 1 | AC-JTL-02, AC-JTL-16 |
| F4-A07 | Mentor pelaksana default = mentor penanggung jawab; hanya SA/AP yang boleh menunjuk mentor lain, dan hanya untuk kegiatan yang belum Selesai/Dibatalkan | `kegiatan.assign_pelaksana` |
| F4-A08 | Tanggal jadwal boleh di masa lalu (pencatatan susulan) | PRD tidak melarang |

### Belum dikerjakan di fase ini
- ~~Kalender (T-18)~~: dikerjakan setelah spike SP-07, lihat bagian "Kalender jadwal" di bawah.
- Hapus kegiatan (`kegiatan.delete`, BR-ACT-09/E10), sesi terakhir, buka kembali rangkaian, dan notifikasi sertifikat: Fase 5.
- Jadwal Koordinasi mentor: Fase 5.

### Pemeriksaan tambahan Fase 4 (24 Nov 2026)
Dua cacat ditemukan dan diperbaiki: (1) `CreateSesiTindakLanjut` tidak menghitung ulang posisi sekolah, sehingga sekolah tetap "Mitra – Belum Tindak Lanjut" setelah sesi pertama dibuat (sekarang memanggil `ProgressRecalculator`); (2) tabel riwayat belum append-only di database walau `AGENTS.md` menyatakannya; migrasi `2026_11_24_000001` memasang trigger pada `kegiatan_jadwal_riwayat`, `laporan_revisi`, `rangkaian_tl_riwayat`, `kontak_awal`, `narahubung_riwayat`, `sekolah_cabang_koreksi`. Aksi pembuatan kini mengembalikan model yang sudah di-refresh (kolom `version` terisi).

| Pemeriksaan | Bukti |
|---|---|
| Nomor urut aman dari request bersamaan | `scripts/concurrency-check.php`: 8 proses paralel pada satu sekolah menghasilkan nomor 1..8 tanpa duplikat dan tanpa error. Uji mutasi: tanpa `lockForUpdate` hanya 1 sesi berhasil dan sisanya gagal karena indeks unik (jadi database tetap mencegah duplikat, kunci baris membuat semuanya berhasil berurutan). Test Pest memastikan kunci baris diambil sebelum `max(urutan)` dan indeks unik menolak duplikat |
| Optimistic lock | Proses paralel: 6 simpan dari versi yang sama, 1 menang dan 5 ditolak "Data telah diubah pengguna lain"; 6 jadwal ulang paralel menghasilkan tepat 1 baris riwayat. Test: simpan basi tidak menimpa, versi lama ditolak oleh aksi lain, form tabel mengirim versi yang dimuat |
| Notifikasi tidak ganda, pelaku tidak menerima | Tiap penerima tepat 1 untuk jadwal baru dan jadwal diubah, juga bila aksi berjalan dalam transaksi luar; aksi yang gagal tidak mengirim apa pun; `send()` kini juga membuang penerima ganda |
| Isolasi Admin Cabang lewat request langsung | Seluruh aksi (buat Awal, buat sesi, jadwal ulang, ubah detail, tunjuk pelaksana) ditolak untuk cabang lain; HTTP: 404 untuk halaman sekolah, daftar Jadwal tidak memuat nama sekolah cabang lain; panggilan komponen yang dipalsukan tidak menulis apa pun |
| Status sekolah | Dijadwalkan, dijadwal ulang, berjalan, selesai, dan dibatalkan diuji lewat `ReportKegiatan` dan `ProgressRecalculator` (posisi, tanggal mitra, sertifikat Awal, kembali ke Belum TL saat sesi satu-satunya dibatalkan) |
| Sesi terakhir | Penetapan sesi terakhir (aksi AP) adalah Fase 5 dan belum dibuat. Aturan penyelesaian yang bergantung padanya diuji: sesi lain belum selesai, sesi terakhir sendiri belum selesai, tanpa penanda (E22), sesi Dibatalkan non-terakhir (AC-JTL-14), sesi terakhir dibatalkan (AC-JTL-15); database menolak penanda kedua dan penanda pada pelatihan awal |
| Riwayat jadwal | Versi berurutan dengan nilai sebelum/sesudah, pelaku, alasan; aksi yang ditolak tidak meninggalkan riwayat; UPDATE/DELETE langsung ke tabel riwayat ditolak trigger; kegiatan berriwayat tidak dapat dihapus; riwayat bertahan setelah kegiatan dibatalkan |

Catatan batas: ketiga skenario paralel memakai proses PHP nyata pada database sementara (`sm_concurrency_check`, dibuat dan dihapus skrip), bukan bagian suite Pest karena Pest berjalan dalam satu transaksi. Skrip dijalankan manual.


### Kalender jadwal (T-18, TD-13, SP-07) — 24 Nov 2026
**Keputusan TD-13: `saade/filament-fullcalendar` ^4.0 (v4.0.1, FullCalendar 6.1.22).** Disetujui pemilik produk. Cadangan ^5.0 (FullCalendar 7) tidak dipakai: hook DOM-nya ber-class hash dan perlu ditulis ulang, tanpa keuntungan untuk kebutuhan ini.

| Kriteria SP-07 | Bukti |
|---|---|
| Composer bersih di stack terkunci | `composer require` ^4.0 dan ^5.0 (dry-run) resolve tanpa konflik; ^4.0 dipasang di `composer.json` |
| Bulan, minggu, agenda; 360px | Playwright desktop dan 360px: tanpa scroll horizontal, ponsel membuka tampilan Agenda |
| Event lewat query ber-scope | `KalenderQuery` memakai `ScopeResolver::applyToKegiatanQuery(..., 'kegiatan.view')`; filter hanya mempersempit |
| Read-only | `onEventDrop`, `onEventResize`, `onDateSelect` dinetralkan; plugin hanya `dayGrid`, `timeGrid`, `list` (tanpa `interaction`); `editable` dan `selectable` false; `headerActions` dan `modalActions` kosong |
| Perubahan jadwal hanya lewat `RescheduleKegiatan` | Aksi "Jadwal Ulang" di widget; test memindai sumber widget (hanya `RescheduleKegiatan`, tanpa `save/update/create/DB::`) |
| Hanya fitur MIT | Plugin terdaftar dikunci test pada kedua panel; tanpa license key. Paket MIT, `@fullcalendar/core,daygrid,timegrid,list` MIT |
| Tanpa error konsol | Playwright memeriksa konsol di semua skenario |

**Risiko yang diketahui:** (1) dist paket v4 menyertakan kode plugin premium (tidak aktif kecuali didaftarkan; kami tidak mendaftarkannya, dikunci test). Bila kebijakan menuntut bundel tanpa kode premium, perlu widget sendiri di atas paket `@fullcalendar/*` MIT. (2) ^4 adalah lini lama; upgrade ke ^5 mungkin diperlukan kelak. (3) Package v4 punya method Livewire publik penulis (`onEventDrop`, `onEventResize`, `onDateSelect`); jangan dihapus override-nya saat upgrade paket.

**Yang dibuat:** `app/Domain/Jadwal/Support/KalenderQuery.php` (query ber-scope + filter), `KalenderEvent.php` (pemetaan event), `app/Filament/Widgets/KalenderJadwalWidget.php`, halaman `app/Filament/Admin/Pages/KalenderJadwal.php` (menu Jadwal > Kalender) dan `app/Filament/Mentor/Pages/KalenderJadwal.php`, view `resources/views/filament/widgets/kalender-*.blade.php`, `resources/css/kalender.css`. Plugin didaftarkan di kedua panel. `AccessConfig` dan domain action tidak diubah.

**Perilaku:** tampilan Bulan, Minggu, Agenda; blok event memuat sekolah, jam, jenis, mentor, dan label status; warna menurut jenis (Awal biru, Tindak Lanjut hijau), kegiatan dibatalkan tetap tampil abu-abu, bercoret, dan berlabel "Dibatalkan". Filter jenis, cabang (disembunyikan untuk Admin Cabang), mentor, status; nilai filter tak dikenal menghasilkan daftar kosong. Klik event membuka detail (lokasi dan tautan hanya bila policy `viewDetail` mengizinkan) dengan tombol "Jadwal Ulang" bila Policy mengizinkan.

**Asumsi baru (perlu keputusan):**
- **K-KAL-01:** Mentor melihat seluruh kegiatan (sesuai `kegiatan.view` mentor = koordinasi) dan hanya dapat menjadwal ulang miliknya (`kegiatan.reschedule` = ASSIGNED). Tampilan lintas sekolah tetap read-only. Tidak ada perubahan matriks.
- **K-KAL-02:** Event dibatasi 1000 per rentang tampilan. Tanggal dan jam berasal dari satu tanggal + jam mulai/selesai (kegiatan tidak lintas hari).
- **K-KAL-03:** Di layar < 640px kalender dibuka pada Agenda lewat skrip kecil di view (menunggu kalender siap, maksimal 5 detik).

**Test:** `tests/Feature/Jadwal/KalenderTest.php` (24 test: tanggal/jam, lintas bulan/tahun, filter tidak bocor lintas cabang, klik membuka detail yang benar dan 404 di luar scope, kegiatan batal tetap tampil, perubahan jadwal langsung terlihat, tidak ada jalur simpan selain `RescheduleKegiatan`) dan `tests/e2e/fase4-kalender.spec.ts` (4 skenario: tiga tampilan, filter, detail, isolasi Admin Cabang, jadwal ulang mentor, 360px).

### Tema merah (identitas visual) — 24 Nov 2026
Perubahan presentasi saja: tanpa perubahan logika bisnis, database, permission, policy, atau alur. Tanpa dependency baru.

- **Satu sumber token:** `app/Support/Theme/BrandPalette.php` (hex spesifikasi, skala `primary` dengan shade 600 = `#B91C1C`, skala `gray` = slate) dipakai kedua panel. `resources/css/tema.css` mencerminkan nilai yang sama sebagai CSS variable (`--brand-*`); test mengunci keduanya agar tidak bergeser. Warna merek tidak ditulis ulang di view atau kelas lain (dijaga test).
- **Override Filament terpusat** (`tema.css`, mode terang saja; mode gelap tetap bawaan Filament): sidebar putih dengan garis tepi, menu aktif berlatar soft red dengan bilah merah, topbar bersih, hover tabel halus, aksen merah tipis di kartu login.
- **Kalender:** Pelatihan Awal merah, Tindak Lanjut biru `#1E40AF` (hijau dihindari karena merah-hijau sulit dibedakan penderita buta warna), Dibatalkan abu-abu bercoret berlabel. Tombol toolbar putih, aktif merah penuh.
- **Status tidak dibuat merah.** Badge tanpa warna eksplisit sebelumnya mengikuti warna `primary`; kini diberi warna bermakna lewat method enum: `StatusKegiatan::color()` (abu/kuning/hijau/merah-hanya-untuk-Dibatalkan, pemetaan sama dengan halaman Jadwal), `Tahap::color()` (Awal merah, Tindak Lanjut biru, selaras kalender), `Jenjang::color()` abu, `PosisiTahap::color()` biru informatif. Badge status kegiatan di daftar kegiatan sekolah dan infolist sebelumnya tidak berwarna; kini berwarna sesuai status.
- **Kontras** dicek test (WCAG AA): putih di atas merah primer, merah di atas soft red, teks utama dan sekunder di atas latar dan permukaan, putih di atas tiga warna event.

**Temuan, tidak diubah:** (1) `danger` Filament tetap merah (bahaya/hapus/dibatalkan); karena `primary` kini juga merah, tombol destruktif dan tombol utama berdekatan hue. Pembeda: aksi destruktif umumnya berada di modal konfirmasi dan berlabel jelas. Bila mau dibedakan tegas, perlu keputusan desain. (2) Halaman mentor "Kegiatan Saya" memakai peta status sendiri (Sedang Berlangsung = biru) berbeda dari admin (kuning); dibiarkan karena sudah punya makna di UI mentor. (3) Dasbor dengan kartu statistik dan grafik belum ada (fase dasbor); palet siap dipakai lewat `primary` dan token `--brand-*`.

### Dasbor: klasemen kategori pelatihan (FR-RNK-01/03, FR-DSH-04) — 24 Nov 2026
Grafik batang horizontal "Klasemen Kategori Pelatihan" di dasbor panel admin dan mentor (kategori pelatihan yang paling banyak dipilih sekolah mitra, seluruh Jawa Tengah). Hanya membaca data; tidak ada perubahan skema, permission (`klasemen.view` sudah ALL untuk semua role), atau aturan bisnis.

- **Hitungan** (`app/Domain/Sekolah/Support/KlasemenKategori.php`): sekolah mitra unik per kategori (bukan jumlah sesi), hanya sekolah resmi mitra (`tanggal_mitra` terisi; calon mitra tidak dihitung), sekolah mitra yang diarsipkan tetap dihitung, kategori tanpa sekolah tampil 0, urut menurun, peringkat sama untuk jumlah sama (dense ranking). Selalu global, tidak mengikuti cabang atau penugasan (BR-RNK-03, AC-RNK-04/07).
- **Widget** `app/Filament/Widgets/KlasemenKategoriChart.php` (Chart.js bawaan Filament, tanpa dependency baru): batang horizontal, peringkat 1 merah tua dan lainnya merah merek, sumbu bilangan bulat, label berisi peringkat, nama (dibungkus), dan jumlah sehingga angka terbaca tanpa hover. Catatan kaki PRD "Satu sekolah dapat terhitung di lebih dari satu kategori." tampil di bawah judul. Didaftarkan di kedua panel.
- **Data demo:** `DemoSeeder` menambah tiga sekolah mitra (pelatihan awal selesai 120 hari lalu, di luar tampilan kalender) dengan kategori, dan satu kategori pada calon mitra untuk membuktikan ia tidak terhitung.

**Asumsi baru (perlu keputusan):**
- **K-DSH-01:** kategori nonaktif tetap muncul selama masih dipegang sekolah mitra; yang nonaktif dan kosong disembunyikan. PRD tidak mengatur kategori nonaktif.
- **K-DSH-02:** semua kategori ditampilkan (bukan hanya 6 teratas seperti FR-DSH-04) karena seed hanya 6 kategori. Bila kategori bertambah banyak, perlu batas tampilan atau tabel lengkap di halaman Klasemen.
- **K-DSH-03:** tabel peringkat dan filter periode (FR-RNK-04, P2) belum dibuat; yang diminta hanya grafik di dasbor.

**Tidak dikerjakan (bagian dasbor lain):** kartu KPI, grafik tahap sekolah, statistik sertifikat, perbandingan cabang, dan daftar kegiatan.

**Test:** `tests/Feature/Dashboard/KlasemenKategoriTest.php` (14 test: AC-RNK-01..07, BR-RNK-01..04, akses per role, struktur grafik) dan `tests/e2e/fase4-dashboard-klasemen.spec.ts` (3 skenario: grafik tergambar di canvas dengan data benar, Admin Cabang dan mentor melihat angka yang sama, 360px tanpa scroll horizontal).

### Dasbor Sekolah Mitra: tabel, bukan kartu (revisi UI, 24 Nov 2026)
Dasbor kedua panel kini `app/Filament/Pages/DashboardSekolahMitra.php` dengan urutan tetap: header, ringkasan statistik (`SekolahMitraStats`), klasemen kategori (`KlasemenKategoriChart`), daftar sekolah (`SekolahMitraTable`). Tampilan saja; tidak ada perubahan business logic, skema, atau permission. Widget `AccountWidget` dihapus dari dasbor (akun sudah ada di menu pengguna).

- **Tabel:** satu sekolah per baris, 11 kolom sesuai brief (Nama, Jenjang, Kab/Kota, Status program, Mentor PJ, Narahubung, Sertifikat, Status MOU, Progres TL, Update mentor, Aksi Detail). Pagination 10/25/50, pencarian nama, filter AND (kab/kota, jenjang, status program, mentor, MOU). Baris dan tombol Detail membuka halaman sekolah sesuai panel. Header menempel (sticky) di dalam kotak tabel setinggi maks 70vh; pada layar kecil tabel menggulir horizontal di dalam kotaknya sendiri, halaman tidak.
- **Scope:** `Sekolah::visibleTo(user)` yang sama dengan resource Sekolah (404/baris tak tampil di luar scope). Sekolah arsip disembunyikan; kolom info alamat/cabang tidak diulang karena ada di halaman detail.
- **Update mentor:** tanggal revisi laporan terbaru (`laporan_revisi`) dari seluruh kegiatan sekolah; "Belum ada" bila kosong.
- **Asumsi D-01:** "sekolah mitra" di tabel = semua sekolah dalam scope pengguna (mitra resmi dan calon mitra), dibedakan lewat kolom Status program; hitungan mitra resmi ada di kartu statistik. Perlu konfirmasi bila tabel hanya boleh memuat mitra resmi.
- **Asumsi D-02:** filter kategori pelatihan, cabang, sertifikat, dan arsip yang ada di daftar Sekolah belum dibawa ke dasbor; ada di menu Sekolah Mitra.

Test: `tests/Feature/Dashboard/DashboardSekolahMitraTest.php` (10) dan `tests/e2e/fase4-dashboard-sekolah.spec.ts` (3).


## Revisi UI — 28 Nov 2026

### Perubahan

1. **Link Registrasi, Presensi, Zoom di Kegiatan**
   - Migrasi baru: `2026_11_28_000001_add_links_to_kegiatan.php` — tambah kolom `tautan_pendaftaran`, `tautan_presensi`, `tautan_zoom` (nullable text) ke tabel `kegiatan`.
   - Domain actions diperbarui: `CreateJadwalAwal`, `CreateSesiTindakLanjut` menyimpan ketiga tautan; `UpdateKegiatanDetail` juga menerima dan memperbarui ketiganya.
   - Form `tambahAwal`, `tambahSesi`, dan `ubahDetail` di `JadwalActions` menampilkan input Link Registrasi, Link Presensi, Link Zoom.
   - Kolom tampilan (clickable) ditambahkan di `KegiatanRelationManager` dan `JadwalResource`.

2. **Penggantian Istilah 'Tindak Lanjut' → 'Pelatihan Sekolah Mantap'**
   - `Tahap::TindakLanjut->label()` diubah menjadi `'Pelatihan Sekolah Mantap'` di `app/Domain/Shared/Enums/Tahap.php`.
   - Label UI yang hardcoded ikut diperbarui: tab relation manager `KegiatanTlRelationManager`, tombol `tambahSesi`, kolom `Progres` di SekolahInfolist dan SekolahMitraTable, label sertifikat di SekolahsTable, label kolom sertifikat di Mentor panel.

3. **Jenjang disembunyikan**
   - Kolom jenjang di `SekolahsTable`, `SekolahMitraTable`, dan `SekolahResource` (panel mentor) dijadikan `toggleable(isToggledHiddenByDefault: true)` (tersembunyi secara default, bisa ditampilkan oleh user).
   - Di `SekolahInfolist` (detail), entri jenjang diubah menjadi `hidden()`.
   - Filter jenjang di `SekolahsTable` dan `SekolahMitraTable` diubah menjadi `hidden()` (data jenjang tetap ada di DB; filter masih bisa diaktifkan via kode jika diperlukan nanti).

**Asumsi baru:** R-02: Jenjang tetap disimpan dan divalidasi di domain (tidak dihapus dari DB); hanya disembunyikan dari UI atas permintaan produk. Dapat ditampilkan kembali kapan saja.

## Alur jadwal dan pembagian peran — 28 Nov 2026

Keputusan pemilik produk. Menggantikan PRD v1.3 pada butir: matriks bagian 9 (buat, ubah, hapus jadwal), PD-04, BR-ACT-12, FR-JTL-01, serta kewajiban mentor penanggung jawab untuk Pelatihan Awal (PRD 13.4). PRD belum direvisi.

### Keputusan

1. **Jadwal resmi hanya oleh Admin Pusat** (dan Superadmin): `awal.create`, `tl.create`, `kegiatan.reschedule`, `kegiatan.delete`. Admin Cabang dan mentor hanya melihat. Mentor tetap melaporkan status kegiatan.
2. **Pelatihan Awal tetap per sekolah** tanpa wajib penugasan mentor. `kegiatan.mentor_pelaksana_id` boleh kosong hanya untuk tahap awal (constraint database). Jika sekolah sudah punya penanggung jawab, ia tetap menjadi pelaksana default.
3. Pelaporan keinginan sekolah oleh mentor memakai program Sekolah Mantap (bagian berikut). Rancangan awal tabel `usulan_jadwal` dihapus sebelum di-commit.
4. **BR-TL-05 tetap berlaku**: program dan sesi tindak lanjut hanya setelah Pelatihan Awal Selesai.
5. Notifikasi perubahan jadwal dikirim ke mentor pelaksana dan Admin Cabang sekolah.

### Asumsi baru

- Pelatihan Awal tanpa mentor pelaksana tidak bisa dilaporkan statusnya sampai ada pelaksana atau penanggung jawab (aksi ubah status Admin Pusat, PD-05, belum dibuat).

### Perbaikan terkait

- Tautan navigasi panel (Registrasi, Presensi, Zoom) dibaca saat render, bukan saat boot; sebelumnya aplikasi gagal boot pada database yang belum dimigrasi.

### Verifikasi

PHPStan dan Pint lulus. Pest dan Playwright **belum dijalankan** (Docker tidak tersedia di WSL saat pengerjaan).

## Program Sekolah Mantap bertahap — 28 Nov 2026

Keputusan pemilik produk untuk Pelatihan Tindak Lanjut. Menggantikan PRD v1.3 pada butir BR-ACT-10 dan AC-JTL-09 (khusus tindak lanjut) serta cara membuat sesi tindak lanjut (FR-JTL-01). Pelatihan Awal tidak berubah. PRD belum direvisi.

### Keputusan

1. **Data awal terpisah dari jadwal**: Admin Pusat membuat program (sekolah, kelas, mentor; narahubung opsional) tanpa tanggal atau tautan.
2. **Status**: Menunggu Koordinasi, Koordinasi, Menunggu Penjadwalan, Terjadwal, Berlangsung, Selesai.
3. **Koordinasi**: mentor yang ditugaskan memperbarui narahubung program dan mengirim hasil koordinasi (kesediaan, hari/tanggal, waktu, jumlah sesi, kebutuhan teknis).
4. **Jadwal resmi**: Admin Pusat menetapkan jumlah sesi dan sesi (baris `kegiatan` dengan `program_id`). Sesi boleh ditambah bertahap. Lokasi dan semua tautan opsional.
5. **Progres**: log `program_mantap_log` append-only (trigger database). Status program mengikuti status sesi; Selesai bila sesi selesai mencapai jumlah sesi dan tidak ada sesi terbuka.
6. Mentor hanya melihat dan mengelola program yang ditugaskan; Admin Pusat dan Superadmin mengelola semua. Ability baru: `program_mantap.view`, `.manage`, `.coordinate`.
7. Dasbor Admin menampilkan jumlah program per status.

### Asumsi baru (perlu dikonfirmasi)

- Admin Cabang tidak memiliki akses ke program (kewenangan paling sedikit); jadwal sesi tetap terlihat seperti sebelumnya.
- Kelas pelatihan memakai master Kategori Pelatihan. Membuat program tidak otomatis menambah kategori sekolah (klasemen tidak berubah).
- Satu program belum selesai per sekolah dan kelas.
- Narahubung program terpisah dari narahubung sekolah; data sekolah tetap lewat usulan perubahan (BR-SCH-11). Jika kosong, narahubung utama sekolah ditampilkan.
- Program tidak mensyaratkan mentor penanggung jawab sekolah. Catatan, status, dan tautan sesi program hanya untuk mentor program dan mentor pelaksana, bukan penanggung jawab sekolah.
- Hasil koordinasi boleh diperbaiki sampai jadwal resmi ditetapkan.
- Sesi tindak lanjut lama (tanpa program) tetap berlaku dan tidak dimigrasikan ke program.

### Belum tercakup

- "Selesai Program" tingkat sekolah dan sertifikat tindak lanjut masih bergantung pada penanda sesi terakhir (BR-TL-06), yang belum punya aksi di UI. Status Selesai pada program tidak mengubahnya.
- Belum ada pembatalan atau penghapusan program.

### Database

Migrasi `2026_11_28_000003_create_program_mantap_tables.php`. `php artisan migrate` cukup; database dev yang sempat menjalankan migrasi `usulan_jadwal` masih menyimpan tabel sisa yang tidak dipakai (hilang dengan `migrate:fresh --seed`).

### Verifikasi

PHPStan, Pint, dan `npm run build` lulus. Pest dan Playwright **belum dijalankan** (Docker tidak tersedia di WSL), termasuk `tests/Feature/Program/ProgramMantapTest.php`.

## Ganti password awal tidak wajib — 28 Nov 2026

Keputusan pemilik produk; mengubah usulan TD-09 pada butir "wajib ganti password saat login pertama".

- Middleware `RequirePasswordChange` dihapus; pengguna baru dan hasil reset langsung dapat memakai aplikasi. Ganti password tetap tersedia di menu Profil (FR-AUTH-03).
- Kolom `wajib_ganti_password` dipertahankan tanpa penegakan (penanda masih memakai password awal), sehingga tidak perlu migrasi.
- Risiko: password awal atau sementara yang diketahui Superadmin dapat tetap dipakai.

## Status Pelatihan Awal otomatis — 30 Nov 2026

Keputusan pemilik produk. Mengubah BR-ACT-04 khusus Pelatihan Awal. PRD belum direvisi.

- Status mengikuti jadwal: Sedang Berlangsung selama jam pelatihan, Selesai setelah jam selesai (`PerbaruiStatusAwalOtomatis`, perintah `kegiatan:status-awal`, tiap menit).
- Mentor tidak lagi melaporkan status Pelatihan Awal (`KegiatanPolicy::report`); mentor hanya melaporkan sesi Sekolah Mantap.
- Admin Pusat mengoreksi atau membatalkan lewat `AdminChangeStatus` (aksi "Ubah Status" di menu Jadwal dan detail sekolah).
- Matriks `AccessConfig` tidak diubah (`kegiatan.admin_status` tetap Admin Pusat saja).
- Production memerlukan cron `php artisan schedule:run` tiap menit; belum dipasang.

### Asumsi baru

- Perubahan otomatis hanya dicatat di `audit_log` (tanpa pengguna), tanpa revisi laporan.
- Status yang ditetapkan Admin Pusat tidak ditimpa sampai jadwal diubah lagi.
- Pelatihan yang diundur tetapi terlanjur Selesai: Admin Pusat mengembalikan statusnya, lalu menjadwal ulang. Ditolak bila sertifikat sudah tersedia atau sesi Sekolah Mantap sudah ada.
- Pada jalan pertama, semua Pelatihan Awal lampau yang masih terbuka menjadi Selesai.
- Catatan koreksi boleh kosong hanya untuk status Selesai; status lain wajib beralasan.
- Koreksi status sesi Sekolah Mantap oleh Admin Pusat (PD-05) tetap belum dibuat.

### Verifikasi

Pest dan Playwright **belum dijalankan** (Docker tidak tersedia di WSL).

## Empat panel per role — 30 Nov 2026

Permintaan pemilik produk. Merevisi TD-12 (sebelumnya dua panel: `/admin` untuk SA, AP, AC dan `/mentor`).

| Panel | Path | Role | Isi |
|---|---|---|---|
| Superadmin | `/superadmin` | SA | Dasbor, Sekolah, Jadwal, Kalender, Program Sekolah Mantap, Usulan Narahubung, Pengguna, Audit Log, Data Master, Pengaturan |
| Admin Pusat | `/pusat` (default) | AP | Dasbor, Sekolah, Jadwal, Kalender, Program Sekolah Mantap, Usulan Narahubung, Pengguna (akun Admin Cabang) |
| Admin Cabang | `/cabang` | AC | Dasbor, Sekolah, Jadwal, Kalender, Usulan Narahubung (semua dibatasi cabang sendiri) |
| Mentor | `/mentor` | M | Tidak berubah |

- Satu aplikasi, satu tabel `users`, satu guard, satu login. Tidak ada tabel, model, atau resource baru/duplikat: ketiga panel admin mendaftarkan kelas yang sama dari `app/Filament/Admin` secara eksplisit (`*PanelProvider::RESOURCES`/`PAGES`); konfigurasi bersama di `BasePanelProvider`.
- `User::canAccessPanel()`: hanya panel role sendiri (`Role::panelId()`), akun nonaktif tidak ke panel mana pun. Panel lain = 403; halaman yang tidak didaftarkan di panel sendiri = 404.
- Pembatasan data tetap di backend (Policy + `ScopeResolver` + query ber-scope), tidak bergantung pada panel.
- Login dari halaman login panel mana pun mengarahkan akun aktif ke panelnya sendiri (`PanelLoginResponse`).
- `/` dan `/login` mengarah ke panel role (tamu ke `/pusat/login`). Tautan lama `/admin/...` dialihkan ke path yang sama di panel pengguna, sehingga bookmark tetap jalan. Notifikasi database tidak menyimpan URL, jadi tidak ada data yang perlu dimigrasi.
- Tema ketiga panel admin tetap `resources/css/filament/admin/theme.css`.

### Konflik dengan matriks `AccessConfig` (sudah diputuskan, lihat "Keputusan hak akses — 30 Nov 2026")

Permintaan menyebut hak yang berbeda dari matriks yang sudah disetujui. Sesuai aturan proyek, matriks tidak diubah; panel memakai matriks saat ini:

1. Superadmin "akses penuh": matriks menolak SA untuk lapor kegiatan, ubah status admin, tetapkan/buka sesi terakhir, kelola link sertifikat, putuskan usulan narahubung, buat TL setelah sesi terakhir.
2. Admin Pusat "mengelola data admin cabang": `users.manage` hanya SA.
3. Mentor "tidak boleh mengakses sekolah yang bukan tanggung jawabnya": asumsi A-01 (`access.mentor_can_view_all_schools = true`) membolehkan mentor membaca semua sekolah (read-only). Bisa dimatikan lewat config tanpa ubah kode.
4. Admin Cabang "tidak boleh mengakses data cabang lain": `dashboard.branch_compare` = `all` untuk AC (agregat perbandingan cabang di klasemen).
5. Audit log untuk Superadmin: `audit.view` ada di matriks, tetapi halaman audit belum dibuat.

### Verifikasi

PHPStan dan Pint lulus. Pest dan Playwright **belum dijalankan** (Docker tidak tersedia di WSL). Test akses lintas panel baru di `tests/Feature/Spike/SP02PanelAccessTest.php`.

## Keputusan hak akses — 30 Nov 2026

Keputusan pemilik produk atas konflik di bagian "Empat panel per role". Mengubah matriks `AccessConfig` (TD-08) dan PRD bagian 9; PRD belum direvisi. Tidak ada perubahan struktur database.

### 1. Superadmin akses penuh

- Semua ability di `AccessConfig` bernilai `all` untuk Superadmin (sebelumnya `none` untuk `sekolah.transfer`, `narahubung.propose`, `narahubung.decide`, `kontak_awal.record`, `program_mantap.coordinate`, `tl.create_after_last`, `kegiatan.report`, `kegiatan.admin_status`, `rangkaian.set_last`, `rangkaian.reopen`, `sertifikat.manage_link`). Dijaga oleh test yang memeriksa setiap ability.
- Fitur yang sebelumnya tidak terlihat oleh Superadmin dan kini muncul karena Policy mengizinkan: Usulan Narahubung (didaftarkan di panel `/superadmin`), "Ubah Status" Pelatihan Awal, "Laporkan Status" sesi Sekolah Mantap (aksi baru `JadwalActions::laporSesi`, di menu Jadwal dan detail sekolah), "Lapor Koordinasi" dan "Catat Aktivitas" di halaman detail program.
- `laporan_revisi.peran_penulis` dibatasi constraint (`mentor`/`admin_pusat`) dan tidak diubah: kolom ini mencatat **jalur** (laporan lapangan vs koreksi admin), bukan role. Laporan Superadmin memakai jalur `mentor`, koreksinya jalur `admin_pusat`; penulis asli tetap di `ditulis_oleh` dan `audit_log.role_saat_aksi`.
- Usul narahubung dan pencatatan kontak awal tidak diberi halaman baru untuk Superadmin: Superadmin sudah dapat mengelola narahubung langsung, dan `kontak_awal.record`, `sekolah.transfer`, `rangkaian.*`, `sertifikat.manage_link` memang belum punya fitur.

### 2. Admin Pusat mengelola akun Admin Cabang

- Scope baru `akun_cabang` untuk `users.manage` dan `roles.assign` Admin Pusat. Logika di `App\Domain\Pengguna\Support\AccountScope` (dipakai `UserPolicy`, query `UserResource`, validasi role di `CreateUser`/`UpdateUser`).
- Admin Pusat hanya melihat dan mengelola akun ber-role Admin Cabang (buat, ubah, pindah cabang, reset password, nonaktif/aktifkan). Akun Superadmin, Admin Pusat lain, dan Mentor tidak tampil di daftar (query ber-scope) dan ditolak di domain action (403). Role yang boleh diberikan hanya Admin Cabang (422 untuk role lain, termasuk promosi).
- Menu Pengguna ditambahkan ke panel `/pusat`.
- Asumsi (paling sedikit kewenangan): Admin Pusat **tidak** mengelola akun Mentor maupun Admin Pusat lain, karena keputusan hanya menyebut Admin Cabang.

### 3. Mentor: baca semua, tulis hanya yang ditugaskan (dikoreksi pada hari yang sama)

Versi pertama keputusan ini (mentor hanya melihat sekolah yang ditugaskan) dikoreksi pemilik produk. Yang berlaku:

- **Baca (`all`)**: `sekolah.view`, `kegiatan.view` (termasuk jadwal mentor lain), `sertifikat.view_status`, `dashboard.view`, `klasemen.view`. Menggantikan asumsi A-01 (config `access.mentor_can_view_all_schools` dihapus, tidak lagi bisa diatur) dan scope `coordination` (PRD R-01).
- **Baca terbatas (`assigned`/`none`)**: catatan laporan, tautan pertemuan, dan detail sertifikat (`laporan.view_detail`), tautan sertifikat (`sertifikat.open_link`), program Sekolah Mantap (`program_mantap.view`), perbandingan cabang (`dashboard.branch_compare`, `none`). Tidak diubah karena keputusan tidak menyebutnya; perlu konfirmasi bila mentor juga harus melihat catatan/tautan mentor lain.
- **Tulis**: setiap ability tulis mentor bernilai `assigned` atau `none` (dijaga test). Laporan, usulan narahubung, koordinasi dan aktivitas program hanya untuk penugasannya; jadwal tidak bisa diubah mentor.
- Ditegakkan di backend: semua domain action memanggil `Gate::authorize` dengan ability tulis (tidak ada yang memakai `view`); panel mentor tidak punya relation manager atau halaman edit.

### 4. Halaman Audit Log

- `AuditLogResource` (`/superadmin/audit-log`), hanya di panel Superadmin, dengan `AuditLogPolicy` (`audit.view`).
- Kolom: waktu, pengguna (atau "Sistem"), role saat aksi, jenis aktivitas, data (entitas #id), IP. Filter: aktivitas, pengguna, role, data, rentang tanggal. Detail menampilkan perangkat dan tabel perubahan per kolom (sebelum/sesudah) bila tercatat.
- Hanya baca: tidak ada aksi buat/ubah/hapus (tabel tetap append-only di database).

### Catatan lain

- `PermissionMatrixTest` di commit `34af318` mengharapkan `PJ` (mentor penanggung jawab sekolah) untuk `program_mantap.view/coordinate` Mentor, padahal `AccessConfig` sudah `assigned` sejak commit yang sama; test itu tidak pernah lulus. Ekspektasi diubah ke `T` karena aturan bisnisnya memang mentor program: keputusan 28 Nov 2026 butir 6 ("Mentor hanya melihat dan mengelola program yang ditugaskan") dan asumsinya ("Program tidak mensyaratkan mentor penanggung jawab sekolah"). `ScopeResolver::allowsProgram` juga hanya mengenal `all`/`assigned` (mentor program).
- Menu panel kini: `/superadmin` + Usulan Narahubung + Audit Log; `/pusat` + Pengguna.

### Verifikasi

PHPStan dan Pint lulus. Pest dan Playwright **belum dijalankan** (Docker tidak tersedia di WSL).

## Review akhir multi-panel dan hak akses — 30 Nov 2026

### Backlog: permission ada, fitur belum ada

Permission berikut sudah ada di `AccessConfig`, tetapi tidak ada kode yang memakainya. Fiturnya **belum dibuat** dan tidak boleh dianggap selesai:

| Ability | Fitur yang belum ada | Catatan |
|---|---|---|
| `sekolah.transfer` | Transfer sekolah antarcabang | Koreksi cabang (`sekolah.correct_cabang`) sudah ada, khusus sekolah tanpa kegiatan |
| `kontak_awal.record` | Pencatatan kontak awal oleh mentor | |
| `rangkaian.set_last`, `rangkaian.reopen` | Menetapkan dan membuka kembali sesi terakhir | Kolom `is_sesi_terakhir` sudah dipakai `CreateSesiTindakLanjut` dan `ProgressRecalculator`, tetapi belum ada UI/action untuk mengisinya |
| `sertifikat.manage_link` | Pengelolaan link sertifikat | Tidak ada action yang membuat/mengubah baris `sertifikat`; link hanya ditampilkan |
| `kegiatan.delete` | Hapus jadwal | `KegiatanPolicy::delete` selalu `false` |
| `dashboard.branch_compare` | Perbandingan statistik antarcabang | Klasemen (`klasemen.view`) sudah ada |
| `sertifikat.view_status`, `dashboard.view` | Tidak dipakai langsung | Status sertifikat dan dasbor saat ini mengikuti `sekolah.view` |

### Temuan (bawaan, sesuai aturan bisnis)

- `DuplicateSekolahGuard::similarNames` menampilkan nama sekolah mirip dari semua cabang saat Admin Cabang mendaftarkan sekolah (AC-SCH-03, BR-SCH-03). Hanya nama, sesuai desain.
- **Diperbaiki (bocor, bawaan sejak sebelum multi-panel):** tab "Progres & Catatan" dibuka per sekolah, lalu menampilkan catatan **semua** kegiatan sekolah itu. Mentor yang menjadi pelaksana satu sesi dapat membaca catatan sesi mentor lain dan sesi program milik mentor program lain. Kini setiap catatan disaring dengan `KegiatanPolicy::viewDetail` per kegiatan (`SekolahInfolist`). Test regresi: `SP03ScopeLeakTest` "R-01 ...".
- **Terbuka (risiko rendah, belum diubah):** validasi email unik di `AccountRules` memeriksa semua akun, sehingga Admin Pusat dapat mengetahui bahwa suatu email sudah dipakai akun di luar wewenangnya (pesan "Email sudah dipakai akun lain").
- **Terbuka (risiko rendah, bawaan):** filter Mentor di kalender (`KalenderJadwalWidget::mentorOptions`) menampilkan nama semua mentor aktif kepada Admin Cabang. Data kegiatan tetap dibatasi cabang.
- **Perlu keputusan:** dengan mentor membaca semua sekolah, nama dan nomor WhatsApp narahubung serta riwayat narahubung semua sekolah juga terlihat oleh semua mentor.

### Verifikasi

PHPStan, Pint, dan `php -l` lulus. Pemeriksaan tanpa database (boot aplikasi: matriks vs `PermissionMatrixTest`, akses panel 4x4 dan akun nonaktif, daftar resource per panel, policy akun dan audit, diff audit, daftar route) lulus 301/301. Pest dan Playwright **belum dijalankan**: Docker tidak tersedia di WSL (`docker` tidak ditemukan; Docker Desktop terpasang di Windows tetapi integrasi WSL tidak aktif).


## Ganti panel dari menu profil — 30 Nov 2026

Keputusan pemilik produk: Superadmin (akses penuh) boleh membuka keempat panel dan berpindah lewat dropdown profil. Role lain tetap satu panel; menu ganti panel tidak tampil bagi mereka.

- `User::canAccessPanel`: Superadmin aktif ke semua panel; role lain hanya panelnya. `BasePanelProvider::panelSwitchItems` menambah "Panel Superadmin/Admin Pusat/Admin Cabang/Mentor" di menu pengguna, hanya untuk panel yang boleh dibuka.
- Di `/cabang` Superadmin melihat semua cabang (scope `all`), bukan satu cabang. Di `/mentor` Superadmin membuka Sekolah, Program, dan Kalender; "Kegiatan Saya" tetap khusus mentor.
- Login Superadmin dari halaman login panel lain tetap di panel itu; role lain tetap diarahkan ke panelnya.
- Verifikasi: PHPStan dan Pint lulus; Pest belum dijalankan (Docker tidak tersedia di WSL).

## Pelatihan Awal di "Kegiatan Saya" mentor — 1 Des 2026

Halaman mentor "Kegiatan Saya" hanya memuat kegiatan yang ditugaskan, sehingga Pelatihan Awal (yang boleh tanpa mentor pelaksana) tidak tampil. Sesuai keputusan mentor membaca semua jadwal, ditambah bagian baca-saja **Pelatihan Awal**: Pelatihan Awal mendatang semua sekolah aktif (scope `kegiatan.view`), dengan cabang. Tanpa tombol lapor (status diatur Admin Pusat). Lokasi dan tautan hanya tampil bila `viewDetail` mengizinkan; ini juga kini dicek eksplisit untuk semua kartu. Test: `SP03ScopeLeakTest` "R-01 mentor work page lists upcoming initial trainings ...". Pest belum dijalankan (Docker tidak tersedia di WSL).
- **Revisi 1 Des 2026 (keputusan pemilik produk):** Pelatihan Awal adalah satu pelatihan bersama untuk semua kelas, jadi semua mentor perlu mengetahuinya. Bagian "Pelatihan Awal" kini memuat Pelatihan Awal yang masih terbuka (berapa pun tanggalnya) dan 30 hari terakhir, termasuk milik mentor sendiri. "Hari Ini & Mendatang" tidak lagi memuat Pelatihan Awal. Lokasi dan tautan Pelatihan Awal terlihat oleh semua yang boleh melihat kegiatannya (policy baru `KegiatanPolicy::viewLokasi`, dipakai di Kegiatan Saya, kalender, dan Jadwal). Catatan laporan tetap mengikuti `viewDetail`. Sesi Sekolah Mantap mentor lain tetap tanpa tautan.
- **Revisi 1 Des 2026 (tampilan):** daftar Pelatihan Awal dipindah ke halaman mentor sendiri **"Pelatihan Awal"** (`/mentor/pelatihan-awal`, `App\Filament\Mentor\Pages\PelatihanAwal`), karena mencampur info semua sekolah dengan tugas mentor di "Kegiatan Saya" membingungkan. Halaman baca-saja: tab Mendatang (status terbuka, termasuk yang lewat tanggal dan "Menunggu status") dan Selesai (selesai/dibatalkan), dikelompokkan per tanggal, badge "Anda pelaksana", tanpa tombol. "Kegiatan Saya" kembali hanya berisi tugas mentor ditambah pengingat "N Pelatihan Awal dalam 7 hari ke depan → Lihat". Superadmin dapat membuka halaman ini. Test: `SP03ScopeLeakTest` (dua test R-01), `SP02PanelAccessTest`, e2e `sp04-mentor-mobile.spec.ts`.
- **Revisi 1 Des 2026 (tugas):** pemilik produk menetapkan **semua mentor aktif bertugas di setiap Pelatihan Awal** (Pelatihan Awal membuka semua kelas); status tetap diatur Admin Pusat. "Kegiatan Saya" kini memuat Pelatihan Awal semua sekolah di "Hari Ini & Mendatang" dan "Riwayat Terakhir" sebagai tugas baca-saja (keterangan "status diatur Admin Pusat", tanpa tombol lapor; `KegiatanPolicy::report` tetap menolak tahap awal). Pengingat 7 hari dihapus. Halaman "Pelatihan Awal" tetap ada sebagai ikhtisar lengkap (termasuk yang menunggu status dan arsip selesai). Hak tulis tidak berubah.

## Pengelolaan Sertifikat — 1 Des 2026

Keputusan pemilik produk. Memindahkan penyerahan rekap presensi dari WhatsApp ke sistem dan melengkapi backlog `sertifikat.manage_link` (lihat "Review akhir multi-panel"). Mengubah BR-CRT-03, AC-CRT-01 (yang mengelola link), FR-CRT-01 (unit sertifikat), dan matriks `AccessConfig`. PRD belum direvisi.

### Keputusan

1. **Unit sertifikat**: satu Pelatihan Awal per sekolah (Sertifikat Beasiswa dan Sertifikat Pelatihan) dan satu per Program Sekolah Mantap yang **selesai** (Sertifikat Pelatihan). Sesi individual tidak punya sertifikat. Baris muncul setelah pelatihan selesai. **Klarifikasi 2 Des 2026:** setiap baris punya satu file rekap presensi dan **satu link SPS**; SPS Pelatihan Awal sudah memuat kedua jenis sertifikat, jadi tidak ada kolom link kedua.
2. **Tahapan**: Menunggu Rekap Presensi → Rekap Presensi Tersedia (otomatis saat unggahan pertama) → Sertifikat Sedang Diproses → Sertifikat Tersedia (keduanya oleh Admin Sertifikat). "Tersedia" mensyaratkan link SPS sudah diinput.
3. **Role baru Admin Sertifikat** (`admin_sertifikat`) dengan panel `/sertifikat` yang hanya berisi Pengelolaan Sertifikat (tanpa dasbor; `/sertifikat` mengalihkan ke daftar). Akun dibuat Superadmin lewat menu Pengguna. Tidak ada role "Admin Rekap Presensi".
4. **Hak akses** (ability baru di `AccessConfig`):

| Ability | SA | AP | AC | M | Admin Sertifikat |
|---|---|---|---|---|---|
| `sertifikat.kelola` (lihat daftar/detail) | A | A | - | - | A |
| `sertifikat.rekap_upload` (unggah/ganti rekap) | A | - | - | - | - |
| `sertifikat.rekap_download` | A | A | - | - | A |
| `sertifikat.update_status` | - | - | - | - | A |
| `sertifikat.manage_link` (sebelumnya SA/AP, belum dipakai) | - | - | - | - | A |
| `sertifikat.riwayat` (riwayat + versi rekap lama) | A | - | - | - | A |
| `sertifikat.open_link` | A | A | C | T | A |

5. Menu **Pengelolaan Sertifikat** di `/superadmin`, `/pusat`, `/sertifikat` (resource yang sama `App\Filament\Admin\Resources\Sertifikats`). Daftar: No., Nama Sekolah, Kelas Pelatihan, Tanggal Pelaksanaan, Mentor, Status Rekap, Status Sertifikat, Aksi; cari nama sekolah; filter kelas, status rekap, status sertifikat; urut tanggal; pagination; 5 kartu ringkasan. Detail: Informasi Pelatihan (baca-saja, dari jadwal/program), Rekap Presensi, Proses Sertifikat, Link SPS, Riwayat Aktivitas.
6. **Notifikasi** (database, dengan tautan ke detail di panel penerima): rekap diunggah/diganti → Admin Sertifikat; mulai diproses → SA + AP; Sertifikat Tersedia → SA + AP; link diganti setelah Tersedia → SA + AP. Pelaku tidak menerima notifikasinya sendiri.

### Database

Migrasi `2026_12_01_000001_add_pengelolaan_to_sertifikat.php` (cukup `php artisan migrate`):

- `sertifikat`: + `program_id` (nullable, FK `program_mantap`), `status_proses`. Link SPS memakai kolom `link` yang sudah ada (pembuat/waktu di `diinput_oleh/_at`), satu per baris.
- Unique `(sekolah_id, tahap)` diganti indeks parsial: satu Awal per sekolah, satu rangkaian TL lama (tanpa program) per sekolah, satu per program. Check: `program_id` hanya untuk tahap TL, status hanya 4 nilai (check URL `link` yang lama tetap berlaku).
- Data lama dipertahankan: baris yang sudah punya link menjadi `tersedia`, lainnya `menunggu_rekap`. Program yang sudah Selesai mendapat baris sertifikat (acuan = sesi terakhir yang tidak dibatalkan).
- Tabel baru append-only (trigger `history_append_only`): `sertifikat_rekap` (versi file rekap: yang berlaku hanya versi terbaru, file lama yang diganti tetap di disk privat `local/rekap-presensi` untuk audit) dan `sertifikat_riwayat` (unggah, ganti file, status, input/ganti link; pengguna dan waktu). Semua aksi juga dicatat di `audit_log`.
- `down()` menghapus baris sertifikat program sebelum mengembalikan unique lama.
- Migrasi `2026_12_02_000001_add_admin_sertifikat_role.php`: check `users_role_check` (dari `2026_11_22_000001`) ditambah `admin_sertifikat`; sempat terlewat sehingga `AkunSeeder` gagal (laporan pengguna 2 Des 2026). Migrasi ini juga membuang kolom `link_beasiswa*` dan `sertifikat_riwayat.jenis` bila database sempat menjalankan draf awal migrasi 1 Des.

### Perubahan pada alur yang ada (minimal, karena terkait langsung)

- `ProgramProgress::hitungStatus`: program yang menjadi Selesai memanggil `SertifikatRegistry::untukProgram` (membuat/menyesuaikan baris; tidak membuat jadwal/program).
- `ProgressRecalculator`: baris sertifikat rangkaian TL lama dicari dengan `program_id IS NULL` agar tidak tertukar dengan baris program.
- `Sertifikat::isTersedia()` kini berarti `status_proses = tersedia` (sebelumnya: link terisi). Dipakai `Sekolah::statusSertifikat` (PRD 15.4), BR-AWL-04 di `ReportKegiatan`, dan filter sertifikat di daftar Sekolah. Status tahap TL sekolah = Tersedia bila **semua** baris TL tersedia.

### Konflik dengan keputusan sebelumnya (perlu konfirmasi)

- **Superadmin tidak lagi `all` tanpa kecuali**: permintaan hanya memberi SA hak unggah/ganti/unduh rekap dan melihat status/link. Diterapkan kewenangan paling sedikit: SA `none` untuk `sertifikat.update_status` dan `sertifikat.manage_link`. Test "superadmin all" diberi pengecualian eksplisit. Jika SA harus tetap bisa mengubah status/link (misalnya sebagai cadangan), cukup ubah dua baris matriks.
- **Admin Pusat** kehilangan pengelolaan link (BR-CRT-03 lama); kini pemantauan saja.

### Asumsi baru

- Admin Pusat tidak melihat riwayat aktivitas maupun versi rekap lama (permintaan hanya menyebut SA dan Admin Sertifikat); nama pengunggah dan waktu unggah terkini tetap terlihat.
- Link SPS hanya bisa diinput saat status Sedang Diproses atau Tersedia; link tidak bisa dikosongkan, hanya diganti.
- Admin Sertifikat boleh memundurkan status (mis. Tersedia → Sedang Diproses); tanggal terbit dikosongkan. "Menunggu Rekap Presensi" tidak bisa dipilih manual.
- Mentor Pelatihan Awal: mentor pelaksana bila ada, selain itu "Semua mentor" (keputusan 1 Des 2026).
- Ukuran maksimal file rekap 20 MB. Admin Cabang dan Mentor tidak diberi akses menu ini.
- Kartu sertifikat di detail Sekolah, untuk sekolah dengan banyak program, hanya menampilkan satu link TL (tidak diubah).

### Verifikasi

- Lulus: `php -l`, Pint, PHPStan (0 error), `php artisan view:cache` (Blade terkompilasi), `route:list`, `npm run build`, dan pemeriksaan tanpa database (boot aplikasi: policy 6 role × 9 ability, akses 6 akun × 5 panel, resource per panel, helper model) 103/103.
- **Pest dan Playwright belum dijalankan**: Docker tidak tersedia di WSL dan PHP host tidak punya `pdo_pgsql`. Test baru `tests/Feature/Sertifikat/PengelolaanSertifikatTest.php`; test yang diperbarui `PermissionMatrixTest` dan `SP02PanelAccessTest` (5 × 5 panel). Migrasi juga belum dijalankan pada PostgreSQL.

### Pengelolaan Sertifikat — alur status otomatis (keputusan pemilik produk 2 Des 2026)

- Status tidak lagi dipilih manual; tombol "Ubah Status" dan `UbahStatusSertifikat` dihapus.
  - Unggah rekap pertama (Superadmin): Menunggu Rekap Presensi → Rekap Presensi Tersedia.
  - Unduhan pertama versi terkini oleh Admin Sertifikat: → Sertifikat Sedang Diproses. Terjadi di endpoint `rekap-presensi.download` (`UnduhRekapPresensi`) setelah otorisasi dan file ditemukan; ditolak/404 tidak mengubah apa pun. Row lock mencegah transisi ganda.
  - Simpan link SPS (Admin Sertifikat): → Sertifikat Tersedia; `tanggal_terbit` diisi saat link pertama, tidak berubah saat link diganti.
- Setiap unduhan (semua role) dicatat di riwayat (`rekap_unduh`, migrasi `2026_12_02_000002`) dan `audit_log` (`sertifikat.rekap_unduh`). Unduhan SA/AP, unduhan ulang, dan unduhan versi lama tidak mengubah status.
- Hak akses tidak berubah: `sertifikat.update_status` kini berarti "unduhan pertamanya memulai proses".
- Rekap diganti setelah proses dimulai: status dan riwayat tetap; entri penggantian diberi catatan "perlu ditinjau", badge "Diganti, perlu ditinjau" tampil sampai Admin Sertifikat mengunduh versi baru; notifikasi Admin Sertifikat menyebut perlu ditinjau.
- Riwayat ditampilkan kronologis (lama → baru), dengan role pelaku.
- Asumsi: transisi otomatis tercatat juga sebagai entri `status` (catatan "Otomatis: …"); unduhan dianggap berhasil saat respons file dibuat (tidak bisa memastikan file selesai diterima browser).

### Pengelolaan Sertifikat — Pelatihan Awal mengikuti jadwal (2 Des 2026)

- Daftar, detail, badge navigasi, dan statistik Pengelolaan Sertifikat hanya memuat pelatihan yang **saat ini** selesai menurut jadwal (`Sertifikat::batasiPelatihanSelesai`). Untuk Pelatihan Awal acuannya status jadwal, yang diisi otomatis oleh scheduler (`kegiatan:status-awal`) dari tanggal dan jam, atau ditetapkan Admin Pusat. Program mengikuti status program; rangkaian mengikuti `tl_selesai_at`.
- Pelatihan Awal yang dibalik dari Selesai (dibatalkan/dikoreksi sebelum sertifikat tersedia, BR-AWL-04) disembunyikan, tidak dihapus: rekap dan riwayatnya tetap, dan muncul kembali saat pelatihan awal selesai lagi. `kegiatan_acuan_id` ikut pindah ke jadwal Pelatihan Awal yang selesai terbaru.
- Catatan dev: di luar Docker scheduler tidak jalan sendiri; jalankan `php artisan schedule:work` (atau `php artisan kegiatan:status-awal` manual).

### Status Pelatihan Awal tanpa scheduler (2 Des 2026)

- Status jadwal Pelatihan Awal (Belum Dimulai → Sedang Berlangsung → Selesai) sudah otomatis lewat scheduler (`kegiatan:status-awal`). Ditambah cadangan `SinkronkanStatusPelatihanAwal` (middleware panel, persistent): maksimal sekali per menit (kunci cache), request ke panel menjalankan `PerbaruiStatusAwalOtomatis` sebelum halaman dirender. Gagal tidak memutus halaman (di-`report`). Scheduler tetap jalur utama di Docker/production.
- Zona waktu: `app.timezone` sudah `Asia/Jakarta` (WIB) sehingga status jadwal dihitung dengan jam WIB. Ditambah `'timezone' => 'Asia/Jakarta'` di koneksi `pgsql` agar kolom `timestamptz` (riwayat, audit, waktu unggah/unduh) tidak bergantung pada TimeZone server PostgreSQL (image Docker default UTC).

### Program Sekolah Mantap — Laporan dan Aktivitas (keputusan pemilik produk 2 Des 2026)

- Halaman detail program (admin dan mentor) disusun ulang:
  1. Header: nama sekolah; subjudul kelas · status.
  2. Informasi Program.
  3. Narahubung Sekolah, dengan tombol Perbarui Narahubung.
  4. Laporan dan Aktivitas: Hasil Koordinasi dan Riwayat Aktivitas.
  - Di bawahnya tetap ada Sesi resmi dan Riwayat program (catatan sistem, dilipat).
  - Tombol koordinasi, aktivitas, dan narahubung tidak lagi di header. Ketiganya adalah aksi halaman (`ProgramMantapDetailActions`) yang dirender di section masing-masing (`filament/program/aksi.blade.php`). Header admin tetap berisi Tetapkan Jadwal, Ubah, dan Kelola Sesi.
- Hasil koordinasi kini punya empat pilihan (`HasilKoordinasi`, kolom baru `program_mantap.hasil_koordinasi`, migrasi `2026_12_02_000003`; data lama dipetakan bersedia → bersedia, belum bersedia → belum_pasti).
  - `bersedia` tetap diturunkan dari hasil, jadi alur penjadwalan tidak berubah: hanya "bersedia" yang membawa program ke Menunggu Penjadwalan, hasil lain tetap di Koordinasi untuk ditindaklanjuti Admin Pusat.
  - Pelapor dan waktu diambil dari entri log koordinasi terakhir.
- Riwayat Aktivitas memakai `program_mantap_log` yang sudah ada (jenis aktivitas mentor, `AktivitasProgram::aktivitasMentor()`). Jenis baru: tidak berhasil menghubungi, kirim info WhatsApp, telepon, kunjungan, follow-up; "Catatan lain" berganti label menjadi "Aktivitas lainnya".
  - Ditampilkan kronologis (tanggal aktivitas, lalu urutan catat).
- **Perubahan aturan:** aktivitas tidak lagi mengubah status program. Sebelumnya "Berhasil menghubungi narahubung" memindahkan Menunggu Koordinasi → Koordinasi; sekarang status hanya berubah lewat Hasil Koordinasi.
- Form Catat Aktivitas di halaman hanya menawarkan aktivitas komunikasi. Laporan sesi (sesi berlangsung/selesai) dilakukan di Kegiatan Saya; backend `CatatAktivitasProgram` masih menerima jenis sesi demi kompatibilitas.
- Hak akses tidak berubah: mentor hanya program miliknya (404 untuk lainnya), Admin Pusat membaca semua tanpa tombol tulis, Superadmin sesuai kewenangan penuh.

### Jenis kegiatan disembunyikan (keputusan pemilik produk 2 Des 2026)

- Semua kegiatan berupa pelatihan, jadi field "Jenis kegiatan" dihapus dari form jadwal Pelatihan Awal, sesi tindak lanjut, Tetapkan Jadwal Program, dan Ubah Detail. Ini menyimpang dari PRD 473/487 (PD-19).
- `KegiatanRules::validate` mengisi `JenisKegiatan::bawaanId()` ("Pelatihan"; bila nonaktif, jenis aktif pertama) saat input kosong. Ubah Detail tidak mengubah jenis yang sudah tersimpan.
- Kolom `kegiatan.jenis_kegiatan_id`, master Jenis Kegiatan, dan menu masternya tetap ada; data lama tidak diubah. Field bisa dimunculkan lagi bila Pendampingan dipakai.

### Kegiatan Saya — redesign (2 Des 2026)

- Struktur baru halaman mentor:
  - **Perlu Tindakan:** sesi milik mentor yang tanggalnya lewat tetapi masih terbuka (tombol Perbarui Status), serta program milik mentor yang menunggu hasil koordinasi (tautan ke Program Saya). Saat kosong hanya satu baris teks.
  - **Agenda Hari Ini & Mendatang:** satu entri per program (sesi dikelompokkan lewat `kegiatan.program_id`; sesi tindak lanjut lama tanpa program dikelompokkan per `sekolah_id`). Entri berisi progres sesi selesai/total (status tiap sesi; total = `jumlah_sesi` program), rentang tanggal, sesi berikutnya (sesi terbuka pertama mulai hari ini), dan daftar seluruh sesi yang dapat dibuka-tutup (metode, lokasi/tautan bila diizinkan, status, Perbarui Status bila policy `report` mengizinkan). Pelatihan Awal tetap entri sendiri, read-only ("status diatur Admin Pusat").
  - **Riwayat Kegiatan:** daftar ringkas program yang seluruh sesinya selesai dan Pelatihan Awal selesai/dibatalkan (maksimal 10), dengan tautan Detail ke Program Saya atau halaman sekolah.
- Query, permission (`kegiatan.report` assigned, `program_mantap.coordinate`), dan aksi `ReportKegiatan` tidak berubah.
- E2E SP-04 disesuaikan dengan heading dan selector baru; belum dijalankan.

### Pelatihan Awal 1 atau 2 hari (keputusan pemilik produk 2 Des 2026)

- Pelatihan Awal kini 2 hari (bisa kembali 1 hari), dipilih per jadwal; hari ke-2 punya tanggal dan jam sendiri. Tetap **satu** kegiatan per sekolah (aturan satu Pelatihan Awal, sertifikat, dan status tidak berubah).
- Migrasi `2026_12_02_000004`: kolom `kegiatan.tanggal_hari2`, `waktu_mulai_hari2`, `waktu_selesai_hari2` (nullable). Check: semua null, atau tahap awal dengan hari ke-2 setelah hari ke-1 dan jam valid. Data lama tetap 1 hari.
- Form Tambah Pelatihan Awal dan Jadwal Ulang: pilihan "Lama pelatihan" 1/2 hari (default 2 hari pada form baru). Validasi di `KegiatanRules::hariKedua`. Jadwal Ulang mencatat hari ke-2 di riwayat jadwal.
- Status otomatis: Sedang Berlangsung sejak mulai hari ke-1 hingga selesai hari ke-2 (termasuk malam di antaranya), lalu Selesai.
- Kalender menampilkan dua entri (id hari ke-2: `{id}-hari2`). Detail kalender, Kegiatan Saya, halaman Pelatihan Awal mentor, tabel Jadwal, tabel kegiatan sekolah, dan jadwal di Pengelolaan Sertifikat menampilkan kedua hari.
- Asumsi: hari ke-2 tidak harus berurutan (boleh lewat akhir pekan), cukup setelah hari ke-1. Tanpa input `lama_hari` (pemanggil lama/seeder) jadwal dianggap 1 hari.

### Klasemen dari kelas Program Sekolah Mantap (keputusan pemilik produk 2 Des 2026)

- Klasemen kategori kini dihitung dari **kelas Program Sekolah Mantap yang jadwalnya sudah ditetapkan** (status Terjadwal, Berlangsung, Selesai), bukan dari field "Kategori pelatihan" di data sekolah. Field itu jarang diisi sehingga klasemen kosong. Mengubah sumber data FR-RNK-01; BR-RNK-01..04 tetap: sekolah unik per kelas, hanya sekolah resmi mitra, arsip tetap dihitung.
- Field "Kategori pelatihan" disembunyikan dari form sekolah; data lama tetap tersimpan (tidak dihapus, tidak dihitung). Detail sekolah menampilkan "Kelas Program Sekolah Mantap"; filter daftar sekolah "Kelas program" memakai sumber yang sama.
- `DemoSeeder` menambah program Selesai untuk sekolah mitra demo agar klasemen terisi.

### Satu sekolah, beberapa kelas Program Sekolah Mantap (klarifikasi pemilik produk 2 Des 2026)

Audit: struktur sudah mendukung banyak kelas per sekolah (`program_mantap` per sekolah+kelas, unique hanya untuk kelas yang sama yang belum selesai; `kegiatan.program_id`; log, hasil koordinasi, dan sertifikat per program; Kegiatan Saya dikelompokkan per `program_id`). Tidak ada migration. Asumsi satu-kelas yang ditemukan dan diperbaiki:

- `ProgressRecalculator`: logika rangkaian lama (sesi terakhir, `tl_selesai_at`, sertifikat rangkaian) kini hanya untuk sesi tanpa program. Sebelumnya sesi program ikut dihitung sehingga program kelas lain dapat menunda/membatalkan "rangkaian selesai". Posisi sekolah tetap "Tindak Lanjut" selama ada sesi program terbuka; status tiap kelas tetap milik program.
- `CreateSesiTindakLanjut`: rangkaian lama yang sudah selesai dan "sesi terakhir" rangkaian lama tidak lagi memblokir sesi program kelas. Nama bawaan sesi program dinomori per kelas ("Sesi 1, 2, …" per kelas); `urutan` tetap unik per sekolah (constraint lama dipertahankan).
- `BuatProgramMantap`: penutupan rangkaian lama tidak lagi menolak kelas baru. Yang tetap ditolak: kelas yang sama yang masih berjalan.
- Konteks kelas: `Kegiatan::labelSesi()` ("Akuntan Bisnis · Sesi 2") dipakai di notifikasi jadwal, kalender, detail kalender, dan catatan laporan sekolah; tabel kegiatan sekolah punya kolom "Kelas program"; notifikasi laporan koordinasi menyebut kelasnya.
- Narahubung program tetap opsional (kosong = narahubung utama sekolah), tidak diduplikasi.
- Form "Buat Program Sekolah Mantap" kini menerima beberapa kelas sekaligus (repeater: kelas + mentor per baris, kelas tidak boleh ganda). `BuatProgramMantap::handleBanyak` membuat satu program per kelas dalam satu transaksi (semua atau tidak sama sekali). Narahubung opsional berlaku untuk semua kelas; kosong = narahubung utama sekolah.

### Kelas pelatihan per akun mentor (keputusan pemilik produk 2 Des 2026)

- Satu akun mentor mengampu **satu** kelas pelatihan (mis. hukum@… = Pengacara Bisnis). Kolom baru `users.kategori_id` (nullable, migration `2026_12_02_000005_add_kategori_to_users`, non-destruktif). Satu kelas boleh diampu beberapa mentor.
- Diatur di menu Pengguna ("Kelas pelatihan yang diampu", hanya role Mentor); ganti role dari Mentor mengosongkannya. Tercatat di audit (`kategori_id` di snapshot pengguna).
- Form Buat Program: memilih kelas otomatis mengisi mentor pengampunya (mentor aktif pertama menurut nama), tetap dapat diganti; keterangan menampilkan pengampu atau peringatan bila belum ada.
- `program_mantap.mentor_id` tetap sumber kebenaran penugasan; scope dan permission tidak berubah.
- `MasterRegistry`: kelas yang dipakai program atau akun mentor tidak dapat dihapus (sebelumnya `program_mantap` belum tercatat sehingga penghapusan gagal di FK).
- Draf sebelumnya (tabel `mentor_kategori`, banyak kelas per mentor) dibatalkan; migration baru memindahkan satu kelas per mentor bila tabel itu sempat dibuat di DB dev lalu menghapusnya.

### Pelatihan Awal opsional (informasi Admin 4 Des 2026, revisi BR-TL-05)

Sekolah boleh langsung mengikuti Pelatihan Sekolah Mantap tanpa Pelatihan Awal. Audit menemukan prasyarat hanya di logika aplikasi; tidak ada perubahan skema (tidak ada FK/constraint yang mengikat Pelatihan Awal ke program/sesi TL). Satu migration data untuk `tanggal_mitra` (lihat pencatatan mitra di bawah). Data lama tidak disentuh; posisi tahap dihitung ulang saat kegiatan sekolah berubah.

- `BuatProgramMantap` dan `CreateSesiTindakLanjut`: pengecekan "pelatihan awal Selesai" dihapus.
- Form "Buat Program Sekolah Mantap" (menu Program): daftar sekolah tidak lagi disaring pada sekolah yang menyelesaikan Pelatihan Awal.
- `ProgressRecalculator`: Calon Mitra hanya bila tidak ada Pelatihan Awal Selesai **dan** tidak ada sesi TL aktif; sekolah tanpa Pelatihan Awal yang punya sesi menjadi Mitra – Tindak Lanjut / Selesai Program. Sertifikat Awal tetap hanya dari Pelatihan Awal Selesai (tidak dibuat-buat); `tanggal_mitra` lihat keputusan mitra resmi di bawah.
- `ReportKegiatan` (E8): koreksi status Pelatihan Awal dari Selesai tidak lagi ditolak karena ada sesi TL; tetap ditolak bila sertifikat Awal sudah Tersedia (BR-AWL-04).
- Permission (`AccessConfig`, policy) tidak berubah.

**Pencatatan mitra (keputusan pemilik produk 4 Des 2026, revisi BR-SCH-02):**

1. Sekolah yang selesai Pelatihan Awal langsung tercatat mitra; `tanggal_mitra` = tanggal Pelatihan Awal (seperti sebelumnya).
2. Sekolah yang hanya mengikuti Pelatihan Sekolah Mantap tercatat mitra saat sesi pertama dijadwalkan; `tanggal_mitra` = tanggal `created_at` sesi TL aktif pertama.
3. Bila keduanya ada, dipakai tanggal yang lebih awal. Kosong lagi hanya bila Pelatihan Awal tidak Selesai dan semua sesi TL dibatalkan.

- `ProgressRecalculator` menghitung `tanggal_mitra` dan `menjadiMitra` dengan aturan di atas. Program yang belum dijadwalkan belum mencatat mitra.
- Migration data `2026_12_04_000001_recompute_tanggal_mitra`: menghitung ulang kolom turunan `sekolah.tanggal_mitra` untuk data lama (tidak ada perubahan skema; kegiatan/riwayat tidak disentuh). Untuk data lama hasilnya sama dengan sebelumnya, karena sesi TL lama selalu didahului Pelatihan Awal Selesai. `down()` mengembalikan arti lama.
- Dasbor: "Mitra resmi" = `tanggal_mitra` terisi; "Calon mitra" = sisanya (jumlah keduanya = Sekolah aktif).
- Klasemen kategori memakai `tanggal_mitra` yang sama, jadi sekolah yang langsung ikut Sekolah Mantap ikut terhitung.
- Pembatalan sesi (**dikonfirmasi pemilik produk 4 Des 2026**): sesi Dibatalkan tidak pernah dihitung. Bila sesi pertama dibatalkan, `tanggal_mitra` pindah ke sesi aktif berikutnya (atau ke tanggal Pelatihan Awal bila ada). Bila Pelatihan Awal belum Selesai dan seluruh sesi dibatalkan, status mitra hilang; jadwal baru mencatat ulang `tanggal_mitra` pada tanggal penjadwalannya.
- Migration hanya menulis baris yang nilainya berbeda (`IS DISTINCT FROM`) dan idempoten. Disarankan sebelum deploy: jalankan rumus yang sama sebagai `SELECT` di salinan data production untuk melihat baris yang berubah.
- Test baru `tests/Feature/Sekolah/PencatatanMitraTest.php` (kedua jalur, pembatalan, dashboard, klasemen, migration). Test lama yang mengharapkan penolakan (AC-JTL-01, BR-TL-05 program, E8) diganti dengan perilaku baru; `JadwalIntegrityTest` "a failed action sends nothing" kini memicu kegagalan lewat metode nonaktif.
- Pest dijalankan tanpa Docker (PostgreSQL 18 + `pdo_pgsql` dari paket Ubuntu diekstrak ke folder sementara, tanpa sudo): seluruh suite lulus. Container memakai PostgreSQL 17; jalankan ulang Pest di container sebelum merge.

### Badge notifikasi dan badge aktivitas menu (4 Des 2026)

Dua indikator terpisah; status baca masing-masing tidak saling memengaruhi.

**1. Lonceng notifikasi (top bar)** — memakai notifikasi database Filament yang sudah ada (`notifications.read_at`, per penerima, polling 60 detik). Tidak ada tabel baru dan tidak ada notifikasi ganda.
- Komponen `App\Filament\Livewire\DatabaseNotifications` (turunan komponen Filament, didaftarkan di `BasePanelProvider`) menambah aksi **"Tandai dibaca"** pada setiap notifikasi yang belum dibaca. Aksi lain tetap: "Lihat" (notifikasi sertifikat, sekaligus menandai dibaca) dan "Tandai semua dibaca". Penandaan hanya berlaku untuk notifikasi milik pengguna itu sendiri (query Filament dibatasi pada notifiable).
- Penerima notifikasi tidak berubah (listener `SendSekolahNotifications`, `SendSertifikatNotifications`).
- Pengiriman: notifikasi Filament di-queue (`ShouldQueue`, queue database). Sebelumnya tidak ada worker, sehingga notifikasi tertahan di `jobs` di lingkungan yang hanya menjalankan scheduler. Kini `routes/console.php` menjadwalkan `queue:work --stop-when-empty --max-time=50 --tries=3` tiap menit (`withoutOverlapping`), jadi `schedule:run` yang sudah ada (Dokploy, service `scheduler`) ikut mengirim notifikasi dalam waktu ≤ 1 menit. Test: `tests/Feature/ScheduleTest.php`.
- Idle timeout (TD-04): `ActivityClassifier::PASSIVE_COMPONENTS` kini menunjuk komponen turunan ini, agar polling lonceng tetap tidak dihitung sebagai aktivitas. `SP06IdleTimeoutTest` memakai komponen yang sama.

**2. Badge aktivitas di sidebar** — tabel baru `menu_tinjauan` (`user_id`, `menu`, `ditinjau_at`; unik per user+menu). Badge = jumlah record yang dibuat setelah pengguna terakhir membuka menu, dihitung dari query ber-scope yang sama dengan daftar menu (ScopeResolver), jadi hanya aktivitas yang boleh dilihat. Membuka menu (mount halaman daftar) mencatat `ditinjau_at = now()`; aktivitas sesudahnya tetap dihitung. Badge hilang bila 0.
- Menu ber-badge (keputusan pemilik produk: hanya menu yang belum punya badge antrean kerja; badge Program Sekolah Mantap, Pengelolaan Sertifikat, dan Usulan Narahubung tetap):
  - **Jadwal** (SA, AP, AC): kegiatan baru dalam scope yang dibuat orang lain.
  - **Kegiatan Saya** (Mentor): sesi Sekolah Mantap baru yang dilaksanakan mentor.
  - **Program Saya** (Mentor): program baru yang ditugaskan ke mentor.
  - **Sekolah** (Mentor): penugasan sekolah baru untuk mentor (`penugasan_mentor.created_at`).
- Filament membangun item navigasi sebelum halaman di-mount, jadi badge dipasang sebagai closure (`App\Filament\Support\BadgeAktivitasMenu`) yang dievaluasi saat sidebar dirender; badge sudah hilang di halaman yang baru dibuka.
- Migration `2026_12_04_000002_create_menu_tinjauan_table`: membuat tabel dan mengisi titik awal `now()` untuk semua pengguna yang ada (deploy pertama tidak menampilkan seluruh riwayat sebagai baru). Pengguna baru tanpa baris mulai dari waktu pembuatan akun.
- Biaya: dua query kecil per menu ber-badge saat halaman penuh dimuat; sidebar tidak dirender ulang pada request Livewire.

Keterbatasan:
- Badge dihitung dari waktu pembuatan record. Pergantian mentor program atau penunjukan pelaksana pada sesi lama tidak menambah badge (notifikasinya tetap terkirim).
- Membuka menu meninjau semua aktivitas sampai saat itu, bukan per record.
- Presisi detik: record yang dibuat pada detik yang sama dengan saat menu dibuka tidak dihitung.
- Badge sidebar diperbarui saat halaman dimuat ulang atau berpindah halaman (bukan polling); lonceng diperbarui tiap 60 detik.

Test: `tests/Feature/Navigation/BadgeTest.php` (15 test: lonceng naik/turun, "Tandai dibaca", notifikasi milik orang lain, badge naik/hilang/naik lagi, render HTTP, aktivitas sendiri, per user, scope cabang, kedua indikator independen, tiga menu mentor).
