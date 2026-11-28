<?php
/**
 * Konfigurasi Database - Sistem Informasi PLP dan Magang
 * 
 * Pengaturan koneksi database MySQL menggunakan PDO.
 * Lingkungan lokal: Laragon (host: 127.0.0.1, port: 3306, user: root, password: "")
 * Database: db_plp_magang
 */

// Konfigurasi parameter database
if (!defined('DB_HOST'))
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) {
    $envPort = getenv('DB_PORT');
    define('DB_PORT', $envPort ? (int)$envPort : 3306);
}
if (!defined('DB_USER'))
    define('DB_USER', getenv('DB_USER') ?: 'root');
if (!defined('DB_PASS'))
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
if (!defined('DB_NAME'))
    define('DB_NAME', getenv('DB_NAME') ?: 'db_plp_magang');
if (!defined('DB_CHARSET'))
    define('DB_CHARSET', 'utf8mb4');

// Variabel global instance koneksi dan error
$pdo = null;
$dbError = null;

$portsToTry = [DB_PORT];
if (DB_PORT === 3306) {
    $portsToTry[] = 3307;
}

$lastException = null;
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 3,
];

foreach ($portsToTry as $p) {
    try {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            DB_HOST,
            $p,
            DB_NAME,
            DB_CHARSET
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $dbError = null;
        break;
    } catch (PDOException $e) {
        $lastException = $e;
    }
}

if (!$pdo && $lastException) {
    // Tangani error tanpa mengekspos password atau data kredensial sensitif
    $dbError = 'Gagal terhubung ke database `' . htmlspecialchars(DB_NAME) . '`: ' . $lastException->getMessage();
    // Catat log error sistem jika perlu
    error_log('[DB_CONNECTION_ERROR] ' . $lastException->getMessage());
}

/**
 * Mendapatkan instance koneksi PDO aktif
 *
 * @return PDO|null
 */
function getDbConnection(): ?PDO
{
    global $pdo;
    return $pdo;
}

/**
 * Mendapatkan pesan error database jika koneksi gagal
 *
 * @return string|null
 */
function getDbError(): ?string
{
    global $dbError;
    return $dbError;
}

/**
 * Memeriksa status koneksi database secara aman
 * tanpa mengekspos kata sandi atau data kredensial
 *
 * @return array{success: bool, message: string, host: string, port: int, database: string, user: string, server_version: ?string, tables_count: int, tables: array}
 */
function testDbConnection(): array
{
    $conn = getDbConnection();

    if (!$conn) {
        return [
            'success' => false,
            'message' => getDbError() ?? 'Koneksi ke database gagal dibuat.',
            'host' => DB_HOST,
            'port' => DB_PORT,
            'database' => DB_NAME,
            'user' => DB_USER,
            'server_version' => null,
            'tables_count' => 0,
            'tables' => [],
        ];
    }

    try {
        $serverVersion = $conn->getAttribute(PDO::ATTR_SERVER_VERSION);
        $tables = getDatabaseTables($conn);

        return [
            'success' => true,
            'message' => 'Koneksi ke database `' . DB_NAME . '` berhasil aktif dan siap digunakan.',
            'host' => DB_HOST,
            'port' => DB_PORT,
            'database' => DB_NAME,
            'user' => DB_USER,
            'server_version' => $serverVersion,
            'tables_count' => count($tables),
            'tables' => $tables,
        ];
    } catch (PDOException $e) {
        return [
            'success' => false,
            'message' => 'Koneksi terbuka tetapi kueri pengujian gagal: ' . $e->getMessage(),
            'host' => DB_HOST,
            'port' => DB_PORT,
            'database' => DB_NAME,
            'user' => DB_USER,
            'server_version' => null,
            'tables_count' => 0,
            'tables' => [],
        ];
    }
}

/**
 * Mengambil daftar tabel yang ada di dalam database aktif
 *
 * @param PDO|null $conn
 * @return array<string>
 */
function getDatabaseTables(?PDO $conn = null): array
{
    if (!$conn) {
        $conn = getDbConnection();
    }
    if (!$conn) {
        return [];
    }

    try {
        $stmt = $conn->query("SHOW TABLES");
        $tables = [];
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }
        return $tables;
    } catch (PDOException $e) {
        return [];
    }
}