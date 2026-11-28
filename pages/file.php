<?php
/**
 * Unduh/tampilkan berkas upload dengan kontrol akses per role.
 *   ?t=berkas|dokumentasi|sertifikat&id=ID[&dl=1]
 * Folder uploads/ tidak dapat diakses langsung; semua akses lewat file ini.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin('../index.php');

$type = get('t');
$id = get_int('id');
$role = getCurrentRole();
$uid = (int)getCurrentUser()['id'];

$row = null;
$allowed = false;

if ($type === 'berkas') {
    $row = q_one("SELECT b.nama_file, b.path_file, m.user_id AS mhs_user,
                    (SELECT d.user_id FROM penempatan pt JOIN dpl d ON d.id = pt.dpl_id WHERE pt.pendaftaran_id = b.pendaftaran_id AND pt.status <> 'Dibatalkan' LIMIT 1) AS dpl_user
                  FROM berkas b JOIN pendaftaran pd ON pd.id = b.pendaftaran_id JOIN mahasiswa m ON m.id = pd.mahasiswa_id WHERE b.id = ?", [$id]);
    if ($row) {
        $allowed = $role === ROLE_ADMIN || ($role === ROLE_MAHASISWA && (int)$row['mhs_user'] === $uid) || ($role === ROLE_DPL && (int)$row['dpl_user'] === $uid);
    }
} elseif ($type === 'dokumentasi') {
    $row = q_one("SELECT dk.nama_file, dk.path_file, m.user_id AS mhs_user, d.user_id AS dpl_user, pm.user_id AS pamong_user
                  FROM dokumentasi dk JOIN logbook lg ON lg.id = dk.logbook_id JOIN penempatan pt ON pt.id = lg.penempatan_id
                  JOIN mahasiswa m ON m.id = pt.mahasiswa_id LEFT JOIN dpl d ON d.id = pt.dpl_id LEFT JOIN pamong pm ON pm.id = pt.pamong_id
                  WHERE dk.id = ?", [$id]);
    if ($row) {
        $allowed = $role === ROLE_ADMIN || ($role === ROLE_MAHASISWA && (int)$row['mhs_user'] === $uid)
            || ($role === ROLE_DPL && (int)$row['dpl_user'] === $uid) || ($role === ROLE_PAMONG && (int)$row['pamong_user'] === $uid);
    }
} elseif ($type === 'sertifikat') {
    $row = q_one("SELECT s.nama_file, s.path_file, s.status, m.user_id AS mhs_user FROM sertifikat s JOIN penempatan pt ON pt.id = s.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id WHERE s.id = ?", [$id]);
    if ($row) {
        $allowed = $role === ROLE_ADMIN || ($role === ROLE_MAHASISWA && (int)$row['mhs_user'] === $uid && $row['status'] === 'Terbit');
    }
} elseif ($type === 'laporan') {
    $row = q_one("SELECT lp.judul AS nama_file, lp.file_laporan AS path_file,
                    m.user_id AS mhs_user,
                    (SELECT d.user_id FROM penempatan pt JOIN dpl d ON d.id = pt.dpl_id
                     WHERE pt.mahasiswa_id = lp.mahasiswa_id AND pt.status <> 'Dibatalkan' LIMIT 1) AS dpl_user
                  FROM laporan_plp lp JOIN mahasiswa m ON m.id = lp.mahasiswa_id WHERE lp.id = ?", [$id]);
    if ($row) {
        $allowed = $role === ROLE_ADMIN
            || ($role === ROLE_MAHASISWA && (int)$row['mhs_user'] === $uid)
            || ($role === ROLE_DPL     && (int)$row['dpl_user'] === $uid);
        // path_file berisi nama file saja (tidak ada 'uploads/laporan/'), bangun path lengkap
        if ($allowed && $row['path_file'] && !str_starts_with($row['path_file'], 'uploads/')) {
            $row['path_file'] = 'uploads/laporan/' . $row['path_file'];
        }
        // Buat nama file display yang aman dengan ekstensi yang sesuai
        $ext = pathinfo($row['path_file'], PATHINFO_EXTENSION) ?: 'pdf';
        if (!empty($row['nama_file'])) {
            if (!str_ends_with(strtolower($row['nama_file']), '.' . strtolower($ext))) {
                $row['nama_file'] .= '.' . $ext;
            }
        } else {
            $row['nama_file'] = basename($row['path_file']);
        }
    }
} elseif ($type === 'profil') {
    $u = q_one("SELECT id, foto FROM users WHERE id = ?", [$id]);
    if ($u && !empty($u['foto'])) {
        $row = ['nama_file' => 'foto_profil.jpg', 'path_file' => $u['foto']];
        $allowed = isLoggedIn(); // Semua pengguna terotentikasi dapat melihat foto profil
    }
}

if (!$row || !$allowed || empty($row['path_file'])) {
    http_response_code(404);
    echo 'Berkas tidak ditemukan atau Anda tidak berhak mengaksesnya.';
    exit;
}

$full = realpath(__DIR__ . '/../' . $row['path_file']);
$root = realpath(UPLOAD_ROOT);
if (!$full || !$root || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    echo 'File fisik tidak ditemukan di server.';
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream';
$allowedMimes = [
    'application/pdf',
    'image/jpeg',
    'image/png',
    'application/msword',
    'application/vnd.ms-office',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/zip', // docx kadang terdeteksi sebagai zip
    'application/x-zip-compressed',
];
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(415);
    exit;
}
$disp = get('dl') === '1' ? 'attachment' : 'inline';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: ' . $disp . '; filename="' . rawurlencode(safe_display_name($row['nama_file'])) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($full);
exit;
