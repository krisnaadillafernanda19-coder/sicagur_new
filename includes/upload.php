<?php
/**
 * Upload file aman: validasi error PHP, ukuran, ekstensi, MIME type nyata (finfo),
 * validasi gambar (getimagesize), dan nama file acak yang aman.
 */
const UPLOAD_ROOT = __DIR__ . '/../uploads';

const MIME_WHITELIST = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'doc'  => ['application/msword', 'application/vnd.ms-office'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
];

/** Bersihkan nama asli file untuk ditampilkan (bukan untuk disimpan sebagai path) */
function safe_display_name(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[^\p{L}\p{N}\.\-_ ]/u', '', $name) ?? '';
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
    return mb_substr($name !== '' ? $name : 'berkas', 0, 200);
}

/**
 * @param array  $file   elemen $_FILES
 * @param string $subdir 'berkas' | 'dokumentasi' | 'sertifikat'
 * @param array  $rule   ['ext'=>[...], 'max_mb'=>n]
 * @return array{ok:bool,error:?string,nama_file?:string,path_file?:string,ukuran?:int}
 */
const FOTO_PROFIL_RULE = ['ext' => ['jpg', 'jpeg', 'png'], 'max_mb' => 2, 'hint' => 'Format JPG/PNG, maksimum 2 MB'];

function save_upload(array $file, string $subdir, array $rule, string $prefix = 'f'): array
{
    if (!in_array($subdir, ['berkas', 'dokumentasi', 'sertifikat', 'profil', 'laporan', 'arsip'], true)) {
        return ['ok' => false, 'error' => 'Tujuan upload tidak valid.'];
    }
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) {
        $m = match ($err) {
            UPLOAD_ERR_NO_FILE => 'Pilih berkas terlebih dahulu.',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas melebihi batas server.',
            default => 'Upload gagal (kode ' . (int)$err . ').',
        };
        return ['ok' => false, 'error' => $m];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Berkas tidak valid.'];
    }
    $size = (int)$file['size'];
    // Mendukung 'max' (bytes) atau 'max_mb' (megabytes)
    if (isset($rule['max'])) {
        $max = (int)$rule['max'];
        $maxLabel = number_format($max / 1048576, 0) . ' MB';
    } else {
        $max = (int)($rule['max_mb'] * 1048576);
        $maxLabel = $rule['max_mb'] . ' MB';
    }
    if ($size <= 0) return ['ok' => false, 'error' => 'Berkas kosong.'];
    if ($size > $max) return ['ok' => false, 'error' => 'Ukuran berkas maksimum ' . $maxLabel . '.'];

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $rule['ext'], true)) {
        return ['ok' => false, 'error' => 'Format berkas harus ' . strtoupper(implode('/', $rule['ext'])) . '.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($file['tmp_name']);
    // DOC/DOCX bisa terdeteksi sebagai berbagai MIME; cukup validasi ekstensi + tidak kosong
    if (!in_array($ext, ['doc', 'docx'], true) && !in_array($mime, MIME_WHITELIST[$ext] ?? [], true)) {
        return ['ok' => false, 'error' => 'Isi berkas tidak sesuai dengan ekstensinya.'];
    }
    if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Berkas gambar rusak atau tidak valid.'];
    }

    $dir = UPLOAD_ROOT . '/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Folder upload tidak dapat dibuat.'];
    }
    $stored = preg_replace('/[^a-z0-9]/i', '', $prefix) . '_' . date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'Berkas gagal disimpan.'];
    }
    return [
        'ok' => true, 'error' => null,
        'nama_file' => safe_display_name((string)$file['name']),
        'path_file' => 'uploads/' . $subdir . '/' . $stored,
        'ukuran' => $size,
    ];
}

/** Hapus file fisik hanya jika berada di dalam folder uploads */
function delete_upload(?string $relPath): void
{
    if (!$relPath) return;
    $full = realpath(__DIR__ . '/../' . $relPath);
    $root = realpath(UPLOAD_ROOT);
    if ($full && $root && str_starts_with($full, $root . DIRECTORY_SEPARATOR) && is_file($full)) {
        @unlink($full);
    }
}

/** Folder uploads tidak boleh diakses langsung via URL */
function ensure_upload_protection(): void
{
    if (!is_dir(UPLOAD_ROOT)) @mkdir(UPLOAD_ROOT, 0755, true);
    $ht = UPLOAD_ROOT . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
}

function save_template_upload(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => $error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            ? 'Ukuran template melebihi batas server.' : 'File template gagal diunggah.'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Berkas template tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 5 * 1048576) {
        return ['ok' => false, 'error' => 'Ukuran template harus lebih dari 0 byte dan maksimal 5 MB.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $mimes = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip-compressed'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];
    if (!isset($mimes[$ext])) {
        return ['ok' => false, 'error' => 'Format harus PDF, DOC, DOCX, XLS, XLSX, atau ZIP.'];
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, $mimes[$ext], true)) {
        return ['ok' => false, 'error' => 'Isi berkas tidak sesuai dengan ekstensi.'];
    }
    if ($ext === 'pdf' && file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
        return ['ok' => false, 'error' => 'Struktur PDF tidak valid.'];
    }
    if (in_array($ext, ['zip', 'docx', 'xlsx'], true)) {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'Ekstensi PHP ZIP belum aktif.'];
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CHECKCONS) !== true) {
            return ['ok' => false, 'error' => 'Arsip ZIP/Office tidak valid.'];
        }
        $required = $ext === 'docx' ? 'word/document.xml' : ($ext === 'xlsx' ? 'xl/workbook.xml' : null);
        $valid = $required === null || $zip->locateName($required) !== false;
        $total = 0;
        if ($zip->numFiles > 2000) $valid = false;
        for ($i = 0; $valid && $i < $zip->numFiles; $i++) {
            $info = $zip->statIndex($i);
            if (!$info) { $valid = false; break; }
            $name = (string) $info['name'];
            if (str_starts_with($name, '/') || in_array('..', explode('/', str_replace(chr(92), '/', $name)), true)) {
                $valid = false;
                break;
            }
            $total += (int) $info['size'];
            if ($total > 50 * 1048576) $valid = false;
        }
        $zip->close();
        if (!$valid) return ['ok' => false, 'error' => 'Isi atau struktur arsip tidak valid.'];
    }

    $dir = UPLOAD_ROOT . '/templates';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Folder template tidak dapat dibuat.'];
    }
    $filename = 'tmpl_' . date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $filename)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan template.'];
    }
    return ['ok' => true, 'error' => null, 'path_file' => 'uploads/templates/' . $filename];
}
