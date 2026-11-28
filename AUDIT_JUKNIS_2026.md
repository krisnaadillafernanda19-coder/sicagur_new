# Audit kesesuaian Juknis PLP FITK 2026 — status parsial

## Perbaikan pada paket ini
- Pilihan skema PLP kini disimpan pada kolom `pendaftaran.skema_plp` (tambahan migrasi idempoten).
- Pilihan PJJ tidak dapat mengubah sendiri identitas akademik mahasiswa menjadi PJJ.
- Seed akun Mentor/Mitra dengan password `password` dihapus dari migrasi; jadwal contoh yang sebelumnya mengaku agenda fakultas juga tidak disisipkan. Data yang sudah terlanjur ada di database tidak dihapus. Evaluasi dan ganti kata sandi akun contoh sebelumnya.
- Bobot 50:50 diakui sebagai nilai contoh, bukan aturan Juknis. Kalkulasi otomatis legacy untuk penempatan yang belum dipublikasikan dihentikan agar tidak menghasilkan kelulusan akademik tanpa dasar bobot resmi. Nilai individual DPL/Guru Pamong tetap disimpan.

## Kewajiban juknis yang ditemukan
- Persyaratan akademik: kelulusan microteaching, praktik ibadah, Baca Tulis Al-Quran; detail pada halaman 9.
- Rekognisi memerlukan bukti penugasan mengajar, persetujuan lokasi, laporan PLP dan bukti submit artikel jurnal minimum SINTA 4 (halaman 9–10).
- Kegiatan pengabdian kependidikan dan administrasi masing-masing sekurang-kurangnya sekali setiap bulan (halaman 13).
- Penilaian mencakup 5 aspek dan batas minimum kategori B/76 (halaman 16–19). Skala dan bobot rinci dirujuk ke Jurnal PLP / lampiran MPI yang belum tersedia.
- DPL kunjungan minimal sekali serta menyerahkan nilai/jurnal paling lambat 14 hari setelah selesai (halaman 24).

## Belum boleh dinyatakan sesuai sepenuhnya
- Penilaian menggunakan jalur legacy dan rubrik dinamis yang perlu disatukan sesudah dokumen Jurnal PLP, bobot resmi DPL/Pamong, dan lampiran MPI tersedia.
- Persyaratan khusus per prodi, skema internasional, surat menyurat, tata tertib/sanksi, penilaian ujian dan logbook bulanan memerlukan implementasi dan validasi menyeluruh.
- API akademik, status UKT, 114 sekolah serta uji end-to-end membutuhkan endpoint dan database hidup.

## Pengujian dan penerapan
1. Backup database serta folder lama, gunakan lingkungan salinan.
2. Jalankan `php database/migrate.php` pada database salinan.
3. Uji skema pendaftaran Reguler, Rekognisi, Internasional, dan PJJ dengan akun sesuai hak akses.
4. Nilai akhir baru tidak difinalisasi otomatis; ini disengaja sampai peraturan bobot resmi diterapkan.
5. Akun contoh dan agenda dari migrasi versi sebelumnya tidak terhapus dengan paket ini; audit secara manual.
