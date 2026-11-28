<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);
$id = get_int('id');
$row = q_one('SELECT nama_file, path_file FROM arsip_berkas WHERE id = ?', [$id]);
if (!$row) {
    http_response_code(404);
    exit('Arsip tidak ditemukan.');
}
$root = realpath(UPLOAD_ROOT . '/arsip');
$file = realpath(__DIR__ . '/../../' . (string) $row['path_file']);
if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
    http_response_code(404);
    exit('File arsip tidak ditemukan.');
}
$name = safe_display_name((string) $row['nama_file']);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
exit;
