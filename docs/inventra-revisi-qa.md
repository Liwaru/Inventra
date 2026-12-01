# Revisi Inventra 1 Desember 2026

Catatan ini mencakup revisi sebelum jam bel resmi tersedia. Lihat [implementasi jam sesi resmi](inventra-jam-sesi-qa.md) untuk perilaku jadwal saat ini.

Aplikasi berjalan di [localhost:8000](http://localhost:8000) dengan MariaDB XAMPP. Migrasi dijalankan pada basis data utama `inventra` setelah cadangan diperiksa dan migrasi berhasil di salinan QA. Empat akun demo masih aktif. Username, role, dan hash kata sandi cocok dengan salinan sebelum migrasi. Basis data utama tetap berisi 4 pengguna, 0 unit, dan 0 peminjaman. Konfigurasi Docker tetap tersedia.

## Skema dan jadwal

- Migrasi `000500` menambahkan `school_date`, `start_session`, dan `end_session` beserta indeks pada `borrowings`. Kolom `starts_at` dan `due_at` menerima nilai kosong untuk pengajuan baru tanpa jam bel. Waktu dan isi transaksi lama tetap tersimpan. Salinan MariaDB dengan transaksi lintas tanggal sebelum migrasi masih memiliki jadwal, catatan, status dan rincian pengembalian yang sama sesudah migrasi.
- Pengajuan baru memilih satu tanggal WIB dan dua nomor dari Sesi 1 sampai Sesi 5. Kedua batas termasuk dalam reservasi. Sesi 1–2 berbenturan dengan Sesi 2–3. Persetujuan mengunci unit fisik berdasarkan ID dan memeriksa ulang konflik sebelum memutuskan seluruh pengajuan. Serah terima dan pengembalian tetap dicatat per unit.
- Isi sepuluh nilai `SCHOOL_SESSION_*_START` dan `SCHOOL_SESSION_*_END` di `.env` setelah jam bel resmi tersedia, lalu jalankan `php artisan config:clear`. Tanpa pengaturan itu, jadwal baru memakai tanggal WIB dan nomor sesi. Serah terima dapat dicatat pada tanggalnya, dan keterlambatan baru dihitung mulai tanggal berikutnya. Transaksi yang dibuat dengan jam bel lengkap menyimpan batas waktunya saat pengajuan. Riwayat yang sudah tersimpan tetap memakai jadwal aslinya.
- Migrasi `000600` menambahkan `deleted_at`, `deleted_by`, dan `delete_reason` pada `users`, `equipment_units`, `categories`, dan `equipment_types`. Tabel `role_permissions` menyimpan perubahan dari izin bawaan dengan pasangan `role, ability` unik.
- Cadangan sebelum migrasi ada di `storage/app/private/backups/inventra-pre-revisi-20261201-155008.sql`. SHA-256 cadangan adalah `B9B928C4F8BCFEE4056072ECCFD051DEDAA19E06C3A2A291161BD0AC3478E8FC`.

## Sumber metrik dashboard

Semua hitungan berikut berasal dari [DashboardSummary.php](../app/Services/DashboardSummary.php). Hitungan unit dan pengguna memakai daftar aktif. Hitungan riwayat peminjaman tetap mengikuti transaksi yang sudah tercatat.

| Role | Kartu | Query atau ketentuan |
| --- | --- | --- |
| Peminjam | Total peminjaman saya | `borrowings` dengan `borrower_id` akun aktif |
| Peminjam, Petugas, Admin, Kepala Sekolah | Peminjaman aktif | Jumlah `borrowings` dengan minimal satu `borrowing_items.status = borrowed`. Peminjam hanya melihat pengajuannya sendiri |
| Peminjam, Petugas, Admin, Kepala Sekolah | Unit sedang dipinjam | `borrowing_items.status = borrowed`. Peminjam hanya menghitung unit pada pengajuannya sendiri |
| Peminjam, Petugas | Menunggu persetujuan | `borrowings.status = pending`. Hitungan Peminjam dibatasi pada pengajuannya sendiri |
| Peminjam | Sudah dikembalikan | `borrowings.status = returned` milik akun aktif |
| Peminjam | Notifikasi belum dibaca | `inbox_notifications.user_id` akun aktif dan `read_at IS NULL` |
| Petugas | Unit belum kembali dan terlambat | Unit `borrowed` dengan batas waktu yang terlewati atau tanggal jadwal sebelum hari ini WIB bila jam bel belum diisi |
| Petugas | Unit dikembalikan hari ini | Unit `returned` dengan `returned_at` dalam tanggal hari ini WIB |
| Petugas | Dijadwalkan kembali hari ini | Unit `approved` atau `borrowed` dengan tanggal rencana kembali hari ini WIB. Ringkasan per sesi mengelompokkan unit tersebut berdasarkan `end_session` |
| Petugas | Menunggu pemeriksaan kelayakan | `repairs.status = inspection` |
| Petugas, Admin, Kepala Sekolah | Laporan kerusakan terbuka | `damage_reports.status` bernilai `reported`, `inspection`, `confirmed`, atau `follow_up` |
| Admin, Kepala Sekolah | Total inventaris | Jumlah baris inventaris pada `equipment_units` dengan `deleted_at IS NULL` |
| Admin, Kepala Sekolah | Alat tersedia | `equipment_units.status = available` |
| Admin, Kepala Sekolah | Alat rusak | `equipment_units.condition IN (minor, major)` |
| Admin, Kepala Sekolah | Alat dalam perbaikan | `equipment_units.status = repair` |
| Admin | Total pengguna | `users.deleted_at IS NULL` |
| Kepala Sekolah | Perbaikan aktif | `repairs.status IN (waiting, repairing, inspection)` |

Tren Kepala Sekolah menghitung `borrowings.created_at` per bulan WIB selama enam bulan. Ringkasan kerusakan, progres perbaikan, dan aktivitas mengambil catatan terbaru dari `damage_reports`, `repairs`, dan `activity_logs`.

## Akses dan pemulihan

Admin dapat membuka Hak akses dan menyimpan izin per role. Izin yang terkunci menjaga batas kewenangan, termasuk keharusan Admin untuk pengelolaan pengguna dan pemulihan, serta akses operasional baca saja untuk Kepala Sekolah. Perubahan izin tercatat dalam log. Kepala Sekolah memiliki Laporan Inventaris dan Kondisi Peralatan secara default. Admin tetap memiliki laporan operasional dan dapat diberi izin eksplisit untuk laporan inventaris. Tampilan, cetak, dan setiap rute unduh menjalankan pemeriksaan otorisasi. Cetak, PDF, Excel, dan Word memakai seluruh hasil filter.

Modal pengguna menampilkan profil, status, tanggal dibuat, dan tanggal diperbarui. Basis data ini tidak menyimpan waktu login terakhir sebagai bagian profil. Password baru disimpan sebagai hash dan hanya diproses jika diisi. Empat akun demo dan Admin aktif terakhir dilindungi. Akun yang dipindahkan ke pemulihan tidak bisa masuk.

Pemulihan menyimpan hubungan historis untuk peminjaman, pengembalian, kerusakan, dan perbaikan. Sistem memeriksa hubungan aktif saat penghapusan dan hubungan induk saat pemulihan. Kategori dipulihkan sebelum jenisnya, dan jenis dipulihkan sebelum unitnya. Indeks unik tetap berlaku selama data berada di daftar pemulihan. Detail dan aksi tulis tersedia melalui modal maupun halaman biasa.

## Verifikasi

| Status | Pemeriksaan |
| --- | --- |
| PASS | PHPUnit pada SQLite di memori dengan 32 pengujian dan 839 asersi. Semua route workspace memerlukan sesi login. Laravel Pint, build Vite, dan pemeriksaan 61 route Artisan juga lulus |
| PASS | MariaDB XAMPP, kedua migrasi di QA dan basis data utama, transaksi lama lintas tanggal tetap utuh, empat akun demo cocok dengan cadangan |
| PASS | Empat dashboard Playwright di 1440×900, 1366×768 dan 1280×720. Peminjam 3×2 dan role lain 4×2. Logo menuju dashboard role dan Notifikasi tersedia di sidebar |
| PASS | Form lima sesi di browser, batas sesi inklusif, pengembalian sebagian, status keterlambatan WIB, dan persetujuan bersamaan pada MariaDB. Satu permintaan menang secara utuh dan permintaan lain tetap menunggu |
| PASS | Modal dengan validasi server, unggah foto, tombol X, Escape, konfirmasi perubahan yang belum disimpan, fokus keyboard, scrolling, filter tetap berlaku, dan rute cadangan dengan JavaScript dimatikan |
| PASS | Soft delete dan pemulihan, konflik relasi, identitas unik, akses akun terhapus ditolak, perlindungan Admin terakhir, pemberian serta pencabutan izin, serta penolakan backend HTTP 403 dan 419 yang diharapkan |
| PASS | Cetak, PDF, XLSX, dan DOCX memiliki seluruh 22 hasil terfilter. Halaman pertama memuat 20. Excel dibuka dengan openpyxl, Word dibuka dengan python-docx dan dirender melalui LibreOffice. PDF diperiksa per halaman |
| PASS | `http://localhost:8000/` mengarah ke login Inventra. CSS, JavaScript dan logo termuat |
| BLOCKED | Pemetaan nomor sesi ke jam bel sekolah yang sebenarnya menunggu jadwal resmi |

Playwright memakai skema `inventra_qa_revisi_20261201` dan port 8005 untuk pengujian yang menulis data. Skema `inventra_qa_legacy_revisi_20261201` dipakai untuk menguji migrasi dengan transaksi lama. Screenshot memperlihatkan data QA.

## Screenshot

- Dashboard [Admin](../screenshots/inventra-revisi-dashboard-admin.png), [Petugas](../screenshots/inventra-revisi-dashboard-petugas.png), [Peminjam](../screenshots/inventra-revisi-dashboard-peminjam.png), dan [Kepala Sekolah](../screenshots/inventra-revisi-dashboard-kepala_sekolah.png).
- Pengguna [daftar](../screenshots/inventra-revisi-pengguna.png), [tambah](../screenshots/inventra-revisi-pengguna-tambah.png), [detail](../screenshots/inventra-revisi-pengguna-detail.png), [edit](../screenshots/inventra-revisi-pengguna-edit.png), dan [konfirmasi hapus](../screenshots/inventra-revisi-pengguna-hapus.png).
- Inventaris [daftar](../screenshots/inventra-revisi-inventaris.png), [tambah](../screenshots/inventra-revisi-inventaris-tambah.png), [edit](../screenshots/inventra-revisi-inventaris-edit.png), [tambah kategori](../screenshots/inventra-revisi-kategori-tambah.png), dan [edit jenis](../screenshots/inventra-revisi-jenis-edit.png).
- [Hak akses](../screenshots/inventra-revisi-hak-akses.png), [Pulihkan data](../screenshots/inventra-revisi-pemulihan.png), [form lima sesi](../screenshots/inventra-revisi-form-lima-sesi.png), [laporan Kepala Sekolah](../screenshots/inventra-revisi-laporan-kepala-sekolah.png), dan [tampilan cetak](../screenshots/inventra-revisi-laporan-cetak.png).

## Berkas yang dibuat dan diubah

- Konfigurasi dan dependensi `.env` (nilai `APP_URL`), `.env.example`, `config/school.php`, `composer.json`, `composer.lock`.
- Skema `database/migrations/2026_12_01_000500_add_school_sessions_to_borrowings.php` dan `2026_12_01_000600_add_recovery_and_role_permissions.php`.
- Routing dan otorisasi `routes/web.php`, `app/Providers/AppServiceProvider.php`, serta `app/Services/AccessMatrix.php`.
- Controller di `app/Http/Controllers/` yaitu `AccessController.php`, `BorrowingController.php`, `Controller.php`, `DamageController.php`, `InventoryController.php`, `RecoveryController.php`, `ReportController.php`, `TaxonomyController.php`, dan `UserController.php`.
- Model di `app/Models/` yaitu `ActivityLog.php`, `Borrowing.php`, `BorrowingItem.php`, `Category.php`, `DamageReport.php`, `EquipmentType.php`, `EquipmentUnit.php`, `Repair.php`, dan `User.php`.
- Layanan di `app/Services/` yaitu `BorrowingReminders.php`, `BorrowingWorkflow.php`, `DashboardSummary.php`, dan `ReportExport.php`, serta `app/Support/SchoolSchedule.php`.
- Aset `resources/css/inventra.css`, `resources/js/app.js`, dan `resources/js/workspace-dialog.js`.
- Blade di `resources/views/` yaitu `dashboard.blade.php`, `layouts/workspace.blade.php`, `admin/{access,archive-detail,recovery}.blade.php`, `borrowings/{form,index,show,table}.blade.php`, `inventory/{form,index,show,taxonomy,taxonomy-form}.blade.php`, `reports/{index,pdf,print}.blade.php`, dan `users/{detail,details,form,index}.blade.php`.
- Uji dan dokumentasi `tests/Feature/InventoryOperationsTest.php`, `tests/QA/multi-concurrency.php`, `README.md`, laporan ini, dan screenshot berawalan `inventra-revisi-`.
