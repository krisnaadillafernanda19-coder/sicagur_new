<?php
/**
 * Helper umum: escaping, flash, CSRF, validasi, format, query, badge, ikon.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/auth.php';

/* ------------------------------------------------------------------ Output */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ------------------------------------------------------------------ Database */
function db(): PDO
{
    $pdo = getDbConnection();
    if (!$pdo) {
        http_response_code(500);
        echo '<h3>Koneksi database gagal.</h3><p>Pastikan MySQL di Laragon berjalan.</p>';
        exit;
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function q_all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function q_one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function q_val(string $sql, array $params = [])
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

/* ------------------------------------------------------------------ Flash */
function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
}
function flash_pull(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

/* Input yang dikembalikan ke form jika validasi gagal */
function old_set(array $data): void { $_SESSION['_old'] = $data; }
function old(string $key, $default = '')
{
    return $_SESSION['_old'][$key] ?? $default;
}
function old_clear(): void { unset($_SESSION['_old']); }

/* ------------------------------------------------------------------ CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}
/** Wajib dipanggil pada setiap handler POST */
function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['_csrf'] ?? '', $t)) {
        http_response_code(419);
        flash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi aksi Anda.');
        $back = $_SERVER['HTTP_REFERER'] ?? '';
        redirect($back !== '' ? $back : 'index.php');
    }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

/* ------------------------------------------------------------------ Input & validasi */
function post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function get(string $k, string $default = ''): string
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function post_int(string $k): int { return (int)($_POST[$k] ?? 0); }
function get_int(string $k): int { return (int)($_GET[$k] ?? 0); }

/**
 * Validasi sederhana. $rules: ['field' => ['label' => 'Nama', 'rules' => 'required|max:100|email']]
 * Rule: required, max:n, min:n, email, int, num, date, in:a,b,c, between:a,b, regex:/.../, digits
 * @return array<string,string> pesan error per field
 */
function validate(array $data, array $rules): array
{
    $err = [];
    foreach ($rules as $field => $def) {
        $label = $def['label'] ?? $field;
        $val = isset($data[$field]) && is_string($data[$field]) ? trim($data[$field]) : ($data[$field] ?? '');
        $isEmpty = ($val === '' || $val === null);
        foreach (explode('|', $def['rules']) as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            if ($name === 'required') {
                if ($isEmpty) { $err[$field] = "{$label} wajib diisi."; break; }
                continue;
            }
            if ($isEmpty) continue; // aturan lain hanya berlaku jika terisi
            $msg = null;
            switch ($name) {
                case 'max': if (mb_strlen((string)$val) > (int)$arg) $msg = "{$label} maksimal {$arg} karakter."; break;
                case 'min': if (mb_strlen((string)$val) < (int)$arg) $msg = "{$label} minimal {$arg} karakter."; break;
                case 'email': if (!filter_var($val, FILTER_VALIDATE_EMAIL)) $msg = "{$label} tidak valid."; break;
                case 'int': if (filter_var($val, FILTER_VALIDATE_INT) === false) $msg = "{$label} harus berupa bilangan bulat."; break;
                case 'num': if (!is_numeric(str_replace(',', '.', (string)$val))) $msg = "{$label} harus berupa angka."; break;
                case 'digits': if (!ctype_digit((string)$val)) $msg = "{$label} hanya boleh berisi angka."; break;
                case 'date':
                    $d = DateTime::createFromFormat('Y-m-d', (string)$val);
                    if (!$d || $d->format('Y-m-d') !== $val) $msg = "{$label} bukan tanggal yang valid.";
                    break;
                case 'time':
                    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$val)) $msg = "{$label} bukan jam yang valid.";
                    break;
                case 'in': if (!in_array((string)$val, explode(',', (string)$arg), true)) $msg = "{$label} tidak valid."; break;
                case 'between':
                    [$a, $b] = explode(',', (string)$arg);
                    $n = (float)str_replace(',', '.', (string)$val);
                    if ($n < (float)$a || $n > (float)$b) $msg = "{$label} harus antara {$a} dan {$b}.";
                    break;
                case 'regex': if (!preg_match((string)$arg, (string)$val)) $msg = "{$label} formatnya tidak sesuai."; break;
            }
            if ($msg) { $err[$field] = $msg; break; }
        }
    }
    return $err;
}

function num_in(string $s): float { return (float)str_replace(',', '.', trim($s)); }

/* ------------------------------------------------------------------ Format */
const BULAN_ID = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BULAN_PENDEK = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function tgl(?string $date, string $mode = 'long'): string
{
    if (!$date || $date === '0000-00-00') return '-';
    $t = strtotime($date);
    if (!$t) return '-';
    $d = (int)date('j', $t); $m = (int)date('n', $t); $y = date('Y', $t);
    return match ($mode) {
        'short' => "{$d} " . BULAN_PENDEK[$m],
        'mid' => "{$d} " . BULAN_PENDEK[$m] . " {$y}",
        default => "{$d} " . BULAN_ID[$m] . " {$y}",
    };
}
function nilai_fmt($n, int $dec = 1): string
{
    if ($n === null || $n === '') return '—';
    return number_format((float)$n, $dec, ',', '.');
}
function bytes_fmt(?int $b): string
{
    if (!$b) return '-';
    if ($b >= 1048576) return number_format($b / 1048576, 1, ',', '.') . ' MB';
    return number_format($b / 1024, 0, ',', '.') . ' KB';
}
/** Alias bytes_fmt untuk kompatibilitas */
function ukuran_fmt(?int $b): string { return bytes_fmt($b); }
function initials(string $nama): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\s]/u', '', $nama)));
    $i = '';
    foreach (array_slice($parts, 0, 2) as $p) { $i .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $i ?: '?';
}

const HARI_ID = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function hari_tgl(?string $date): string
{
    if (!$date || $date === '0000-00-00') return '-';
    $t = strtotime($date);
    if (!$t) return '-';
    $w = (int)date('w', $t);
    return HARI_ID[$w] . ', ' . tgl($date, 'long');
}

/** Badge status. Varian: ok, warn, bad, info, muted */
function badge(string $text, ?string $variant = null): string
{
    static $map = [
        'aktif' => 'ok', 'valid' => 'ok', 'terverifikasi' => 'ok', 'disetujui' => 'ok', 'diterima' => 'ok', 'selesai' => 'ok',
        'terbit' => 'ok', 'lulus' => 'ok', 'tersedia' => 'ok', 'final' => 'ok', 'ditempatkan' => 'info', 'berlangsung' => 'info',
        'diajukan' => 'info', 'diproses' => 'info', 'terjadwal' => 'info', 'siap plotting' => 'info', 'draft' => 'muted', 'draf' => 'muted',
        'belum mulai' => 'muted', 'belum final' => 'muted', 'tidak aktif' => 'muted', 'dibatalkan' => 'muted', 'belum diunggah' => 'muted',
        'menunggu' => 'warn', 'menunggu konfirmasi' => 'warn', 'perlu revisi' => 'bad', 'perlu perbaikan' => 'bad', 'ditolak' => 'bad', 'tidak lulus' => 'bad', 'penuh' => 'bad',
    ];
    $v = $variant ?? ($map[mb_strtolower($text)] ?? 'muted');
    return '<span class="badge badge-' . e($v) . '">' . e($text) . '</span>';
}

function pct(int $a, int $b): int { return $b > 0 ? (int)round($a / $b * 100) : 0; }

/* ------------------------------------------------------------------ Pagination */
function paginate(int $total, int $perPage = 10, ?int $page = null): array
{
    $page = max(1, $page ?? get_int('p'));
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    return ['page' => $page, 'pages' => $pages, 'per' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
}
function pager_html(array $pg): string
{
    if ($pg['pages'] <= 1) return '';
    $qs = $_GET; $out = '<div class="pager">';
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($qs) {
        if ($disabled) return '<span class="pg disabled">' . $label . '</span>';
        $qs['p'] = $p;
        return '<a class="pg' . ($active ? ' active' : '') . '" href="?' . e(http_build_query($qs)) . '">' . $label . '</a>';
    };
    $out .= $link($pg['page'] - 1, '‹', false, $pg['page'] <= 1);
    $start = max(1, $pg['page'] - 2); $end = min($pg['pages'], $pg['page'] + 2);
    for ($i = $start; $i <= $end; $i++) $out .= $link($i, (string)$i, $i === $pg['page']);
    $out .= $link($pg['page'] + 1, '›', false, $pg['page'] >= $pg['pages']);
    return $out . '</div>';
}

/* ------------------------------------------------------------------ Periode aktif */
function periode_aktif(): ?array
{
    static $cache = false;
    if ($cache === false) {
        $cache = q_one("SELECT * FROM periode WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
    }
    return $cache;
}

/* ------------------------------------------------------------------ Profil per role */
function profil_mahasiswa(): ?array
{
    static $c = false;
    if ($c === false) {
        $u = getCurrentUser();
        $c = q_one("SELECT m.*, u.nama, u.email, u.username, u.foto FROM mahasiswa m JOIN users u ON u.id = m.user_id WHERE m.user_id = ?", [$u['id']]);
    }
    return $c;
}
function profil_dpl(): ?array
{
    static $c = false;
    if ($c === false) {
        $u = getCurrentUser();
        $c = q_one("SELECT d.*, u.nama, u.email, u.username, u.foto FROM dpl d JOIN users u ON u.id = d.user_id WHERE d.user_id = ?", [$u['id']]);
    }
    return $c;
}
function profil_pamong(): ?array
{
    static $c = false;
    if ($c === false) {
        $u = getCurrentUser();
        $c = q_one("SELECT p.*, u.nama, u.email, u.username, u.foto FROM pamong p JOIN users u ON u.id = p.user_id WHERE p.user_id = ?", [$u['id']]);
    }
    return $c;
}

function user_avatar_html(?array $u, int $size = 34, string $cls = 'avatar'): string
{
    if (!$u) return '<span class="' . e($cls) . '" style="width:' . $size . 'px;height:' . $size . 'px">?</span>';
    $uid = (int)($u['id'] ?? $u['user_id'] ?? 0);
    $nama = $u['nama'] ?? 'Pengguna';
    $foto = $u['foto'] ?? null;
    if ($foto === null && $uid > 0) {
        $foto = q_val("SELECT foto FROM users WHERE id = ?", [$uid]);
    }
    if ($foto && !empty($foto)) {
        // Jika foto adalah URL lengkap resmi (misal dari Bridge API)
        if (filter_var($foto, FILTER_VALIDATE_URL)) {
            return '<span class="' . e($cls) . '" style="width:' . $size . 'px;height:' . $size . 'px;padding:0;overflow:hidden;display:inline-grid;place-items:center"><img src="' . e($foto) . '" alt="' . e($nama) . '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block" onerror="this.parentElement.textContent=\'' . e(initials($nama)) . '\'"></span>';
        }
        // Jika foto adalah file lokal yang tersimpan
        $localPath = __DIR__ . '/../' . $foto;
        if (file_exists($localPath)) {
            $prefix = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/pages/') ? '../file.php' : 'pages/file.php';
            $fileUrl = $prefix . '?t=profil&id=' . $uid;
            return '<span class="' . e($cls) . '" style="width:' . $size . 'px;height:' . $size . 'px;padding:0;overflow:hidden;display:inline-grid;place-items:center"><img src="' . e($fileUrl) . '" alt="' . e($nama) . '" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block" onerror="this.parentElement.textContent=\'' . e(initials($nama)) . '\'"></span>';
        }
    }
    return '<span class="' . e($cls) . '" style="width:' . $size . 'px;height:' . $size . 'px">' . e(initials($nama)) . '</span>';
}


/* ------------------------------------------------------------------ Ikon (SVG inline, gaya Lucide) */
function icon(string $name, int $size = 18): string
{
    static $p = [
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>',
        'pin' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'file' => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6"/>',
        'route' => '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
        'award' => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'clipboard' => '<rect width="8" height="4" x="8" y="2" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'book' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'image' => '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
        'checks' => '<path d="m3 17 2 2 4-4"/><path d="m3 7 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/>',
        'chart' => '<path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'check-circle' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'star' => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'calendar' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'school' => '<path d="m4 6 8-4 8 4"/><path d="m18 10 4 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-8l4-2"/><path d="M14 22v-4a2 2 0 0 0-2-2a2 2 0 0 0-2 2v4"/><path d="M18 5v17"/><path d="M6 5v17"/><circle cx="12" cy="9" r="2"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'printer' => '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V2h12v7"/><rect width="12" height="8" x="6" y="14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'edit' => '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        'filter' => '<path d="M3 6h18"/><path d="M7 12h10"/><path d="M10 18h4"/>',
        'headset' => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'grad' => '<path d="M22 10v6"/><path d="M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'eye-off' => '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><path d="m2 2 20 20"/>',
        'building' => '<rect width="16" height="20" x="4" y="2" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>',
        'trash' => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'refresh' => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
    ];
    $d = $p[$name] ?? $p['file'];
    return '<svg class="ico" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/* ------------------------------------------------------------------ Fakultas & Program Studi Khusus FITK */
const FAKULTAS_FITK = 'Fakultas Ilmu Tarbiyah dan Keguruan (FITK)';
const FAKULTAS_FITK_NAME = 'Fakultas Ilmu Tarbiyah dan Keguruan';

function daftar_fakultas(): array
{
    return [
        FAKULTAS_FITK,
    ];
}

function is_fakultas_fitk(?string $fakultas): bool
{
    if (!$fakultas || trim($fakultas) === '') return false;
    $f = strtolower(trim($fakultas));
    return str_contains($f, 'tarbiyah') || str_contains($f, 'fitk');
}

function is_prodi_fitk(?string $prodi): bool
{
    if (!$prodi || trim($prodi) === '') return false;
    $p = trim($prodi);
    $fitkProdi = [
        'Pendidikan Agama Islam',
        'Pendidikan Bahasa Arab',
        'Tadris Bahasa Inggris',
        'Tadris Matematika',
        'Tadris Biologi',
        'Tadris Kimia',
        'Tadris Fisika',
        'Pendidikan Guru Madrasah Ibtidaiyah',
        'Pendidikan Islam Anak Usia Dini',
        'Manajemen Pendidikan Islam',
        'Informatika',
        'Tadris IPS',
        'Tadris Bahasa Indonesia',
        'Matematika',
        'PJJ Pendidikan Agama Islam',
        'PJJ Pendidikan Bahasa Arab',
        'PJJ Pendidikan Guru Madrasah Ibtidaiyah',
        'Pendidikan Profesi Guru'
    ];
    foreach ($fitkProdi as $fp) {
        if (strcasecmp($p, $fp) === 0) return true;
    }
    $cnt = (int) q_val("SELECT COUNT(*) FROM program_studi WHERE (nama = ? OR kode = ?) AND (fakultas LIKE '%Tarbiyah%' OR fakultas LIKE '%FITK%')", [$p, $p]);
    return $cnt > 0;
}

function is_mahasiswa_fitk(?array $m): bool
{
    if (!$m) return false;
    $f = $m['fakultas'] ?? '';
    $p = $m['program_studi'] ?? '';
    return is_fakultas_fitk($f) && is_prodi_fitk($p);
}

function daftar_prodi_per_fakultas(?string $fakultas = null): array
{
    static $cache = null;
    if ($cache === null) {
        $rows = q_all("SELECT id, kode, nama, fakultas FROM program_studi WHERE fakultas LIKE '%Tarbiyah%' OR fakultas LIKE '%FITK%' ORDER BY nama");
        $cache = [
            FAKULTAS_FITK => $rows
        ];
    }
    if ($fakultas !== null) {
        return $cache[FAKULTAS_FITK] ?? [];
    }
    return $cache;
}

function fakultas_dari_prodi(?string $prodi): ?string
{
    if (!$prodi || trim($prodi) === '') return null;
    return is_prodi_fitk($prodi) ? FAKULTAS_FITK : null;
}

function validasi_fakultas_prodi(?string $fakultas, ?string $prodi): bool
{
    if (!$fakultas || !$prodi) return false;
    return is_fakultas_fitk($fakultas) && is_prodi_fitk($prodi);
}

