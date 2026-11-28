<?php
/**
 * Modul Autentikasi & Manajemen Sesi
 * Sistem Informasi PLP dan Magang
 * 
 * Mengelola inisialisasi sesi, validasi status login,
 * serta kontrol hak akses berdasarkan 4 role:
 * 1. Mahasiswa
 * 2. DPL (Dosen Pembimbing Lapangan)
 * 3. Guru Pamong
 * 4. Administrator (Admin)
 */

require_once __DIR__ . '/local_test_guard.php';

if (session_status() === PHP_SESSION_NONE) {
    // Konfigurasi cookie sesi yang aman
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Definisi Role Standar Sistem (6 Role SICAGUR+ FITK)
const ROLE_MAHASISWA = 'mahasiswa';
const ROLE_DPL = 'dpl';
const ROLE_PAMONG = 'pamong';
const ROLE_ADMIN = 'admin';
const ROLE_MENTOR = 'mentor';
const ROLE_MITRA = 'mitra';

/**
 * Normalisasi nama role
 *
 * @param string $role
 * @return string
 */
function normalizeRole(string $role): string
{
    $r = strtolower(trim($role));
    if ($r === 'guru pamong' || $r === 'guru_pamong') {
        return ROLE_PAMONG;
    }
    if ($r === 'dosen pembimbing' || $r === 'dosen') {
        return ROLE_DPL;
    }
    if ($r === 'administrator') {
        return ROLE_ADMIN;
    }
    if ($r === 'sekolah' || $r === 'mitra sekolah' || $r === 'mitra_sekolah') {
        return ROLE_MITRA;
    }
    return $r;
}

/**
 * Mendapatkan label tampilan nama role dalam Bahasa Indonesia
 *
 * @param string $role
 * @return string
 */
function getRoleLabel(string $role): string
{
    $normalized = normalizeRole($role);
    return match ($normalized) {
        ROLE_MAHASISWA => 'Mahasiswa',
        ROLE_DPL => 'Dosen Pembimbing Lapangan (DPL)',
        ROLE_PAMONG => 'Guru Pamong',
        ROLE_ADMIN => 'Administrator',
        ROLE_MENTOR => 'Mentor (Pimpinan/Fakultas)',
        ROLE_MITRA => 'Mitra (Sekolah)',
        default => ucfirst($role)
    };
}

/**
 * Memeriksa apakah pengguna saat ini sudah login
 *
 * @return bool
 */
function isLoggedIn(): bool
{
    if (empty($_SESSION['logged_in']) || empty($_SESSION['user']['id'])) {
        return false;
    }

    if (($_SESSION['auth_source'] ?? '') === 'local_fallback' && !sicagur_local_test_enabled()) {
        sicagur_revoke_local_session();
        return false;
    }

    $sessionUser = $_SESSION['user'];
    $userId = (int) ($sessionUser['id'] ?? 0);
    $sessionRole = normalizeRole((string) ($sessionUser['role'] ?? ''));
    if ($userId <= 0 || $sessionRole === '') {
        sicagur_revoke_local_session();
        return false;
    }

    try {
        if (!function_exists('getDbConnection')) {
            require_once __DIR__ . '/../config/database.php';
        }
        $pdo = getDbConnection();
        if (!$pdo instanceof PDO) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT id, role, is_active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$current || (int) $current['is_active'] !== 1 || normalizeRole((string) $current['role']) !== $sessionRole) {
            sicagur_revoke_local_session();
            return false;
        }
    } catch (\Throwable $e) {
        error_log('[AUTH_SESSION_VERIFY_ERROR] ' . $e->getMessage());
        return false;
    }

    return true;
}

function sicagur_revoke_local_session(): void
{
    unset(
        $_SESSION['logged_in'],
        $_SESSION['user'],
        $_SESSION['auth_source'],
        $_SESSION['login_time'],
        $_SESSION['api_token']
    );
}

/**
 * Mendapatkan data pengguna yang sedang login
 *
 * @return array|null
 */
function getCurrentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Mendapatkan role pengguna aktif saat ini
 *
 * @return string|null
 */
function getCurrentRole(): ?string
{
    if (!isLoggedIn()) {
        return null;
    }
    return normalizeRole($_SESSION['user']['role'] ?? '');
}

/**
 * Memeriksa apakah pengguna memiliki role tertentu
 *
 * @param string|array $allowedRoles
 * @return bool
 */
function hasRole(string|array $allowedRoles): bool
{
    if (!isLoggedIn()) {
        return false;
    }

    $currentRole = getCurrentRole();
    if (!$currentRole) {
        return false;
    }

    if (is_string($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }

    $normalizedAllowed = array_map('normalizeRole', $allowedRoles);
    return in_array($currentRole, $normalizedAllowed, true);
}

/**
 * Mendapatkan path URL halaman dashboard berdasarkan role pengguna
 *
 * @param string $role
 * @param string $basePath Path prefix relatif ke root project
 * @return string
 */
function getRoleDashboardUrl(string $role, string $basePath = ''): string
{
    $role = normalizeRole($role);
    return match ($role) {
        ROLE_MAHASISWA => $basePath . 'pages/mahasiswa/index.php',
        ROLE_DPL => $basePath . 'pages/dpl/index.php',
        ROLE_PAMONG => $basePath . 'pages/pamong/index.php',
        ROLE_ADMIN => $basePath . 'pages/admin/index.php',
        ROLE_MENTOR => $basePath . 'pages/mentor/index.php',
        ROLE_MITRA => $basePath . 'pages/mitra/index.php',
        default => $basePath . 'index.php'
    };
}

/**
 * Proteksi halaman: Mengharuskan pengguna sudah login
 *
 * @param string $redirectUrl URL tujuan jika belum login
 * @return void
 */
function requireLogin(string $redirectUrl = '../../index.php'): void
{
    if (!isLoggedIn()) {
        $_SESSION['auth_error'] = 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.';
        header('Location: ' . $redirectUrl);
        exit;
    }
}

/**
 * Proteksi halaman: Mengharuskan pengguna memiliki role tertentu
 *
 * @param string|array $allowedRoles
 * @param string $redirectUrl URL tujuan jika role tidak cocok
 * @return void
 */
function requireRole(string|array $allowedRoles, string $redirectUrl = '../../index.php'): void
{
    requireLogin($redirectUrl);

    if (!hasRole($allowedRoles)) {
        $_SESSION['auth_error'] = 'Akses ditolak: Anda tidak memiliki izin untuk mengakses halaman tersebut.';
        // Arahkan ke dashboard milik rolenya sendiri jika sudah login
        $ownDashboard = getRoleDashboardUrl((string) getCurrentRole(), '../../');
        header('Location: ' . $ownDashboard);
        exit;
    }
}

/**
 * Melakukan proses simpan data pengguna ke session saat login berhasil
 *
 * @param array $userData Data pengguna dari database
 * @return void
 */
function loginUser(array $userData): void
{
    session_regenerate_id(true);
    $_SESSION['logged_in'] = true;
    $_SESSION['user'] = [
        'id' => $userData['id'] ?? null,
        'username' => $userData['username'] ?? '',
        'nama' => $userData['nama'] ?? $userData['name'] ?? $userData['username'] ?? 'Pengguna',
        'email' => $userData['email'] ?? '',
        'role' => normalizeRole($userData['role'] ?? ''),
        'foto' => $userData['foto'] ?? null,
    ];
    $_SESSION['login_time'] = time();
}

/**
 * Membersihkan seluruh sesi saat pengguna logout
 *
 * @return void
 */
function logoutUser(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
