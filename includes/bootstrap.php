<?php
/**
 * Bootstrap halaman portal: memuat helper, layanan, layout, dan proteksi role.
 */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/layout.php';

ensure_upload_protection();

/** Proteksi halaman berdasarkan role */
function ensure_migrated(): void
{
    if (!empty($_SESSION['_migrated']))
        return;
    $need = ['periode', 'program_studi', 'pengajuan_lokasi', 'penilaian_detail', 'dpl_jadwal_slot', 'mentor', 'penugasan_mentor', 'kunjungan_mentoring', 'persyaratan_prodi', 'pengumuman_timeline', 'kelompok_plp', 'laporan_plp', 'rubrik_penilaian'];
    $ada = q_all("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . implode("','", $need) . "')");
    if (count($ada) === count($need)) {
        $_SESSION['_migrated'] = true;
        return;
    }
    http_response_code(503);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Database belum siap</title><body style="font-family:system-ui;max-width:640px;margin:60px auto;line-height:1.6">'
        . '<h2>Database belum diperbarui</h2><p>Struktur database belum lengkap (tabel baru belum dibuat). Buka Terminal Laragon di folder project, lalu jalankan:</p>'
        . '<pre style="background:#f4f6f5;padding:14px;border-radius:8px">php database/migrate.php</pre>'
        . '<p>Setelah itu muat ulang halaman ini. Untuk mencoba dengan akun uji, jalankan juga <code>php database/seed_users.php</code> dan <code>php database/seed_profil_uji.php</code>.</p></body>';
    exit;
}

function guard(string $role): array
{
    requireRole($role);

    if (in_array($role, [ROLE_MITRA, ROLE_PAMONG, ROLE_MENTOR], true)) {
        $user = getCurrentUser();
        $wajibGanti = (int) q_val('SELECT must_change_password FROM users WHERE id = ?', [$user['id']]);
        $path = parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '';
        if ($wajibGanti === 1 && !str_ends_with($path, '/pages/' . $role . '/profil.php')) {
            header('Location: profil.php?mode=password');
            exit;
        }
    }

    ensure_migrated();
    sync_penempatan_status();
    return getCurrentUser();
}

/** Guard khusus mahasiswa: pastikan profil mahasiswa tersedia dan berasal dari FITK */
function mhs_guard(string $active = 'index.php'): array
{
    guard(ROLE_MAHASISWA);
    $m = profil_mahasiswa();
    if (!$m)
        profile_missing_notice(ROLE_MAHASISWA, $active);
    if (!is_mahasiswa_fitk($m)) {
        logoutUser();
        $_SESSION['auth_error'] = 'Mohon maaf, sistem SICAGUR+ hanya diperuntukkan bagi mahasiswa Fakultas Ilmu Tarbiyah dan Keguruan (FITK).';
        header('Location: ' . app_url('index.php'));
        exit;
    }
    return $m;
}

/** Guard khusus DPL / Guru Pamong */
function dpl_guard(string $active = 'index.php'): array
{
    guard(ROLE_DPL);
    $d = profil_dpl();
    if (!$d)
        profile_missing_notice(ROLE_DPL, $active);
    return $d;
}
function pamong_guard(string $active = 'index.php'): array
{
    guard(ROLE_PAMONG);
    $p = profil_pamong();
    if (!$p)
        profile_missing_notice(ROLE_PAMONG, $active);
    return $p;
}

/** Daftar mahasiswa yang dibimbing (kolom: dpl_id atau pamong_id) */
function mahasiswa_bimbingan(string $col, int $profId, string $q = ''): array
{
    if (!in_array($col, ['dpl_id', 'pamong_id'], true))
        return [];
    $params = [$profId];
    $W = "pt.{$col} = ? AND pt.status <> 'Dibatalkan'";
    if ($q !== '') {
        $W .= ' AND (u.nama LIKE ? OR m.nim LIKE ?)';
        array_push($params, "%{$q}%", "%{$q}%");
    }
    return q_all("SELECT pt.id AS pt_id, pt.status AS pt_status, pt.tanggal_mulai, pt.tanggal_selesai, pt.nilai_akhir, pt.status_kelulusan, u.nama, m.nim, m.program_studi, m.no_hp,
        l.nama_lokasi, ud.nama AS dpl_nama, up.nama AS pamong_nama,
        (SELECT COUNT(*) FROM logbook x WHERE x.penempatan_id = pt.id AND x.status_validasi = 'Disetujui') AS log_ok,
        (SELECT COUNT(*) FROM logbook x WHERE x.penempatan_id = pt.id AND x.status_validasi = 'Menunggu') AS log_wait,
        (SELECT COUNT(*) FROM logbook x WHERE x.penempatan_id = pt.id AND x.status_validasi <> 'Draf') AS log_total,
        (SELECT MAX(x.tanggal) FROM logbook x WHERE x.penempatan_id = pt.id AND x.status_validasi <> 'Draf') AS log_terakhir,
        (SELECT COUNT(*) FROM dokumentasi dk JOIN logbook x ON x.id = dk.logbook_id WHERE x.penempatan_id = pt.id) AS dok_n
      FROM penempatan pt JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id JOIN lokasi l ON l.id = pt.lokasi_id
      LEFT JOIN dpl d ON d.id = pt.dpl_id LEFT JOIN users ud ON ud.id = d.user_id LEFT JOIN pamong pm ON pm.id = pt.pamong_id LEFT JOIN users up ON up.id = pm.user_id
      WHERE {$W} ORDER BY u.nama", $params);
}