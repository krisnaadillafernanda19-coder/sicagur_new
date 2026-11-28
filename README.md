# Sistem Informasi PLP dan Magang — UIN Siber Syekh Nurjati Cirebon

PHP native + PDO + MySQL (Laragon). UI mengikuti desain Figma (`Desain_Figma_SI_PLP_dan_Magang.pdf`).

## Instalasi (Laragon)
1. Taruh folder di `C:\laragon\www\sistem-plp-magang`, jalankan Apache & MySQL.
2. Database `db_plp_magang` Anda **sudah ada** — jangan impor ulang `schema_full.sql` (berisi `DROP TABLE`, hanya untuk instalasi baru/kosong).
3. Terapkan perubahan skema (aditif, aman diulang): buka terminal Laragon di folder project lalu
   `php database/migrate.php`
4. Siapkan akun melalui administrator atau penyedia autentikasi di lingkungan Anda. Skrip akun demo dan data profil uji lokal tidak disertakan karena memuat kredensial/data pengujian.
5. Buka `http://localhost/sistem-plp-magang/`.

## Struktur
- `index.php`, `auth/` — login (logika autentikasi tidak diubah; ditambah validasi "Masuk sebagai").
- `config/app.php` — aturan bisnis: rubrik & bobot nilai, nilai lulus, berkas wajib, aturan upload.
- `includes/` — `helpers` (validasi, CSRF, flash), `services` (kuota, plotting, nilai, sertifikat), `upload` (upload aman), `layout`, `modules/`.
- `pages/{admin,mahasiswa,dpl,pamong}/` — halaman per role; `pages/file.php` — unduh berkas dengan kontrol akses; `pages/sertifikat_cetak.php`.
- `database/` — `schema_full.sql` (skema 13 tabel) dan `migrate.php` (perubahan aditif).

## Alur yang terhubung database
Pendaftaran → Pengajuan lokasi (maks 3 pilihan) → Upload 6 berkas → Verifikasi Admin (status pendaftaran otomatis Diproses/Diterima) →
Plotting (transaksi + kunci kuota) → Logbook → Dokumentasi → Validasi DPL → Bimbingan/Monitoring →
Penilaian DPL & Guru Pamong (rubrik, draf/final) → Nilai akhir otomatis & status kelulusan → Sertifikat (Draft/Terbit/Dibatalkan, nomor otomatis).

## Keamanan
PDO prepared statements, `htmlspecialchars` pada output, token CSRF di semua POST, proteksi role di setiap halaman,
`password_hash` bcrypt, upload divalidasi (ekstensi, MIME via `finfo`, ukuran, `getimagesize`, nama acak) dan **tidak dapat diakses langsung**
(`uploads/.htaccess` + lewat `pages/file.php`), ekspor CSV anti formula-injection.
File unggahan, konfigurasi lokal, dan fixture akun uji tidak dimasukkan ke repositori.

## Keputusan yang perlu Anda ketahui
- Nilai akhir = DPL 50% + Guru Pamong 50%, lulus ≥ 70 (ubah di `config/app.php`). Desain Figma halaman Nilai memakai 4 komponen
  (termasuk Laporan akhir & Koordinator) yang belum punya penilai di skema.
- Batas plotting periode ditegakkan: setelah tanggalnya, plotting baru ditolak (ubah di Data Master › Periode).
- Tidak ada integrasi SIAKAD, notifikasi (ikon lonceng), "Lupa password", dan "Ingat saya" karena belum ada dukungan data/proses — tidak dibuat sebagai tiruan.
- `sertifikat.tanggal_terbit` bersifat NOT NULL pada skema Anda; draf diisi tanggal pembuatan dan ditimpa saat Terbit.
