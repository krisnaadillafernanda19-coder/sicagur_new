<?php
/**
 * Migrasi Database (ADITIF & IDEMPOTEN)
 * Sistem Informasi PLP dan Magang
 *
 * - Hanya MENAMBAH tabel/kolom/index/nilai ENUM. Tidak ada DROP, tidak ada RENAME,
 *   tidak ada perubahan foreign key yang sudah ada.
 * - Aman dijalankan berulang kali: setiap langkah dicek lebih dulu lewat information_schema
 *   (MySQL 8.0 tidak mendukung ADD COLUMN IF NOT EXISTS).
 *
 * Jalankan:  php database/migrate.php        (CLI)
 *      atau: buka  /database/migrate.php     (harus login sebagai admin)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$isCli = php_sapi_name() === 'cli';
if (!$isCli) {
    requireRole(ROLE_ADMIN, '../index.php');
    header('Content-Type: text/plain; charset=utf-8');
}

$pdo = getDbConnection();
if (!$pdo) {
    echo "Koneksi database gagal: " . (getDbError() ?? '') . PHP_EOL;
    exit(1);
}

function m_tableExists(PDO $p, string $t): bool {
    $s = $p->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $s->execute([$t]);
    return (int)$s->fetchColumn() > 0;
}
function m_colExists(PDO $p, string $t, string $c): bool {
    $s = $p->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$t, $c]);
    return (int)$s->fetchColumn() > 0;
}
function m_idxExists(PDO $p, string $t, string $i): bool {
    $s = $p->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
    $s->execute([$t, $i]);
    return (int)$s->fetchColumn() > 0;
}
function m_fkExists(PDO $p, string $t, string $fk): bool {
    $s = $p->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    $s->execute([$t, $fk]);
    return (int)$s->fetchColumn() > 0;
}
/** Ambil daftar nilai ENUM sebuah kolom */
function m_enumValues(PDO $p, string $t, string $c): array {
    $s = $p->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$t, $c]);
    $type = (string)$s->fetchColumn();
    preg_match_all("/'((?:[^']|'')*)'/", $type, $m);
    return array_map(fn($v) => str_replace("''", "'", $v), $m[1] ?? []);
}
/** Tambah kolom jika belum ada */
function m_addCol(PDO $p, string $t, string $c, string $def, ?string $after = null): string {
    if (m_colExists($p, $t, $c)) return "  = kolom {$t}.{$c} sudah ada";
    $p->exec("ALTER TABLE `{$t}` ADD COLUMN `{$c}` {$def}" . ($after ? " AFTER `{$after}`" : ''));
    return "  + kolom {$t}.{$c} ditambahkan";
}
/** Tambah nilai ENUM baru (nilai lama dipertahankan) */
function m_extendEnum(PDO $p, string $t, string $c, array $newVals, string $nullDefault): string {
    $cur = m_enumValues($p, $t, $c);
    $missing = array_values(array_diff($newVals, $cur));
    if (!$missing) return "  = enum {$t}.{$c} sudah lengkap";
    $all = array_merge($cur, $missing);
    $list = implode(',', array_map(fn($v) => $p->quote($v), $all));
    $p->exec("ALTER TABLE `{$t}` MODIFY COLUMN `{$c}` ENUM({$list}) COLLATE utf8mb4_unicode_ci {$nullDefault}");
    return "  + enum {$t}.{$c}: " . implode(', ', $missing);
}

$steps = [];

// ---------------------------------------------------------------- 1. Tabel baru
$steps['001 tabel periode'] = function (PDO $p) {
    if (m_tableExists($p, 'periode')) return ['  = tabel periode sudah ada'];
    $p->exec("CREATE TABLE `periode` (
      `id` int unsigned NOT NULL AUTO_INCREMENT,
      `nama` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
      `semester` enum('Ganjil','Genap') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Ganjil',
      `tahun_ajaran` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
      `tanggal_mulai` date NOT NULL,
      `tanggal_selesai` date NOT NULL,
      `batas_plotting` date DEFAULT NULL,
      `batas_finalisasi` date DEFAULT NULL,
      `target_hari_logbook` smallint unsigned NOT NULL DEFAULT '36',
      `target_dokumentasi` smallint unsigned NOT NULL DEFAULT '15',
      `is_active` tinyint(1) NOT NULL DEFAULT '0',
      `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_periode_nama` (`nama`),
      KEY `idx_periode_active` (`is_active`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return ['  + tabel periode dibuat'];
};

$steps['002 tabel program_studi'] = function (PDO $p) {
    if (m_tableExists($p, 'program_studi')) return ['  = tabel program_studi sudah ada'];
    $p->exec("CREATE TABLE `program_studi` (
      `id` int unsigned NOT NULL AUTO_INCREMENT,
      `kode` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
      `nama` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
      `fakultas` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
      `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_prodi_nama` (`nama`),
      UNIQUE KEY `uq_prodi_kode` (`kode`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Isi otomatis dari nilai program_studi yang sudah ada di data mahasiswa & dpl (bukan data dummy)
    $p->exec("INSERT IGNORE INTO program_studi (nama)
              SELECT DISTINCT TRIM(program_studi) FROM mahasiswa WHERE program_studi IS NOT NULL AND TRIM(program_studi) <> ''
              UNION
              SELECT DISTINCT TRIM(program_studi) FROM dpl WHERE program_studi IS NOT NULL AND TRIM(program_studi) <> ''");
    return ['  + tabel program_studi dibuat (diisi dari data existing)'];
};

$steps['003 tabel pengajuan_lokasi'] = function (PDO $p) {
    if (m_tableExists($p, 'pengajuan_lokasi')) return ['  = tabel pengajuan_lokasi sudah ada'];
    $p->exec("CREATE TABLE `pengajuan_lokasi` (
      `id` int unsigned NOT NULL AUTO_INCREMENT,
      `pendaftaran_id` int unsigned NOT NULL,
      `lokasi_id` int unsigned NOT NULL,
      `prioritas` tinyint unsigned NOT NULL DEFAULT '1',
      `status` enum('Diajukan','Disetujui','Ditolak','Dibatalkan') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Diajukan',
      `alasan` text COLLATE utf8mb4_unicode_ci,
      `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_pl_prioritas` (`pendaftaran_id`,`prioritas`),
      UNIQUE KEY `uq_pl_lokasi` (`pendaftaran_id`,`lokasi_id`),
      KEY `fk_pl_lokasi` (`lokasi_id`),
      CONSTRAINT `fk_pl_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
      CONSTRAINT `fk_pl_lokasi` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return ['  + tabel pengajuan_lokasi dibuat'];
};

$steps['004 tabel penilaian_detail'] = function (PDO $p) {
    if (m_tableExists($p, 'penilaian_detail')) return ['  = tabel penilaian_detail sudah ada'];
    $p->exec("CREATE TABLE `penilaian_detail` (
      `id` int unsigned NOT NULL AUTO_INCREMENT,
      `penilaian_id` int unsigned NOT NULL,
      `komponen` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
      `bobot` decimal(5,2) NOT NULL,
      `nilai` decimal(5,2) NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_pd_komponen` (`penilaian_id`,`komponen`),
      CONSTRAINT `fk_pd_penilaian` FOREIGN KEY (`penilaian_id`) REFERENCES `penilaian` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return ['  + tabel penilaian_detail dibuat'];
};

// ---------------------------------------------------------------- 2. Kolom & enum pada tabel existing
$steps['005 pendaftaran'] = function (PDO $p) {
    $o = [];
    $o[] = m_addCol($p, 'pendaftaran', 'periode_id', 'int unsigned DEFAULT NULL', 'lokasi_id');
    if (!m_fkExists($p, 'pendaftaran', 'fk_pendaftaran_periode')) {
        $p->exec("ALTER TABLE `pendaftaran` ADD KEY `fk_pendaftaran_periode` (`periode_id`),
                  ADD CONSTRAINT `fk_pendaftaran_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE");
        $o[] = '  + FK pendaftaran.periode_id -> periode.id';
    }
    $o[] = m_addCol($p, 'pendaftaran', 'ipk', 'decimal(3,2) DEFAULT NULL', 'catatan');
    $o[] = m_addCol($p, 'pendaftaran', 'sks_lulus', 'smallint unsigned DEFAULT NULL', 'ipk');
    $o[] = m_addCol($p, 'pendaftaran', 'alamat_domisili', 'text COLLATE utf8mb4_unicode_ci', 'sks_lulus');
    // lokasi_id menjadi nullable: pendaftaran dibuat SEBELUM lokasi dipilih (alur Figma). FK tidak berubah.
    $s = $p->prepare("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='pendaftaran' AND COLUMN_NAME='lokasi_id'");
    $s->execute();
    if ($s->fetchColumn() === 'NO') {
        $p->exec("ALTER TABLE `pendaftaran` MODIFY COLUMN `lokasi_id` int unsigned DEFAULT NULL");
        $o[] = '  + pendaftaran.lokasi_id kini nullable';
    } else {
        $o[] = '  = pendaftaran.lokasi_id sudah nullable';
    }
    $o[] = m_extendEnum($p, 'pendaftaran', 'status', ['Draf', 'Dibatalkan'], "NOT NULL DEFAULT 'Menunggu'");
    return $o;
};

$steps['006 lokasi'] = function (PDO $p) {
    return [
        m_addCol($p, 'lokasi', 'wilayah', 'varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'alamat'),
        m_extendEnum($p, 'lokasi', 'jenis_lokasi', ['Madrasah'], 'NOT NULL'),
    ];
};

$steps['007 berkas'] = function (PDO $p) {
    return [
        m_addCol($p, 'berkas', 'ukuran_file', 'int unsigned DEFAULT NULL', 'path_file'),
        m_extendEnum($p, 'berkas', 'status_verifikasi', ['Ditolak'], "NOT NULL DEFAULT 'Menunggu'"),
    ];
};

$steps['008 logbook'] = function (PDO $p) {
    return [
        m_addCol($p, 'logbook', 'jenis_kegiatan', 'varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'tanggal'),
        m_addCol($p, 'logbook', 'durasi_jam', 'decimal(4,1) DEFAULT NULL', 'jenis_kegiatan'),
        m_extendEnum($p, 'logbook', 'status_validasi', ['Draf', 'Perlu Revisi'], "NOT NULL DEFAULT 'Menunggu'"),
    ];
};

$steps['009 dokumentasi'] = function (PDO $p) {
    return [
        m_addCol($p, 'dokumentasi', 'judul', 'varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'logbook_id'),
        m_addCol($p, 'dokumentasi', 'tanggal_kegiatan', 'date DEFAULT NULL', 'judul'),
        m_addCol($p, 'dokumentasi', 'ukuran_file', 'int unsigned DEFAULT NULL', 'path_file'),
        m_addCol($p, 'dokumentasi', 'status_verifikasi', "enum('Menunggu','Terverifikasi') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu'", 'keterangan'),
    ];
};

$steps['010 bimbingan'] = function (PDO $p) {
    return [m_addCol($p, 'bimbingan', 'waktu', 'time DEFAULT NULL', 'tanggal')];
};

$steps['011 penilaian'] = function (PDO $p) {
    $o = [];
    $o[] = m_addCol($p, 'penilaian', 'status', "enum('Draf','Final') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Final'", 'catatan');
    if (!m_idxExists($p, 'penilaian', 'uq_penilaian_penempatan_jenis')) {
        $dup = (int)$p->query("SELECT COUNT(*) FROM (SELECT 1 FROM penilaian GROUP BY penempatan_id, jenis_penilai HAVING COUNT(*) > 1) d")->fetchColumn();
        if ($dup > 0) {
            $o[] = "  ! PERLU TINDAKAN MANUAL: ada {$dup} pasangan (penempatan, jenis_penilai) ganda di tabel penilaian. UNIQUE belum dibuat.";
        } else {
            $p->exec("ALTER TABLE `penilaian` ADD UNIQUE KEY `uq_penilaian_penempatan_jenis` (`penempatan_id`,`jenis_penilai`)");
            $o[] = '  + UNIQUE (penempatan_id, jenis_penilai) pada penilaian';
        }
    } else {
        $o[] = '  = UNIQUE penilaian sudah ada';
    }
    return $o;
};

$steps['012 penempatan (rekap nilai)'] = function (PDO $p) {
    return [
        m_addCol($p, 'penempatan', 'nilai_akhir', 'decimal(5,2) DEFAULT NULL', 'catatan'),
        m_addCol($p, 'penempatan', 'status_kelulusan', "enum('Belum Final','Lulus','Tidak Lulus') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Belum Final'", 'nilai_akhir'),
        m_addCol($p, 'penempatan', 'finalized_at', 'datetime DEFAULT NULL', 'status_kelulusan'),
    ];
};

$steps['013 users (foto profil)'] = function (PDO $p) {
    return [
        m_addCol($p, 'users', 'foto', 'varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'role')
    ];
};

$steps['014 tabel dpl_jadwal_slot'] = function (PDO $p) {
    if (m_tableExists($p, 'dpl_jadwal_slot')) return ['  = tabel dpl_jadwal_slot sudah ada'];
    $p->exec("CREATE TABLE `dpl_jadwal_slot` (
      `id` int unsigned NOT NULL AUTO_INCREMENT,
      `dpl_id` int unsigned NOT NULL,
      `tanggal` date NOT NULL,
      `jam_mulai` time NOT NULL,
      `jam_selesai` time NOT NULL,
      `kuota` smallint unsigned NOT NULL DEFAULT '1',
      `keterangan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
      `status` enum('Tersedia','Penuh','Ditutup') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Tersedia',
      `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `fk_slot_dpl` (`dpl_id`),
      CONSTRAINT `fk_slot_dpl` FOREIGN KEY (`dpl_id`) REFERENCES `dpl` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return ['  + tabel dpl_jadwal_slot dibuat'];
};

$steps['015 bimbingan (slot & status booking)'] = function (PDO $p) {
    $o = [];
    $o[] = m_addCol($p, 'bimbingan', 'slot_id', 'int unsigned DEFAULT NULL', 'pembimbing_id');
    $o[] = m_addCol($p, 'bimbingan', 'jam_selesai', 'time DEFAULT NULL', 'waktu');
    $o[] = m_extendEnum($p, 'bimbingan', 'status', ['Menunggu Konfirmasi', 'Disetujui', 'Ditolak'], "NOT NULL DEFAULT 'Terjadwal'");
    if (m_colExists($p, 'bimbingan', 'slot_id') && !m_fkExists($p, 'bimbingan', 'fk_bimbingan_slot')) {
        $p->exec("ALTER TABLE `bimbingan` ADD KEY `fk_bimbingan_slot` (`slot_id`),
                  ADD CONSTRAINT `fk_bimbingan_slot` FOREIGN KEY (`slot_id`) REFERENCES `dpl_jadwal_slot` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
        $o[] = '  + FK bimbingan.slot_id -> dpl_jadwal_slot.id';
    }
    return $o;
};

$steps['016 program_studi (prodi lengkap UINSSC)'] = function (PDO $p) {
    // Dipelihara untuk kompatibilitas riwayat migrasi
    return ['  = referensi prodi dasar diverifikasi'];
};

$steps['017 sinkronisasi fakultas & prodi resmi UINSSC'] = function (PDO $p) {
    $out = [];
    // 1. Tambah kolom fakultas pada mahasiswa dan dpl jika belum ada
    $out[] = m_addCol($p, 'mahasiswa', 'fakultas', 'varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'program_studi');
    $out[] = m_addCol($p, 'dpl', 'fakultas', 'varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'program_studi');

    // 2. Daftar 37 Program Studi Resmi UIN Siber Syekh Nurjati Cirebon (PMB 2026 & Direktori) + Pascasarjana
    $prodiResmi = [
        // FITK (Fakultas Ilmu Tarbiyah dan Keguruan)
        ['Pendidikan Agama Islam', 'PAI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Pendidikan Bahasa Arab', 'PBA', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Bahasa Inggris', 'TBI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris IPS', 'TIPS', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Matematika', 'TM', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Biologi', 'TBIO', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Pendidikan Guru Madrasah Ibtidaiyah', 'PGMI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Pendidikan Islam Anak Usia Dini', 'PIAUD', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Manajemen Pendidikan Islam', 'MPI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Bahasa Indonesia', 'TBIND', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Kimia', 'TKIM', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Tadris Fisika', 'TFIS', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Informatika', 'IF', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Matematika', 'MTK', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['PJJ Pendidikan Agama Islam', 'PJJ-PAI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['PJJ Pendidikan Bahasa Arab', 'PJJ-PBA', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['PJJ Pendidikan Guru Madrasah Ibtidaiyah', 'PJJ-PGMI', 'Fakultas Ilmu Tarbiyah dan Keguruan'],
        ['Pendidikan Profesi Guru', 'PPG', 'Fakultas Ilmu Tarbiyah dan Keguruan'],

        // FEBI (Fakultas Ekonomi dan Bisnis Islam)
        ['Perbankan Syariah', 'PBS', 'Fakultas Ekonomi dan Bisnis Islam'],
        ['Ekonomi Syariah', 'ES', 'Fakultas Ekonomi dan Bisnis Islam'],
        ['Akuntansi Syariah', 'AKS', 'Fakultas Ekonomi dan Bisnis Islam'],
        ['Pariwisata Syariah', 'PS', 'Fakultas Ekonomi dan Bisnis Islam'],
        ['Bioteknologi', 'BIOTEK', 'Fakultas Ekonomi dan Bisnis Islam'],

        // Fakultas Syariah
        ['Hukum Keluarga (Ahwal Syakhshiyyah)', 'HKI', 'Fakultas Syariah'],
        ['Hukum Ekonomi Syariah', 'HES', 'Fakultas Syariah'],
        ['Hukum Tata Negara', 'HTN', 'Fakultas Syariah'],
        ['Ilmu Falak', 'IFAL', 'Fakultas Syariah'],
        ['PJJ Hukum Keluarga', 'PJJ-HK', 'Fakultas Syariah'],

        // FDKI (Fakultas Dakwah dan Komunikasi Islam)
        ['Komunikasi dan Penyiaran Islam', 'KPI', 'Fakultas Dakwah dan Komunikasi Islam'],
        ['Pengembangan Masyarakat Islam', 'PMI', 'Fakultas Dakwah dan Komunikasi Islam'],
        ['Bimbingan dan Konseling Islam', 'BKI', 'Fakultas Dakwah dan Komunikasi Islam'],
        ['Sosiologi Agama', 'SA', 'Fakultas Dakwah dan Komunikasi Islam'],

        // FUA (Fakultas Ushuluddin dan Adab)
        ['Sejarah Peradaban Islam', 'SPI', 'Fakultas Ushuluddin dan Adab'],
        ['Akidah dan Filsafat Islam', 'AFI', 'Fakultas Ushuluddin dan Adab'],
        ['Ilmu Al-Qur\'an dan Tafsir', 'IAT', 'Fakultas Ushuluddin dan Adab'],
        ['Ilmu Hadis', 'IH', 'Fakultas Ushuluddin dan Adab'],
        ['Bahasa dan Sastra Arab', 'BSA', 'Fakultas Ushuluddin dan Adab'],
        ['Tasawuf dan Psikoterapi', 'TP', 'Fakultas Ushuluddin dan Adab'],
        ['PJJ Sejarah Peradaban Islam', 'PJJ-SPI', 'Fakultas Ushuluddin dan Adab'],

        // Pascasarjana (S2 & S3)
        ['Magister Pendidikan Agama Islam (S2)', 'S2-PAI', 'Pascasarjana'],
        ['PJJ Magister Pendidikan Agama Islam (S2)', 'PJJ-S2-PAI', 'Pascasarjana'],
        ['Magister Manajemen Pendidikan Islam (S2)', 'S2-MPI', 'Pascasarjana'],
        ['Magister Hukum Keluarga (S2)', 'S2-HK', 'Pascasarjana'],
        ['Magister Ekonomi Syariah (S2)', 'S2-ES', 'Pascasarjana'],
        ['Magister Pengembangan Masyarakat Islam (S2)', 'S2-PMI', 'Pascasarjana'],
        ['Magister Sejarah Peradaban Islam (S2)', 'S2-SPI', 'Pascasarjana'],
        ['Doktor Pendidikan Agama Islam (S3)', 'S3-PAI', 'Pascasarjana'],
        ['Doktor Hukum Keluarga Islam (S3)', 'S3-HKI', 'Pascasarjana'],
        ['Doktor Ekonomi Syariah (S3)', 'S3-ES', 'Pascasarjana'],
    ];

    // Sinkronisasi data ke tabel program_studi
    $stmt = $p->prepare("INSERT INTO program_studi (nama, kode, fakultas) VALUES (?, ?, ?)
                          ON DUPLICATE KEY UPDATE kode = VALUES(kode), fakultas = VALUES(fakultas)");
    $cnt = 0;
    foreach ($prodiResmi as [$nama, $kode, $fak]) {
        $stmt->execute([$nama, $kode, $fak]);
        $cnt++;
    }
    $out[] = "  + master program studi disinkronkan sesuai data resmi ({$cnt} program studi)";

    // Update alias jika ada nama prodi lama seperti 'Hukum Keluarga Islam' agar selaras dengan FITK / Fasya
    $p->exec("UPDATE program_studi SET fakultas = 'Fakultas Syariah' WHERE nama = 'Hukum Keluarga Islam'");
    $p->exec("UPDATE program_studi SET fakultas = 'Fakultas Ilmu Tarbiyah dan Keguruan' WHERE nama IN ('Informatika', 'Matematika')");

    // 3. Backfill data fakultas pada mahasiswa & DPL yang sudah ada
    $p->exec("UPDATE mahasiswa m
              JOIN program_studi ps ON ps.nama = m.program_studi
              SET m.fakultas = ps.fakultas
              WHERE m.fakultas IS NULL OR m.fakultas = ''");
    $p->exec("UPDATE dpl d
              JOIN program_studi ps ON ps.nama = d.program_studi
              SET d.fakultas = ps.fakultas
              WHERE d.fakultas IS NULL OR d.fakultas = ''");
    $out[] = "  + data fakultas pada profil mahasiswa & DPL eksisting berhasil diselaraskan";

    return $out;
};

$steps['018 sicagur_revisi_dan_pengembangan'] = function (PDO $p) {
    $out = [];

    // 1. Perluas role ENUM users untuk menampung 'mentor' dan 'mitra'
    $out[] = m_extendEnum($p, 'users', 'role', ['mentor', 'mitra'], "NOT NULL DEFAULT 'mahasiswa'");

    // 2. Kolom tambahan pada tabel mahasiswa
    $out[] = m_addCol($p, 'mahasiswa', 'status_ukt', "enum('Lunas','Belum Lunas','Menunggu Verifikasi') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu Verifikasi'", 'alamat');
    $out[] = m_addCol($p, 'pendaftaran', 'skema_plp', "varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PLP Reguler'", 'jenis_program');
    $out[] = m_addCol($p, 'mahasiswa', 'is_pjj', "tinyint(1) NOT NULL DEFAULT '0'", 'status_ukt');

    // 3. Kolom tambahan pada tabel lokasi (sekolah mitra)
    $out[] = m_addCol($p, 'lokasi', 'npsn', "varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'nama_lokasi');
    $out[] = m_addCol($p, 'lokasi', 'status_mou', "enum('Aktif','Proses','Belum Ada') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Aktif'", 'status');
    $out[] = m_addCol($p, 'lokasi', 'mitra_user_id', "int unsigned DEFAULT NULL", 'status_mou');
    $out[] = m_addCol($p, 'lokasi', 'kontak_person', "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'no_hp_pembimbing');
    $out[] = m_addCol($p, 'lokasi', 'email_sekolah', "varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'kontak_person');
    $out[] = m_addCol($p, 'lokasi', 'api_sync_status', "varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'Manual'", 'email_sekolah');

    // 4. Kolom tambahan pada pengajuan lokasi (alur PJJ & MoU mandiri)
    $out[] = m_addCol($p, 'pengajuan_lokasi', 'nama_sekolah_usulan', "varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'lokasi_id');
    $out[] = m_addCol($p, 'pengajuan_lokasi', 'jalur', "enum('Reguler','PJJ') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Reguler'", 'prioritas');
    $out[] = m_addCol($p, 'pengajuan_lokasi', 'status_mou', "enum('Belum Ada','Diajukan','Disetujui','Ditolak') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Belum Ada'", 'status');
    $out[] = m_addCol($p, 'pengajuan_lokasi', 'dokumen_mou', "varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'status_mou');
    $out[] = m_addCol($p, 'pengajuan_lokasi', 'catatan_admin', "text COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'dokumen_mou');

    // 5. Kolom Google Drive pada logbook dan dokumentasi (menggantikan upload foto fisik)
    $out[] = m_addCol($p, 'logbook', 'link_drive', "varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'solusi');
    $out[] = m_addCol($p, 'dokumentasi', 'link_drive', "varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL", 'path_file');

    // 6. Kolom publikasi dan nilai pada penempatan
    $out[] = m_addCol($p, 'penempatan', 'nilai_dpl', "decimal(5,2) DEFAULT NULL", 'catatan');
    $out[] = m_addCol($p, 'penempatan', 'nilai_pamong', "decimal(5,2) DEFAULT NULL", 'nilai_dpl');
    $out[] = m_addCol($p, 'penempatan', 'is_published', "tinyint(1) NOT NULL DEFAULT '0'", 'status_kelulusan');
    $out[] = m_addCol($p, 'penempatan', 'published_at', "datetime DEFAULT NULL", 'is_published');
    $out[] = m_addCol($p, 'penempatan', 'published_by', "int unsigned DEFAULT NULL", 'published_at');

    // 7. Tabel Profil Mentor (Pimpinan / Pejabat Fakultas)
    if (!m_tableExists($p, 'mentor')) {
        $p->exec("CREATE TABLE `mentor` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `user_id` int unsigned NOT NULL,
            `nip` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `nama` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `jabatan` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pejabat Fakultas',
            `no_hp` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `alamat` text COLLATE utf8mb4_unicode_ci,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_mentor_user` (`user_id`),
            UNIQUE KEY `uq_mentor_nip` (`nip`),
            CONSTRAINT `fk_mentor_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel mentor dibuat';
    }

    // 8. Tabel Penugasan Mentor ke Sekolah
    if (!m_tableExists($p, 'penugasan_mentor')) {
        $p->exec("CREATE TABLE `penugasan_mentor` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `mentor_id` int unsigned NOT NULL,
            `lokasi_id` int unsigned NOT NULL,
            `periode_id` int unsigned DEFAULT NULL,
            `target_kunjungan` tinyint unsigned NOT NULL DEFAULT '3',
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_penugasan_mentor_lokasi` (`mentor_id`,`lokasi_id`,`periode_id`),
            KEY `fk_pm_lokasi` (`lokasi_id`),
            KEY `fk_pm_periode` (`periode_id`),
            CONSTRAINT `fk_pm_mentor` FOREIGN KEY (`mentor_id`) REFERENCES `mentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_pm_lokasi` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_pm_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel penugasan_mentor dibuat';
    }

    // 9. Tabel Kunjungan Mentoring (3x Kunjungan per sekolah)
    if (!m_tableExists($p, 'kunjungan_mentoring')) {
        $p->exec("CREATE TABLE `kunjungan_mentoring` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `penugasan_id` int unsigned NOT NULL,
            `mentor_id` int unsigned NOT NULL,
            `lokasi_id` int unsigned NOT NULL,
            `periode_id` int unsigned DEFAULT NULL,
            `kunjungan_ke` tinyint unsigned NOT NULL,
            `tanggal_kunjungan` date NOT NULL,
            `catatan_mentoring` text COLLATE utf8mb4_unicode_ci NOT NULL,
            `link_drive` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `dokumentasi_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `status` enum('Terjadwal','Selesai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Selesai',
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_kunjungan_ke` (`penugasan_id`,`kunjungan_ke`),
            CONSTRAINT `fk_km_penugasan` FOREIGN KEY (`penugasan_id`) REFERENCES `penugasan_mentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel kunjungan_mentoring dibuat';
    }
    // 10. Tabel Persyaratan Prodi
    if (!m_tableExists($p, 'persyaratan_prodi')) {
        $p->exec("CREATE TABLE `persyaratan_prodi` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `program_studi` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
            `nama_persyaratan` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
            `deskripsi` text COLLATE utf8mb4_unicode_ci,
            `dokumen_template` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `jenis` enum('Akademik','Administrasi','Dokumen') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Dokumen',
            `is_wajib` tinyint(1) NOT NULL DEFAULT '1',
            `is_published` tinyint(1) NOT NULL DEFAULT '1',
            `berlaku_mulai` date DEFAULT NULL,
            `berlaku_sampai` date DEFAULT NULL,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_pp_prodi` (`program_studi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel persyaratan_prodi dibuat';
    }

    // 11. Tabel Pengumuman & Timeline Kegiatan
    if (!m_tableExists($p, 'pengumuman_timeline')) {
        $p->exec("CREATE TABLE `pengumuman_timeline` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `kategori` enum('Pengumuman','Timeline UKT','Timeline Pendaftaran','Timeline Penempatan','Jadwal Pembekalan','Jadwal Pelaksanaan','Jadwal Laporan','Jadwal Penilaian') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pengumuman',
            `judul` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
            `konten` text COLLATE utf8mb4_unicode_ci NOT NULL,
            `program_studi` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `tanggal_mulai` date DEFAULT NULL,
            `tanggal_selesai` date DEFAULT NULL,
            `is_published` tinyint(1) NOT NULL DEFAULT '1',
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_pt_kategori` (`kategori`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel pengumuman_timeline dibuat';
    }

    // 12. Tabel Arsip Berkas Administrator
    if (!m_tableExists($p, 'arsip_berkas')) {
        $p->exec("CREATE TABLE `arsip_berkas` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `kategori` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Lainnya',
            `judul` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
            `deskripsi` text COLLATE utf8mb4_unicode_ci,
            `periode_id` int unsigned DEFAULT NULL,
            `nama_file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
            `path_file` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
            `ukuran_file` int unsigned DEFAULT NULL,
            `tipe_file` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `uploaded_by` int unsigned DEFAULT NULL,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_ab_kategori` (`kategori`),
            KEY `idx_ab_periode` (`periode_id`),
            CONSTRAINT `fk_ab_periode` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel arsip_berkas dibuat';
    }

    // 13. Tabel Kelompok PLP
    if (!m_tableExists($p, 'kelompok_plp')) {
        $p->exec("CREATE TABLE `kelompok_plp` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `periode_id` int unsigned DEFAULT NULL,
            `lokasi_id` int unsigned NOT NULL,
            `nomor_kelompok` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
            `nama_kelompok` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
            `dpl_id` int unsigned DEFAULT NULL,
            `pamong_id` int unsigned DEFAULT NULL,
            `keterangan` text COLLATE utf8mb4_unicode_ci,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_kp_lokasi` (`lokasi_id`),
            KEY `idx_kp_dpl` (`dpl_id`),
            KEY `idx_kp_pamong` (`pamong_id`),
            CONSTRAINT `fk_kp_lokasi` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_kp_dpl` FOREIGN KEY (`dpl_id`) REFERENCES `dpl` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
            CONSTRAINT `fk_kp_pamong` FOREIGN KEY (`pamong_id`) REFERENCES `pamong` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel kelompok_plp dibuat';
    }

    // 14. Tabel Anggota Kelompok
    if (!m_tableExists($p, 'kelompok_anggota')) {
        $p->exec("CREATE TABLE `kelompok_anggota` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `kelompok_id` int unsigned NOT NULL,
            `mahasiswa_id` int unsigned NOT NULL,
            `jabatan` enum('Ketua','Anggota') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Anggota',
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_ka_mhs` (`kelompok_id`,`mahasiswa_id`),
            CONSTRAINT `fk_ka_kelompok` FOREIGN KEY (`kelompok_id`) REFERENCES `kelompok_plp` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_ka_mhs` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel kelompok_anggota dibuat';
    }

    // 15. Tabel Laporan Akhir PLP (Individu & Kelompok)
    if (!m_tableExists($p, 'laporan_plp')) {
        $p->exec("CREATE TABLE `laporan_plp` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `mahasiswa_id` int unsigned NOT NULL,
            `kelompok_id` int unsigned DEFAULT NULL,
            `jenis_laporan` enum('Individu','Kelompok') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Individu',
            `judul` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
            `file_laporan` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
            `ukuran_file` int unsigned DEFAULT NULL,
            `status_pemeriksaan` enum('Menunggu','Perlu Revisi','Disetujui') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu',
            `catatan_revisi` text COLLATE utf8mb4_unicode_ci,
            `diperiksa_oleh` int unsigned DEFAULT NULL,
            `tanggal_pengumpulan` date NOT NULL,
            `tanggal_pemeriksaan` datetime DEFAULT NULL,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_lp_mhs` (`mahasiswa_id`),
            KEY `idx_lp_kelompok` (`kelompok_id`),
            CONSTRAINT `fk_lp_mhs` FOREIGN KEY (`mahasiswa_id`) REFERENCES `mahasiswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_lp_kelompok` FOREIGN KEY (`kelompok_id`) REFERENCES `kelompok_plp` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel laporan_plp dibuat';
    }

    // 16. Struktur Master Rubrik Penilaian Juknis FITK 2026
    if (!m_tableExists($p, 'rubrik_penilaian')) {
        $p->exec("CREATE TABLE `rubrik_penilaian` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `nama_rubrik` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `kode_rubrik` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
            `program_studi` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `skala_maks` decimal(5,2) NOT NULL DEFAULT '4.00',
            `ambang_lulus` decimal(5,2) NOT NULL DEFAULT '76.00',
            `bobot_dpl` decimal(5,2) NOT NULL DEFAULT '50.00',
            `bobot_pamong` decimal(5,2) NOT NULL DEFAULT '50.00',
            `is_active` tinyint(1) NOT NULL DEFAULT '1',
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_rubrik_kode` (`kode_rubrik`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel rubrik_penilaian dibuat';
    }

    if (!m_tableExists($p, 'rubrik_aspek')) {
        $p->exec("CREATE TABLE `rubrik_aspek` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `rubrik_id` int unsigned NOT NULL,
            `nomor` int unsigned NOT NULL DEFAULT '1',
            `nama_aspek` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `bobot_persen` decimal(5,2) NOT NULL DEFAULT '20.00',
            `urutan` int unsigned NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            CONSTRAINT `fk_ra_rubrik` FOREIGN KEY (`rubrik_id`) REFERENCES `rubrik_penilaian` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel rubrik_aspek dibuat';
    }

    if (!m_tableExists($p, 'rubrik_komponen')) {
        $p->exec("CREATE TABLE `rubrik_komponen` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `aspek_id` int unsigned NOT NULL,
            `nomor` int unsigned NOT NULL DEFAULT '1',
            `nama_komponen` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `urutan` int unsigned NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            CONSTRAINT `fk_rk_aspek` FOREIGN KEY (`aspek_id`) REFERENCES `rubrik_aspek` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel rubrik_komponen dibuat';
    }

    if (!m_tableExists($p, 'rubrik_indikator')) {
        $p->exec("CREATE TABLE `rubrik_indikator` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `aspek_id` int unsigned NOT NULL,
            `komponen_id` int unsigned DEFAULT NULL,
            `nomor` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
            `nama_indikator` text COLLATE utf8mb4_unicode_ci NOT NULL,
            `urutan` int unsigned NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            CONSTRAINT `fk_ri_aspek` FOREIGN KEY (`aspek_id`) REFERENCES `rubrik_aspek` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_ri_komponen` FOREIGN KEY (`komponen_id`) REFERENCES `rubrik_komponen` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel rubrik_indikator dibuat';
    }

    if (!m_tableExists($p, 'penilaian_nilai_indikator')) {
        $p->exec("CREATE TABLE `penilaian_nilai_indikator` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `penilaian_id` int unsigned NOT NULL,
            `indikator_id` int unsigned NOT NULL,
            `skor` decimal(5,2) NOT NULL DEFAULT '0.00',
            `komentar` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_pni_penilaian_ind` (`penilaian_id`,`indikator_id`),
            CONSTRAINT `fk_pni_penilaian` FOREIGN KEY (`penilaian_id`) REFERENCES `penilaian` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_pni_indikator` FOREIGN KEY (`indikator_id`) REFERENCES `rubrik_indikator` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel penilaian_nilai_indikator dibuat';
    }

    if (!m_tableExists($p, 'audit_penilaian')) {
        $p->exec("CREATE TABLE `audit_penilaian` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `penempatan_id` int unsigned NOT NULL,
            `user_id` int unsigned NOT NULL,
            `aksi` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
            `keterangan` text COLLATE utf8mb4_unicode_ci,
            `waktu` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_ap_penempatan` (`penempatan_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $out[] = '  + tabel audit_penilaian dibuat';
    }

    // 17. Seed Data Rubrik Penilaian Resmi Juknis PLP FITK 2026
    $cekRubrik = (int)$p->query("SELECT COUNT(*) FROM rubrik_penilaian WHERE kode_rubrik = 'PLP_REGULER_2026'")->fetchColumn();
    if ($cekRubrik === 0) {
        $p->exec("INSERT INTO rubrik_penilaian (nama_rubrik, kode_rubrik, skala_maks, ambang_lulus, bobot_dpl, bobot_pamong, is_active)
                  VALUES ('Rubrik Penilaian PLP Reguler & Internasional FITK 2026', 'PLP_REGULER_2026', 4.00, 76.00, 50.00, 50.00, 0)");
        $rubrikId = (int)$p->lastInsertId();

        // Aspek 1: Pedagogik (Bobot 35%)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikId, 1, 'Kompetensi Pedagogik', 35.00, 1)");
        $aspekPedagogik = (int)$p->lastInsertId();

        // Komponen Pedagogik 1: RPP
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 1, 'Persiapan tertulis (RPP)', 1)");
        $k1 = (int)$p->lastInsertId();
        $indRPP = [
            'Kejelasan rumusan tujuan pembelajaran (tidak menimbulkan penafsiran ganda dan mengandung perilaku hasil belajar)',
            'Pemilihan materi ajar (sesuai dengan tujuan dan karakteristik peserta didik)',
            'Pengorganisasian materi ajar (keruntutan, sistematika materi dan kesesuaian dengan alokasi waktu)',
            'Pemilihan sumber/media pembelajaran (sesuai dengan tujuan, materi dan karakteristik peserta didik)',
            'Kejelasan skenario pembelajaran (langkah-langkah kegiatan pembelajaran: awal, inti, dan penutup)',
            'Kerincaian skenario pembelajaran (setiap langkah tercermin strategi/metode dan alokasi waktu pada setiap hari)',
            'Kesesuaian teknik dengan tujuan pembelajaran',
            'Kelengkapan instrumen (soal, kunci, pedoman penskoran)'
        ];
        $u = 1; foreach ($indRPP as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k1, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 2: Membuka Pelajaran
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 2, 'Keterampilan Membuka Pelajaran', 2)");
        $k2 = (int)$p->lastInsertId();
        $indBuka = [
            'Mengkondisikan kesiapan kelas dan kesiapan siswa',
            'Apersepsi',
            'Membangkitkan rasa ingin tahu siswa (motivasi)',
            'Menyampaikan tujuan/indikator yang ingin dicapai'
        ];
        $u = 1; foreach ($indBuka as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k2, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 3: Pendekatan & Strategi
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 3, 'Pendekatan dan Strategi Pembelajaran', 3)");
        $k3 = (int)$p->lastInsertId();
        $indStrat = [
            'Melaksanakan pembelajaran sesuai dengan kompetensi (tujuan) yang akan dicapai dan karakteristik siswa',
            'Melaksanakan pembelajaran secara urut',
            'Menguasai kelas',
            'Melaksanakan pembelajaran yang bersifat kontekstual',
            'Melaksanakan pembelajaran yang memungkinkan tumbuhnya kebiasaan positif',
            'Melaksanakan pembelajaran sesuai dengan alokasi waktu yang direncanakan',
            'Menumbuhkan partisipasi aktif siswa dalam pembelajaran',
            'Menunjukkan sifat terbuka terhadap respon siswa',
            'Menumbuhkan keceriaan dan antusias siswa dalam belajar',
            'Menggunakan variasi metode dan teknik pembelajaran sesuai dengan tujuan pembelajaran'
        ];
        $u = 1; foreach ($indStrat as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k3, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 4: Kualitas Variasi Stimulus
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 4, 'Kualitas Variasi Stimulus', 4)");
        $k4 = (int)$p->lastInsertId();
        $indStim = ['Gerak', 'Suara', 'Isyarat (gesture)', 'Gaya interaksi', 'Pemusatan perhatian', 'Pengalihan indera'];
        $u = 1; foreach ($indStim as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k4, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 5: Keterampilan Bertanya
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 5, 'Keterampilan Bertanya', 5)");
        $k5 = (int)$p->lastInsertId();
        $indTanya = [
            'Kejelasan substansi pertanyaan',
            'Pemberian acuan',
            'Teknik menuntun',
            'Pemberian kesempatan berfikir',
            'Pemindahan giliran (distribusi)',
            'Mengembangkan ide',
            'Sambutan dan antusias terhadap jawaban siswa'
        ];
        $u = 1; foreach ($indTanya as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k5, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 6: Penggunaan Media
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 6, 'Penggunaan Media/Alat Bantu Pembelajaran', 6)");
        $k6 = (int)$p->lastInsertId();
        $indMedia = [
            'Menunjukkan keterampilan dalam menggunakannya',
            'Menampilkan pesan yang menarik',
            'Kesesuaian dengan indikator dan bahan ajar',
            'Menggunakan media secara efektif dan efisien',
            'Melibatkan siswa dalam pemanfaatan media'
        ];
        $u = 1; foreach ($indMedia as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k6, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 7: Menutup Pelajaran
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 7, 'Keterampilan Menutup Pelajaran', 7)");
        $k7 = (int)$p->lastInsertId();
        $indTutup = [
            'Melakukan refleksi atau membuat rangkuman dengan melibatkan siswa',
            'Melaksanakan tindak lanjut dengan memberikan arahan, kegiatan atau tugas sebagai bagian remidi/pengayaan'
        ];
        $u = 1; foreach ($indTutup as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k7, (string)$u, $t, $u]); $u++; }

        // Komponen Pedagogik 8: Evaluasi Pembelajaran
        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekPedagogik, 8, 'Evaluasi Pembelajaran', 8)");
        $k8 = (int)$p->lastInsertId();
        $indEval = [
            'Ketepatan alat evaluasi',
            'Kesesuaian dengan indikator',
            'Memantau kemajuan belajar selama proses belajar',
            'Melakukan penilaian akhir sesuai dengan kompetensi (tujuan)'
        ];
        $u = 1; foreach ($indEval as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekPedagogik, $k8, (string)$u, $t, $u]); $u++; }

        // Aspek 2: Profesional (Bobot 25%)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikId, 2, 'Kompetensi Profesional', 25.00, 2)");
        $aspekProf = (int)$p->lastInsertId();

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekProf, 1, 'Kualitas Penguasaan Materi', 1)");
        $kp1 = (int)$p->lastInsertId();
        $indProf1 = [
            'Substansi materi',
            'Hubungan dengan pengetahuan yang relevan atau dengan realita (kontekstual)',
            'Menggunakan dalil, rumus, atau generalisasi',
            'Menyampaikan materi dengan jelas, sesuai dengan hierarki belajar dan karakteristik siswa'
        ];
        $u = 1; foreach ($indProf1 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekProf, $kp1, (string)$u, $t, $u]); $u++; }

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekProf, 2, 'Kualitas Penjelasan Materi', 2)");
        $kp2 = (int)$p->lastInsertId();
        $indProf2 = [
            'Bahasa',
            'Penggunaan contoh / ilustrasi / media',
            'Sistematika (pola induktif dan deduktif)'
        ];
        $u = 1; foreach ($indProf2 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekProf, $kp2, (string)$u, $t, $u]); $u++; }

        // Aspek 3: Kepribadian (Bobot 15%)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikId, 3, 'Kompetensi Kepribadian', 15.00, 3)");
        $aspekPribadi = (int)$p->lastInsertId();
        $indPribadi = [
            'Kepemimpinan', 'Tanggung jawab', 'Kematangan emosi', 'Sosialisasi diri',
            'Disiplin', 'Kerjasama', 'Kreativitas dan inovasi', 'Cara berbusana dan etiket',
            'Kebersihan', 'Intensitas bimbingan'
        ];
        $u = 1; foreach ($indPribadi as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekPribadi, (string)$u, $t, $u]); $u++; }

        // Aspek 4: Sosial (Bobot 15%)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikId, 4, 'Kompetensi Sosial', 15.00, 4)");
        $aspekSosial = (int)$p->lastInsertId();

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekSosial, 1, 'Membantu Mengembangkan Sikap Positif pada Diri Murid', 1)");
        $ks1 = (int)$p->lastInsertId();
        $indSos1 = [
            'Membantu siswa untuk menyadari kekuatan dan kelemahan diri sendiri',
            'Membantu siswa untuk menumbuhkan kepercayaan diri',
            'Membantu mengungkapkan buah pikiran dan perasaan siswa',
            'Menunjukkan sikap simpatik dan sensitif terhadap kesulitan siswa',
            'Menunjukkan sikap keramahan, penuh pengertian, dan kesadaran baik terhadap siswa'
        ];
        $u = 1; foreach ($indSos1 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekSosial, $ks1, (string)$u, $t, $u]); $u++; }

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekSosial, 2, 'Menampilkan Kegairahan dalam KBM', 2)");
        $ks2 = (int)$p->lastInsertId();
        $indSos2 = [
            'Menunjukkan kegairahan dalam mengajar',
            'Memberikan kesan kepada siswa bahwa ia menguasai materi dan cara mengajarkannya'
        ];
        $u = 1; foreach ($indSos2 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekSosial, $ks2, (string)$u, $t, $u]); $u++; }

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekSosial, 3, 'Mengelola Interaksi Perilaku di dalam Kelas', 3)");
        $ks3 = (int)$p->lastInsertId();
        $indSos3 = [
            'Mengembangkan hubungan pribadi yang sehat dan serasi',
            'Memberikan tuntutan agar interaksi antar siswa terpelihara dengan baik'
        ];
        $u = 1; foreach ($indSos3 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekSosial, $ks3, (string)$u, $t, $u]); $u++; }

        $p->exec("INSERT INTO rubrik_komponen (aspek_id, nomor, nama_komponen, urutan) VALUES ($aspekSosial, 4, 'Menunjukkan Sikap Positif dengan Guru, Karyawan, dan Kepala Sekolah', 4)");
        $ks4 = (int)$p->lastInsertId();
        $indSos4 = [
            'Menunjukkan sikap positif dan hormat pada sesama guru',
            'Menunjukkan sikap positif dan hormat pada karyawan sekolah',
            'Menunjukkan sikap positif dan hormat pada kepala sekolah'
        ];
        $u = 1; foreach ($indSos4 as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, ?, ?, ?, ?)")->execute([$aspekSosial, $ks4, (string)$u, $t, $u]); $u++; }

        // Aspek 5: Kegiatan Kependidikan (Bobot 10%)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikId, 5, 'Kegiatan Kependidikan & Portofolio', 10.00, 5)");
        $aspekKeg = (int)$p->lastInsertId();
        $indKeg = [
            'Kematangan persiapan (perencanaan tertulis, perlengkapan kegiatan, kualitas program)',
            'Efisiensi dan efektivitas pelaksanaan kegiatan di sekolah',
            'Kualitas kerja tim (kegiatan kelompok) atau kualitas kontribusi individu bagi masyarakat sekolah (diverifikasi via link Google Drive)'
        ];
        $u = 1; foreach ($indKeg as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekKeg, (string)$u, $t, $u]); $u++; }

        $out[] = '  + master rubrik PLP Reguler 2026 (5 aspek, 17 komponen, 53+ indikator) berhasil diinisialisasi';
    }

    // 18. Seed Rubrik Khusus MPI (Manajemen Pendidikan Islam)
    $cekMPI = (int)$p->query("SELECT COUNT(*) FROM rubrik_penilaian WHERE kode_rubrik = 'PLP_MPI_2026'")->fetchColumn();
    if ($cekMPI === 0) {
        $p->exec("INSERT INTO rubrik_penilaian (nama_rubrik, kode_rubrik, program_studi, skala_maks, ambang_lulus, bobot_dpl, bobot_pamong, is_active)
                  VALUES ('Rubrik Penilaian PLP Manajemen Pendidikan Islam (MPI) FITK 2026', 'PLP_MPI_2026', 'Manajemen Pendidikan Islam', 4.00, 76.00, 50.00, 50.00, 0)");
        $rubrikMpiId = (int)$p->lastInsertId();

        // Aspek 1: Kompetensi Personal (11 indikator)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikMpiId, 1, 'Kompetensi Personal', 30.00, 1)");
        $aspekPersonal = (int)$p->lastInsertId();
        $indPersonalMPI = [
            'Kemampuan sesuai Profesi/bidang Tata Kelola Administrasi Kepegawaian',
            'Kemampuan sesuai Profesi/bidang Tata Laksana Administrasi Kepegawaian',
            'Kemampuan dalam Berkreatifitas / Berinovasi',
            'Kemampuan Bersosialisasi / bermasyarakat',
            'Disiplin dalam Kehadiran',
            'Disiplin dalam Beribadah',
            'Kerapihan dalam Berpakaian / berbusana',
            'Kesopanan dalam Bertutur Kata',
            'Kebersihan di Lingkungan Kerja',
            'Berkontribusi dalam Pekerjaan',
            'Intensitas Bimbingan'
        ];
        $u = 1; foreach ($indPersonalMPI as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekPersonal, (string)$u, $t, $u]); $u++; }

        // Aspek 2: Kompetensi Sosial (13 indikator)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikMpiId, 2, 'Kompetensi Sosial', 30.00, 2)");
        $aspekSosialMPI = (int)$p->lastInsertId();
        $indSosialMPI = [
            'Kemampuan sesuai Profesi/bidang Tata Kelola Administrasi Kepegawaian',
            'Kemampuan sesuai Profesi/bidang Tata Laksana Administrasi Kepegawaian',
            'Kemampuan dalam mengoperasionalkan Komputer dan Sejenisnya',
            'Tanggung Jawab dalam Menjalankan Tugas',
            'Kerapihan dan Keindahan dalam Melaksanakan Tugas dan Kewajiban',
            'Kemampuan Bersosialisasi / bermasyarakat',
            'Disiplin dalam Kehadiran (sehari-hari ataupun pertemuan terjadwal)',
            'Disiplin dalam Beribadah (utamanya shalat fardhu)',
            'Kerapihan dan keserasian dalam Berpakaian',
            'Kesopanan dalam Bertutur Kata',
            'Kebersihan di Lingkungan Kerja',
            'Berpartisipasi/berkontribusi dalam Pekerjaan',
            'Intensif dalam Berkomunikasi/Konsultasi Tata Kelola & Tata Laksana Kepegawaian'
        ];
        $u = 1; foreach ($indSosialMPI as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekSosialMPI, (string)$u, $t, $u]); $u++; }

        // Aspek 3: Nilai Pelaporan PPM (5 indikator)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikMpiId, 3, 'Nilai Pelaporan Hasil PPM', 20.00, 3)");
        $aspekLaporMPI = (int)$p->lastInsertId();
        $indLaporMPI = [
            'Kejelasan dan Kesesuaian Isi Laporan dengan data Instansi',
            'Kesesuaian dengan TUPOKSI dan Kinerja Pimpinan/SATKER',
            'Kualitas Bahasa dalam pelaporan',
            'Sistematika Penulisan',
            'Ketepatan dalam penarikan kesimpulan dan rekomendasi'
        ];
        $u = 1; foreach ($indLaporMPI as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekLaporMPI, (string)$u, $t, $u]); $u++; }

        // Aspek 4: Ujian Hasil PPM (3 indikator)
        $p->exec("INSERT INTO rubrik_aspek (rubrik_id, nomor, nama_aspek, bobot_persen, urutan) VALUES ($rubrikMpiId, 4, 'Nilai Ujian Hasil PLP / PPM', 20.00, 4)");
        $aspekUjiMPI = (int)$p->lastInsertId();
        $indUjiMPI = [
            'Sikap dan penampilan (maks. 20 poin)',
            'Kemampuan menjawab pertanyaan penguji (maks. 40 poin)',
            'Penguasaan materi laporan PLP/PPM (maks. 40 poin)'
        ];
        $u = 1; foreach ($indUjiMPI as $t) { $p->prepare("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator, urutan) VALUES (?, NULL, ?, ?, ?)")->execute([$aspekUjiMPI, (string)$u, $t, $u]); $u++; }

        $out[] = '  + master rubrik khusus Jurusan MPI FITK 2026 berhasil diinisialisasi';
    }

    // 19. Seed Persyaratan Default Prodi FITK (Juknis 2026)
    $cekPersyaratan = (int)$p->query("SELECT COUNT(*) FROM persyaratan_prodi")->fetchColumn();
    if ($cekPersyaratan === 0) {
        $prodiList = [
            'Pendidikan Agama Islam', 'Pendidikan Bahasa Arab', 'Tadris Bahasa Inggris',
            'Tadris IPS', 'Tadris Matematika', 'Tadris Biologi', 'Pendidikan Guru Madrasah Ibtidaiyah',
            'Pendidikan Islam Anak Usia Dini', 'Manajemen Pendidikan Islam', 'Tadris Bahasa Indonesia',
            'Tadris Kimia', 'Tadris Fisika', 'Informatika', 'Matematika',
            'PJJ Pendidikan Agama Islam', 'PJJ Pendidikan Bahasa Arab', 'PJJ Pendidikan Guru Madrasah Ibtidaiyah'
        ];
        $syaratStandar = [
            ['Kelulusan Mata Kuliah Microteaching (Min. Nilai B / 76-80)', 'Mahasiswa telah menyelesaikan mata kuliah Microteaching dengan nilai minimal 76 (B) sesuai Juknis PLP FITK 2026.', 'Akademik', 1],
            ['Kelulusan Praktik Ibadah & PPTQ (Baca Tulis Al-Qur\'an)', 'Bukti sertifikat/keterangan lulus tes kemampuan Baca Tulis Al-Qur\'an dan Praktik Ibadah dari Ma\'had / Lembaga UINSSC.', 'Akademik', 1],
            ['KRS Semester Berjalan & Beban SKS Minimal 100 SKS', 'Mahasiswa aktif semester 6 ke atas dan telah menempuh minimal 100 SKS.', 'Akademik', 1],
            ['Surat Keterangan Sehat dan Izin Orang Tua', 'Surat keterangan sehat dari instansi medis resmi dan lembar persetujuan orang tua/wali.', 'Dokumen', 1],
            ['Khusus PLP Rekognisi: SK Mengajar / Surat Tugas dari Sekolah', 'Bagi mahasiswa skema Rekognisi, wajib melampirkan SK aktif mengajar dari Kepala Madrasah/Sekolah minimal 1 tahun berjalan.', 'Dokumen', 0],
            ['Khusus PLP PJJ: Dokumen Kerjasama / Draft MoU Sekolah Tujuan', 'Bagi mahasiswa jalur PJJ yang mengusulkan sekolah mandiri, wajib mengunggah lembar konfirmasi/MoU kerjasama sekolah.', 'Dokumen', 0]
        ];

        $insSyarat = $p->prepare("INSERT INTO persyaratan_prodi (program_studi, nama_persyaratan, deskripsi, jenis, is_wajib, is_published) VALUES (?, ?, ?, ?, ?, 1)");
        foreach ($prodiList as $prodi) {
            foreach ($syaratStandar as [$namaS, $deskS, $jnsS, $wjbS]) {
                $insSyarat->execute([$prodi, $namaS, $deskS, $jnsS, $wjbS]);
            }
        }
        $out[] = '  + data persyaratan resmi prodi FITK berhasil diinisialisasi';
    }

    // Jadwal kegiatan dan akun Mentor/Mitra harus berasal dari administrator/data resmi.
    // Tidak ada seed akun dengan kata sandi default atau agenda tanpa verifikasi fakultas.

    return $out;
};

$steps['046 bridge_api_v2_fields'] = function (PDO $p) {
    $out = [];
    // Kolom pendukung integrasi Bridge API v2 (Auth & Profil) UIN Siber Syekh Nurjati Cirebon
    $out[] = m_addCol($p, 'users', 'auth_provider', "varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local'", 'is_active');
    $out[] = m_addCol($p, 'mahasiswa', 'tahun_masuk', 'int unsigned DEFAULT NULL', 'semester');
    $out[] = m_addCol($p, 'mahasiswa', 'status_akademik', "varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'AKTIF'", 'status_ukt');
    $out[] = m_addCol($p, 'dpl', 'nip', 'varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'nidn');
    $out[] = m_addCol($p, 'dpl', 'gelar_depan', 'varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'nip');
    $out[] = m_addCol($p, 'dpl', 'gelar_belakang', 'varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'gelar_depan');
    $out[] = m_addCol($p, 'dpl', 'email_kampus', 'varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'alamat');
    $out[] = m_addCol($p, 'dpl', 'status_kepegawaian', 'varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'email_kampus');
    return $out;
};

$steps['047 missing_runtime_fields'] = function (PDO $p) {
    return [
        m_addCol($p, 'users', 'must_change_password', "tinyint(1) NOT NULL DEFAULT '0'", 'is_active'),
        m_addCol($p, 'kunjungan_mentoring', 'link_drive', 'varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'catatan_mentoring'),
        m_addCol($p, 'pengajuan_lokasi', 'alasan', 'text COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'status'),
    ];
};



// ---------------------------------------------------------------- Eksekusi
$pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `nama` varchar(100) NOT NULL PRIMARY KEY,
  `applied_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

echo "== Migrasi db_plp_magang ==" . PHP_EOL;
$fail = 0;
foreach ($steps as $name => $fn) {
    echo "[{$name}]" . PHP_EOL;
    try {
        foreach ($fn($pdo) as $line) echo $line . PHP_EOL;
        $pdo->prepare("INSERT INTO schema_migrations (nama) VALUES (?) ON DUPLICATE KEY UPDATE applied_at = CURRENT_TIMESTAMP")->execute([$name]);
    } catch (Throwable $e) {
        $fail++;
        echo "  ! GAGAL: " . $e->getMessage() . PHP_EOL;
    }
}
echo PHP_EOL . ($fail ? "Selesai dengan {$fail} kegagalan." : "Selesai. Semua langkah berhasil.") . PHP_EOL;
exit($fail ? 1 : 0);
