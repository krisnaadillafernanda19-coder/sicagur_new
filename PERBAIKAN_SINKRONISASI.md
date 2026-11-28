# Perbaikan sinkronisasi SICAGUR+ FITK

## Perbaikan dalam paket ini
- Melengkapi URL dashboard dan menu Mentor (5 halaman) serta Mitra (6 halaman) yang sebelumnya menunjuk file yang tidak ada.
- Membatasi data sekolah berdasarkan penugasan mentor atau akun Mitra.
- Melengkapi pencatatan kunjungan mentor (catatan dan tanggal, maksimum 3 kunjungan berbeda per sekolah). Upload dokumentasi mentoring **belum** ditambahkan dan harus diuji terpisah.
- Memperbaiki variabel rubrik tidak terdefinisi pada halaman nilai mahasiswa.
- Menyembunyikan nilai final dan sertifikat dari tampilan mahasiswa sampai status is_published aktif.
- Menghilangkan fallback yang menganggap UKT lunas ketika status kosong dan memperbaiki default migration baru.
- Menambah pemeriksaan kesiapan tabel untuk modul SICAGUR baru.
- Menonaktifkan aktivasi otomatis rubrik contoh yang bobotnya belum ditetapkan resmi (hanya untuk database yang belum menjalankan migrasi tersebut). Bobot tersimpan pada database lama tidak disentuh.

## Penting: batas pengujian
- Lint PHP diperiksa, tetapi koneksi ke MySQL lokal pengguna dan integrasi API akademik tidak tersedia dalam lingkungan audit. Karena itu, alur runtime lintas role tidak dapat dijamin bebas masalah.
- Sistem lama memiliki dua jalur penilaian (`simpan_penilaian` dan `simpan_penilaian_juknis`) yang perlu konsolidasi setelah bobot resmi divalidasi. Perubahan berisiko tinggi terhadap data penilaian tidak dilakukan otomatis.
- Status UKT pada baris yang sudah ada harus diverifikasi menggunakan API resmi, terutama jika migrasi sebelumnya memberi default `Lunas`.
- Jalankan `php database/migrate.php` pada database yang sudah dibackup.
