# Jam resmi sesi Inventra

| Sesi | Mulai WIB | Selesai WIB |
| --- | --- | --- |
| 1 | 07:30 | 08:50 |
| 2 | 08:50 | 10:10 |
| 3 | 10:40 | 12:00 |
| 4 | 12:30 | 13:50 |
| 5 | 13:50 | 15:10 |

Peminjam memilih satu tanggal dan rentang sesi inklusif. Sesi 1–2 memakai 07:30–10:10 WIB, sedangkan Sesi 1–5 memakai 07:30–15:10 WIB. Petugas dan Peminjam melihat tanggal, rentang, jam mulai, batas kembali, dan status. Jam disimpan dalam UTC dan diolah serta ditampilkan dengan zona Asia/Jakarta.

## Status dan pengaturan

- Pengajuan yang telah disetujui menampilkan **Belum Mulai** sebelum jam mulai, lalu **Menunggu Serah Terima** saat jendela peminjaman berjalan. Setelah serah terima, unit menampilkan **Berlangsung** selama sesi atau **Istirahat** selama jeda. Pada saat batas kembali, unit yang masih dipinjam menampilkan **Menunggu Pengembalian**.
- Sesi aktif menggunakan interval mulai inklusif dan selesai eksklusif. Sesi 2 sudah aktif pada 08:50, misalnya, dan pengembalian untuk Sesi 1 masih tepat waktu pada detik 08:50:00. Tidak ada sesi aktif pada jeda 10:10–10:40 dan 12:00–12:30 WIB.
- Unit yang dikembalikan tepat pada batas tercatat tepat waktu. Mulai satu detik sesudahnya, unit yang masih dipinjam tampil **Terlambat**. Setelah diterima Petugas, statusnya **Dikembalikan**. Jika pengembalian terjadi sesudah batas, laporan historis menyimpan keterangan tersebut.
- Ringkasan Petugas memisahkan unit dengan jadwal kembali hari ini, unit yang sudah kembali hari ini, dan unit yang masih dipinjam melewati batas waktunya. Unit yang belum diserahterimakan hanya masuk hitungan jadwal kembali selama jendelanya masih berlaku.
- Admin dapat mengubah jam melalui **Jadwal sesi**. Jam berurutan dan boleh bersinggungan pada batas, seperti 08:50, dengan validasi server yang menolak jam bertumpang tindih. Perubahan dicatat dalam audit dan berlaku untuk pengajuan berikutnya. Reservasi tetap diperiksa menurut nomor sesi inklusif serta irisan waktu jika dua pengajuan berasal dari versi jadwal berbeda.

## Skema dan kompatibilitas

Migrasi `2026_12_01_000700` menambahkan pengaturan `school_session_settings` dan kolom `borrowings.session_schedule` untuk menyimpan jadwal yang berlaku saat pengajuan. Nilai awal resmi berada di `config/school.php`. Migrasi melengkapi `starts_at`, `due_at`, dan salinan jadwal pada pengajuan sesi yang masih terbuka dan belum mempunyai kedua jam. Transaksi selesai, transaksi lama lintas tanggal, dan pengajuan yang sudah mempunyai jam tetap memakai catatan sebelumnya.

Cadangan sebelum migrasi tersimpan di `storage/app/private/backups/inventra-pre-jam-sesi-20261201.sql` dengan SHA-256 `8B38E78C997B10134F93FAF8FC1B5BADBAD8DA1819A8B8342066D637D013D468`. Pengujian yang menulis transaksi memakai SQLite di memori atau MariaDB `inventra_qa_jam_sesi_20261201`. Browser QA memakai port 8006 dan jam simulasi untuk memeriksa batas dalam hitungan detik. Basis data utama menerima migrasi tanpa transaksi uji.

### Status MariaDB utama

| Batch | Migrasi | Status |
| --- | --- | --- |
| 1 | `0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table` | Ran |
| 2 | `2026_12_01_000000_add_username_and_role_to_users_table` | Ran |
| 3 | `2026_12_01_000100_create_inventory_tables` | Ran |
| 4 | `2026_12_01_000200_create_borrowing_tables`, `2026_12_01_000300_create_damage_and_repair_tables` | Ran |
| 5 | `2026_12_01_000400_create_borrowing_items` | Ran |
| 6 | `2026_12_01_000500_add_school_sessions_to_borrowings`, `2026_12_01_000600_add_recovery_and_role_permissions` | Ran |
| 7 | `2026_12_01_000700_activate_official_school_sessions` | Ran |

Pemeriksaan lanjutan menemukan 4 pengguna, 0 unit inventaris, 0 peminjaman, 0 rincian, dan 0 pengaturan izin maupun jam yang menimpa nilai awal. Username, role, hash kata sandi, dan status aktif keempat akun demo cocok dengan salinan sebelum migrasi. Relasi peminjam dan unit masih terdaftar sebagai foreign key. Tidak ditemukan rincian peminjaman QA tanpa transaksi atau unit induk. Migrasi jadwal sudah tercatat saat pemeriksaan lanjutan sehingga laporan ini menggunakan hasil pemeriksaan skema tanpa menjalankan ulang migrasi.

## Hasil pengujian

| Status | Pemeriksaan |
| --- | --- |
| PASS | Sesi 1–2 dan 1–5 dihitung ke batas 10:10 dan 15:10 WIB. Kelima batas 08:50, 10:10, 12:00, 13:50, dan 15:10 diuji pada detik :00 dan :01. Status, kueri unit terlambat, dan riwayat pengembalian memberikan hasil yang konsisten. |
| PASS | Kedua periode istirahat tanpa sesi aktif. Pergantian hari pukul 00:00 WIB memakai tanggal Jakarta walaupun UTC masih hari sebelumnya. |
| PASS | Peminjaman multi-unit dan pengembalian sebagian. Pada uji MariaDB dua persetujuan bersamaan, hanya satu pengajuan dengan unit yang bertabrakan disetujui. |
| PASS | Empat dashboard Playwright pada 1440×900, 1366×768, dan 1280×720. Pengaturan Admin menguji validasi tumpang tindih dan penolakan akses bagi Kepala Sekolah. |
| PASS | Playwright menguji form dan riwayat Peminjam, daftar keterlambatan Petugas, inventaris dan hak akses Admin, serta tambah, edit, arsipkan dan pulihkan pengguna QA. Lima belas pemeriksaan rute khusus Admin menghasilkan HTTP 403 untuk role lain. Tidak ada JavaScript error atau HTTP 500 dalam pengujian browser akhir. |
| PASS | Kepala Sekolah mendapat laporan baca-saja. Tindakan persetujuan dan perubahan jadwal ditolak HTTP 403. Tombol cetak memanggil dialog cetak. PDF, XLSX, dan DOCX dibuka dengan pembaca berkas dan memuat ketiga unit yang cocok dengan filter. |
| PASS | Migrasi MariaDB QA mempertahankan empat rincian transaksi, termasuk transaksi lama lintas tanggal dan jam yang telah tercatat. Foreign key dan keadaan basis data utama diperiksa setelah pengujian. |
| PASS | PHPUnit dengan 36 tes dan 995 asersi, Laravel Pint, build Vite, serta 63 route aplikasi terdaftar di Artisan. Login utama tersedia dengan HTTP 200. |
| BLOCKED | `git status`, `git diff --stat`, dan `git diff` tidak dapat menghasilkan perbandingan karena folder kerja tidak memiliki metadata Git. Inventaris berkas di bawah diambil dari laporan sebelumnya dan pemeriksaan berkas langsung. |

Perbaikan yang diperiksa mencakup keterlambatan tepat sesudah batas, hitungan unit yang sudah kembali, jeda tanpa sesi aktif, serta pengecekan bentrokan setelah perubahan jam Admin. Pemeriksaan lanjutan menambah tes regresi untuk seluruh batas detik dan membetulkan impor model pada tes tersebut. Kode aplikasi dan migrasi yang sudah diterapkan dipertahankan.

## Screenshot Playwright

- Form [Sesi 1–2](../screenshots/inventra-jam-sesi-form-sesi-1-2.png) dan [Sesi 1–5](../screenshots/inventra-jam-sesi-form-sesi-1-5.png).
- Detail [tepat 10:10](../screenshots/inventra-jam-sesi-batas-10-10.png), [tepat 15:10](../screenshots/inventra-jam-sesi-batas-15-10.png), [istirahat](../screenshots/inventra-jam-sesi-detail-istirahat.png) dan [pengembalian sebagian dengan satu unit terlambat](../screenshots/inventra-jam-sesi-detail-pengembalian-sebagian.png).
- Daftar [Peminjam](../screenshots/inventra-jam-sesi-daftar-peminjam.png) dan [Petugas](../screenshots/inventra-jam-sesi-daftar-petugas.png).
- Dashboard [Peminjam](../screenshots/inventra-jam-sesi-dashboard-peminjam.png), [Petugas](../screenshots/inventra-jam-sesi-dashboard-petugas.png), [Admin](../screenshots/inventra-jam-sesi-dashboard-admin.png), dan [Kepala Sekolah](../screenshots/inventra-jam-sesi-dashboard-kepala_sekolah.png).
- [Pengaturan jadwal Admin](../screenshots/inventra-jam-sesi-pengaturan-admin.png).
- [Laporan inventaris Kepala Sekolah](../screenshots/inventra-jam-sesi-laporan-kepala-sekolah.png).

## Berkas yang berubah

- Konfigurasi dan skema mencakup `config/school.php`, `.env.example`, dan `database/migrations/2026_12_01_000700_activate_official_school_sessions.php`.
- Jadwal dan data mencakup `app/Support/SchoolSchedule.php`, `app/Models/Borrowing.php`, `app/Models/BorrowingItem.php`, `app/Services/DashboardSummary.php`, dan `app/Services/AccessMatrix.php`.
- Controller dan route mencakup `app/Http/Controllers/SchoolSessionController.php`, `BorrowingController.php`, `ReportController.php`, dan `routes/web.php`.
- Tampilan mencakup `resources/views/admin/{school-sessions,access}.blade.php`, `resources/views/borrowings/{form,item,show,status,table}.blade.php`, `resources/views/layouts/workspace.blade.php`, `resources/views/dashboard.blade.php`, `resources/js/app.js`, dan `resources/css/inventra.css`.
- Verifikasi dan dokumentasi mencakup `tests/Feature/InventoryOperationsTest.php`, `README.md`, `docs/inventra-revisi-qa.md`, laporan ini, dan 14 screenshot berawalan `inventra-jam-sesi-`.
