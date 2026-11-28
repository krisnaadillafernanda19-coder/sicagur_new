<?php
/**
 * Konfigurasi Aplikasi - SICAGUR+ FITK
 * Sistem Informasi Calon Guru Terintegrasi Plus
 * Fakultas Ilmu Tarbiyah dan Keguruan (FITK) UIN Siber Syekh Nurjati Cirebon
 * 
 * Difokuskan sepenuhnya pada Pengenalan Lapangan Persekolahan (PLP)
 * Berdasarkan Juknis PLP FITK 2026 dan arahan pimpinan fakultas.
 */
date_default_timezone_set('Asia/Jakarta');

const APP_NAME = 'SICAGUR+ FITK';
const APP_TAGLINE = 'Sistem Informasi Calon Guru Terintegrasi Plus';
const APP_FAKULTAS = 'Fakultas Ilmu Tarbiyah dan Keguruan';
const APP_INSTITUSI = 'UIN Siber Syekh Nurjati Cirebon';
const APP_VERSION = '2.0.0-FITK-2026';

/** Nilai minimal untuk dinyatakan Lulus PLP: Kategori B (rentang 76 - 80) sesuai Juknis 2026 */
const NILAI_LULUS = 76.0;

/** Bobot historis untuk tampilan legacy; BUKAN bobot resmi Juknis PLP 2026. Jangan dipakai untuk finalisasi. */
const BOBOT_NILAI = ['DPL' => 0.5, 'Guru Pamong' => 0.5];

/**
 * 5 Aspek Penilaian Utama PLP (Juknis PLP FITK 2026 Halaman 16–19):
 * 1. Kompetensi Pedagogik (8 komponen RPP, Membuka, Strategi, Variasi, Bertanya, Media, Menutup, Evaluasi)
 * 2. Kompetensi Profesional (2 komponen Penguasaan & Penjelasan materi)
 * 3. Kompetensi Kepribadian (10 indikator sikap & etika)
 * 4. Kompetensi Sosial (4 komponen hubungan antarpersonal & KBM)
 * 5. Kegiatan Kependidikan (Portofolio Google Drive)
 */

/** Berkas wajib pendaftaran PLP */
const BERKAS_WAJIB = [
    'Kartu Tanda Mahasiswa' => ['ext' => ['pdf', 'jpg', 'jpeg'], 'max_mb' => 2, 'hint' => 'Format PDF/JPG, maksimum 2 MB'],
    'KRS Semester Berjalan' => ['ext' => ['pdf', 'jpg', 'jpeg'], 'max_mb' => 2, 'hint' => 'Format PDF/JPG, maksimum 2 MB'],
    'Transkrip Nilai Sementara' => ['ext' => ['pdf', 'jpg', 'jpeg'], 'max_mb' => 2, 'hint' => 'Format PDF/JPG, bukti lulus Microteaching min. B'],
    'Surat Persetujuan Orang Tua' => ['ext' => ['pdf', 'jpg', 'jpeg'], 'max_mb' => 2, 'hint' => 'Format PDF/JPG, bertanda tangan'],
    'Surat Keterangan Sehat' => ['ext' => ['pdf', 'jpg', 'jpeg'], 'max_mb' => 2, 'hint' => 'Format PDF/JPG dari klinik/dokter'],
    'Pas Foto Formal 3x4' => ['ext' => ['jpg', 'jpeg', 'png'], 'max_mb' => 1, 'hint' => 'JPG/PNG latar merah, busana formal'],
];

/** Pilihan jenis kegiatan logbook PLP harian */
const JENIS_KEGIATAN = [
    'Praktik Mengajar',
    'Observasi Kependidikan',
    'Penyusunan Perangkat Ajar / RPP',
    'Pendampingan Siswa / Bimbingan Belajar',
    'Administrasi Sekolah / Pengelolaan Kelas',
    'Kegiatan Ekstrakurikuler / Ko-kurikuler',
    'Pengabdian Kependidikan & Keagamaan',
    'Lainnya',
];

/** Maksimum jumlah pilihan lokasi per pendaftaran */
const MAX_PILIHAN_LOKASI = 3;

/** Maksimum durasi kegiatan per hari (jam) */
const MAX_DURASI_JAM = 12;

/**
 * Deteksi dan generate Base URL yang aman untuk akses Lokal dan LAN (Multi-Device)
 * Memungkinkan pengujian dari laptop atau smartphone lain di jaringan lokal yang sama.
 */
function get_base_url(): string
{
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    
    // Normalisasi subpath sistem
    $pos = strpos($scriptDir, '/sistem-plp-magang');
    if ($pos !== false) {
        $sub = substr($scriptDir, 0, $pos + strlen('/sistem-plp-magang'));
    } else {
        $sub = rtrim($scriptDir, '/');
    }
    return rtrim($protocol . $host . $sub, '/');
}

/**
 * Skema PLP resmi sesuai Juknis FITK 2026
 */
const SKEMA_PLP = [
    'reguler' => 'PLP Reguler (Sekolah Mitra Ciayumajakuning)',
    'rekognisi' => 'PLP Rekognisi (Bagi yang sudah mengajar/satuan kerja MoU)',
    'internasional' => 'PLP-KKN Terintegrasi Internasional (SILN Malaysia & Saudi Arabia)',
    'pjj' => 'PLP Jalur PJJ (Pendidikan Jarak Jauh / Mandiri Kemitraan)',
];
