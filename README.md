# SICAGUR+ FITK

Aplikasi web untuk mendukung pengelolaan kegiatan Pengenalan Lapangan Persekolahan (PLP) di Fakultas Ilmu Tarbiyah dan Keguruan, UIN Siber Syekh Nurjati Cirebon.

## Teknologi

- PHP
- MySQL dengan PDO
- HTML, CSS, dan JavaScript

## Modul

- Portal untuk administrator, mahasiswa, DPL, guru pamong, mentor, dan mitra sekolah
- Pendaftaran PLP dan pengelolaan berkas
- Penempatan sekolah dan kelompok
- Logbook, bimbingan, dan monitoring
- Penilaian, rekapitulasi, arsip, dan sertifikat

## Menjalankan di lingkungan lokal

1. Siapkan PHP dengan ekstensi PDO MySQL serta server MySQL.
2. Buat database kosong. Nilai koneksi dapat diatur melalui environment variable `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, dan `DB_NAME`.
3. Untuk instalasi baru saja, impor `database/schema_full.sql` ke database kosong. **File ini berisi perintah `DROP TABLE`; jangan impor ke database yang sudah berisi data.**
4. Dari folder proyek, jalankan `php database/migrate.php` untuk menerapkan perubahan skema.
5. Atur document root web server ke folder proyek, lalu buka aplikasi melalui browser.
6. Siapkan akun melalui administrator atau penyedia autentikasi yang digunakan di lingkungan tersebut.

Untuk database yang sudah digunakan, buat backup terlebih dahulu dan jalankan migrasi pada salinan database sebelum menerapkannya.

## Konfigurasi

- `config/database.php` membaca pengaturan database dari environment variable `DB_*`.
- `config/integrasi.php` membaca alamat Bridge API dari `BRIDGE_API_BASE_URL`.
- Jangan menyimpan kredensial produksi, data pengguna, atau berkas unggahan di repositori.
