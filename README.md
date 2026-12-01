## Pengembangan Inventra dengan XAMPP

Dari XAMPP Control Panel, jalankan **MySQL** untuk MariaDB dan **Apache** untuk [phpMyAdmin](http://localhost/phpmyadmin/). Database lokal bernama `inventra`. Konfigurasi XAMPP di mesin ini menggunakan `127.0.0.1:3306`, akun `root`, dan kata sandi kosong.

Dari direktori proyek, jalankan `php artisan serve --host=127.0.0.1 --port=8000` dan buka [Inventra](http://localhost:8000). Tekan `Ctrl+C` untuk menghentikan server. Untuk memuat ulang perubahan aset selama pengembangan, jalankan `npm run dev` di terminal kedua. Jalankan `npm run build` untuk menghasilkan aset statis.

Untuk salinan proyek baru, jalankan `composer install` dan `npm install`. Salin `.env.example` ke `.env`, sesuaikan kredensial XAMPP, lalu jalankan `php artisan key:generate`. Buat database `inventra` di phpMyAdmin bila belum tersedia. Tinjau skema dan berkas migrasi sebelum menjalankan `php artisan migrate` pada database baru. Periksa status dengan `php artisan migrate:status`.

### Operasional Inventra

- **Admin** mengelola inventaris, akun operasional, hak akses, pemulihan data, penugasan perbaikan, dan laporan operasional. Empat akun demo dilindungi dari pengubahan dan penghapusan melalui halaman Pengguna.
- **Peminjam** memilih hingga 30 unit unik dari katalog, mengonfirmasi satu jadwal di Daftar Peminjaman, melacak pengajuan sendiri, dan melaporkan kerusakan unit yang telah diserahterimakan.
- **Petugas** menyetujui atau menolak seluruh pengajuan, mencatat serah terima dan pengembalian per unit, memverifikasi kerusakan, serta memeriksa kelayakan hasil perbaikan.
- **Kepala Sekolah** memantau inventaris, pinjaman, kerusakan dan perbaikan dengan akses operasional baca saja. Laporan inventaris dan kondisi peralatan tersedia bagi Kepala Sekolah secara default. Admin dapat memberi izin laporan inventaris melalui Hak akses. Cetak, PDF, Excel, dan Word mencakup seluruh hasil filter.

Persetujuan mencadangkan seluruh unit untuk periode yang diminta. Pemeriksaan konflik dan persetujuan berada dalam satu transaksi dengan penguncian unit menurut ID. Serah terima serta pengembalian mencatat kondisi, waktu, Petugas, dan catatan per unit. Pengajuan tetap terbuka selama masih ada unit yang disetujui atau dipinjam. Petugas dapat membatalkan penyerahan unit yang belum diambil. Hanya unit yang rusak masuk perbaikan dan baru dapat diajukan kembali setelah dinyatakan layak. Semua waktu formulir dan laporan ditampilkan dalam WIB.

Pengajuan baru menggunakan satu tanggal dan rentang inklusif Sesi 1 sampai Sesi 5. Jam resmi awal tersimpan di `config/school.php`. Admin dapat mengubah jam untuk pengajuan baru melalui menu **Jadwal sesi**. Inventra menyimpan jam mulai, batas kembali, dan jadwal sesi pada setiap pengajuan. Status dihitung dalam WIB. Unit yang masih dipinjam menjadi terlambat setelah batas pengembaliannya. Riwayat jadwal dan jam transaksi lama dijelaskan dalam [laporan implementasi jadwal resmi](docs/inventra-jam-sesi-qa.md).

Pengguna, unit, jenis, dan kategori yang dihapus dapat dibuka di **Pulihkan data**. Pulihkan kategori dan jenis induk lebih dulu bila masih terhapus. Username, email, kode unit, dan identitas kategori atau jenis tetap dicadangkan selama data berada di pemulihan. Riwayat transaksi menyimpan referensinya.

Notifikasi tersimpan di database. Dashboard dan halaman notifikasi membuat pengingat yang jatuh tempo untuk pengguna yang membukanya. Jalankan `php artisan schedule:work` di terminal terpisah untuk memeriksa pengingat otomatis setiap 15 menit, termasuk saat pengguna sedang tidak membuka aplikasi.

### Struktur data dan sumber statistik

| Tabel | Relasi dan penggunaan |
| --- | --- |
| `categories`, `equipment_types`, `equipment_units` | Kategori memiliki banyak jenis dan satu jenis memiliki banyak unit fisik. Kode unik berada pada unit. Statistik inventaris menghitung unit berdasarkan kondisi dan status. |
| `borrowings` | Menyimpan peminjam, keperluan, jadwal, dan keputusan. Jumlah pengajuan serta tren bulanan dihitung dari tabel kepala transaksi ini. |
| `borrowing_items` | Satu baris per unit pada pengajuan. Pasangan pengajuan dan unit unik. Dashboard menghitung unit aktif, unit terlambat, dan unit kembali dari status serta waktu di tabel ini. Laporan pengembalian dan keterlambatan membedakan jumlah unit dari jumlah pengajuan unik. |
| `damage_reports`, `repairs` | Laporan menunjuk unit dan dapat menunjuk pinjaman. Penugasan perbaikan menunjuk laporan, penanggung jawab, dan pemeriksa akhir. Dasbor menggunakan status aktual laporan dan penugasan. |
| `inbox_notifications`, `activity_logs` | Kotak masuk menyimpan pemberitahuan per pengguna serta waktu baca. Log menyimpan pelaku, objek, perubahan status, waktu, dan catatan pemeriksaan. |
| `users` | Menjadi sumber jumlah pengguna pada dashboard Admin. |

Migrasi `2026_12_01_000400_create_borrowing_items.php` menyalin satu rincian dari setiap transaksi lama yang belum memiliki item, termasuk kondisi, waktu, dan petugas. Kolom lama `borrowings.equipment_unit_id` dipertahankan sebagai referensi kompatibilitas. Antarmuka, persetujuan, laporan, dan pengingat menggunakan relasi `borrowings → borrowing_items → equipment_units`. Simpan cadangan SQL sebelum migrasi di penyimpanan privat. Untuk pemulihan, verifikasi cadangan dengan memulihkannya ke skema terisolasi terlebih dahulu.

### Pengujian

Jalankan `php artisan test` untuk tes fitur dengan SQLite di memori. Untuk mengulang uji konkurensi, arahkan `DB_CONNECTION=mariadb` dan `DB_DATABASE` ke skema QA yang sudah dimigrasikan lalu jalankan `php tests/QA/multi-concurrency.php`. Skrip menolak skema dengan nama di luar awalan `inventra_qa_`. Hasil revisi 1 Desember 2026, sumber kartu, dan screenshot tercantum dalam [laporan implementasi](docs/inventra-revisi-qa.md).

## Pengujian akhir dengan Docker

Docker membaca `.env.docker` dan menyimpan database MySQL 8.4 di volume `inventra_mysql_data`. Jalankan perintah ini dari direktori Inventra setelah membuka Docker Desktop.

```powershell
docker compose --env-file .env.docker config --quiet
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker stop
```

Laravel tersedia di [localhost:8001](http://localhost:8001) dan phpMyAdmin Docker di [localhost:8081](http://localhost:8081). phpMyAdmin UniNalar juga dikonfigurasi untuk port 8081, jadi gunakan port berbeda jika kedua layanan phpMyAdmin perlu dijalankan bersamaan.

Untuk penyiapan Docker baru tanpa volume lama, salin `.env.example` ke `.env.docker`. Atur `APP_URL=http://localhost:8001`, `DB_CONNECTION=mysql`, `DB_HOST=db`, `DB_USERNAME=inventra`, dan isi `DB_PASSWORD` serta `DB_ROOT_PASSWORD` dengan kata sandi acak yang berbeda. Gunakan kredensial Docker yang sudah ada saat membuka volume lama. Jika `APP_KEY` kosong, jalankan `docker compose --env-file .env.docker exec -T app php artisan key:generate --show`, simpan hasilnya di `.env.docker`, lalu jalankan `up -d` kembali dengan file yang sama. Tinjau skema sebelum menjalankan migrasi Docker.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
