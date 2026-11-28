<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin('../index.php');

$id = get_int('id');
$role = getCurrentRole();
if ($id < 1 || !in_array($role, [ROLE_ADMIN, ROLE_MAHASISWA], true)) {
    http_response_code(404);
    exit('Template tidak ditemukan.');
}

$row = q_one('SELECT id, program_studi, is_published, dokumen_template FROM persyaratan_prodi WHERE id = ?', [$id]);
if (!$row || empty($row['dokumen_template'])) {
    http_response_code(404);
    exit('Template tidak ditemukan.');
}

if ($role === ROLE_MAHASISWA) {
    $m = profil_mahasiswa();
    if (!$m || (int) $row['is_published'] !== 1 ||
        !in_array($row['program_studi'], ['Semua', $m['program_studi']], true)) {
        http_response_code(404);
        exit('Template tidak ditemukan.');
    }
}

$path = (string) $row['dokumen_template'];
$root = realpath(UPLOAD_ROOT . '/templates');
$full = realpath(__DIR__ . '/../' . $path);
if (!$root || !$full || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    exit('Template tidak ditemukan.');
}

$ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
if (!in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip'], true)) {
    http_response_code(415);
    exit('Format template tidak didukung.');
}
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="template-plp-' . (int)$row['id'] . '.' . $ext . '"');
header('Content-Length: ' . filesize($full));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($full);
exit;
