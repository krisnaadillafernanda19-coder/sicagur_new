<?php
/**
 * Modul Integrasi Bridge API v2 UIN Siber Syekh Nurjati Cirebon
 * Sistem Informasi Pengenalan Lapangan Persekolahan (PLP) - SICAGUR+ FITK
 * 
 * Spesifikasi Resmi Berdasarkan:
 * 1. Dokumentasi_API_v2_Login_dan_Profil.docx
 * 2. Bridge API v2 (Auth & Profil).json
 * 
 * Fitur Endpoint:
 * - POST /api/v2/portal/login
 * - GET  /api/v2/profil
 * - GET  /api/v2/whoami
 * - GET  /api/v2/cek-token
 * - POST /api/v2/logout
 */

/**
 * Membaca konfigurasi integrasi Bridge API v2
 *
 * @return array
 */
require_once __DIR__ . '/local_test_guard.php';

function bridge_api_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/../config/integrasi.php';
        $cfg = file_exists($path) ? require $path : [];
        $cfg['base_url'] = rtrim($cfg['base_url'] ?? 'https://bridge.uinssc.ac.id', '/');
        $cfg['connect_timeout'] = (int) ($cfg['connect_timeout'] ?? 5);
        $cfg['timeout'] = (int) ($cfg['timeout'] ?? 12);
        $cfg['ssl_verify_peer'] = (bool) ($cfg['ssl_verify_peer'] ?? true);
        $cfg['ssl_verify_host'] = (int) ($cfg['ssl_verify_host'] ?? 2);
        $cfg['mock_mode'] = sicagur_local_test_enabled() && (bool) ($cfg['mock_mode'] ?? false);
        $cfg['ca_info'] = $cfg['ca_info'] ?? null;
    }
    return $cfg;
}

/**
 * Eksekusi HTTP Request ke Bridge API v2 menggunakan PHP cURL
 *
 * @param string $method GET atau POST
 * @param string $path Path endpoint (e.g. /api/v2/portal/login)
 * @param array|null $body Payload JSON
 * @param string|null $token Bearer token jika diperlukan
 * @return array{ok: bool, http_code: int, data: mixed, message: string, raw: string}
 */
function bridge_api_request(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    $cfg = bridge_api_config();
    $method = strtoupper($method);
    $url = $cfg['base_url'] . '/' . ltrim($path, '/');

    // Headers standar authorized request sesuai Dokumentasi Bagian 1.1
    $headers = [
        'Accept: application/json',
    ];

    if ($token !== null && trim($token) !== '') {
        $headers[] = 'Authorization: Bearer ' . trim($token);
    }

    if ($body !== null || $method === 'POST') {
        $headers[] = 'Content-Type: application/json';
    }

    // Opsi cURL
    $opts = [
        CURLOPT_URL => $url,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $cfg['connect_timeout'],
        CURLOPT_TIMEOUT => $cfg['timeout'],
        // Verifikasi SSL Wajib Aktif (Tahap 2)
        CURLOPT_SSL_VERIFYPEER => $cfg['ssl_verify_peer'],
        CURLOPT_SSL_VERIFYHOST => $cfg['ssl_verify_host'],
        CURLOPT_HTTPHEADER => $headers,
    ];

    // Sertakan CA bundle jika tersedia
    if (!empty($cfg['ca_info']) && file_exists($cfg['ca_info'])) {
        $opts[CURLOPT_CAINFO] = $cfg['ca_info'];
    }

    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }

    $ch = curl_init();
    if ($ch === false) {
        error_log("[BRIDGE_API_INIT_ERROR] Inisialisasi cURL gagal untuk {$url}");
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => null,
            'message' => 'Gagal menginisialisasi cURL pada server lokal.',
            'raw' => '',
        ];
    }

    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    // Kompatibilitas PHP 8.5+: curl_close() deprecated (PHP6403). Gunakan unset() untuk pelepasan handle.
    unset($ch);

    // Penanganan kegagalan jaringan / cURL
    if ($raw === false) {
        error_log("[BRIDGE_API_NETWORK_ERROR] Gagal menghubungi {$url}: {$curlErr}");
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => null,
            'message' => 'Server API kampus tidak dapat dihubungi. Silakan periksa koneksi jaringan atau coba beberapa saat lagi.',
            'raw' => '',
        ];
    }

    // Validasi respons format JSON
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        error_log("[BRIDGE_API_JSON_ERROR] Format respons tidak valid dari {$url} (HTTP {$httpCode})");
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'data' => null,
            'message' => 'Format respons dari server API kampus tidak valid atau rusak.',
            'raw' => substr($raw, 0, 500),
        ];
    }

    $isSuccess = ($httpCode >= 200 && $httpCode < 300) && (!isset($decoded['status']) || $decoded['status'] === true || $decoded['status'] === 'true');
    $apiMessage = $decoded['message'] ?? ($isSuccess ? 'Berhasil' : 'Permintaan API gagal.');

    return [
        'ok' => $isSuccess,
        'http_code' => $httpCode,
        'data' => $decoded['data'] ?? $decoded,
        'message' => $apiMessage,
        'raw' => $raw,
    ];
}

/**
 * Autentikasi Login Portal Kampus
 * Endpoint: POST /api/v2/portal/login
 *
 * @param string $username NIM Mahasiswa / NIP Dosen
 * @param string $password Password Portal
 * @return array{success: bool, message: string, token: ?string, user: ?array, http_code: int}
 */
function bridge_api_login(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return [
            'success' => false,
            'message' => 'NIM/NIP dan password portal wajib diisi.',
            'token' => null,
            'user' => null,
            'http_code' => 400,
        ];
    }

    $cfg = bridge_api_config();
    $loginPath = $cfg['endpoints']['login'] ?? '/api/v2/portal/login';

    // 1. Panggil server live Bridge API v2
    $resp = bridge_api_request('POST', $loginPath, [
        'username' => $username,
        'password' => $password,
    ]);

    // Jika live API berhasil
    if ($resp['ok'] && !empty($resp['data']['token'])) {
        return [
            'success' => true,
            'message' => $resp['message'] ?? 'Login portal berhasil.',
            'token' => $resp['data']['token'],
            'user' => [
                'username' => $resp['data']['username'] ?? $username,
                'nama' => $resp['data']['nama'] ?? '',
                'role' => strtolower($resp['data']['role'] ?? ''),
            ],
            'http_code' => $resp['http_code'],
        ];
    }

    // 2. Mock handler resmi untuk akun pengujian yang diotorisasi dalam dokumentasi
    // Sesuai Tahap 9 & Dokumentasi_API_v2_Login_dan_Profil.docx Bagian 1.2
    if ($cfg['mock_mode']) {
        $mock = bridge_api_get_mock_login($username, $password);
        if ($mock !== null) {
            return $mock;
        }
    }

    // Penanganan error kredensial atau server
    $msg = 'Login gagal. Silakan coba kembali.';

    if (in_array($resp['http_code'], [401, 404], true)) {
        $msg = 'NIM/Username atau password yang dimasukkan tidak sesuai. Silakan periksa kembali.';
    } elseif ($resp['http_code'] === 0) {
        $msg = 'Layanan login portal kampus tidak dapat dihubungi. Periksa koneksi internet atau coba beberapa saat lagi.';
    } elseif ($resp['http_code'] === 403) {
        $msg = 'Akses akun ditolak oleh portal kampus. Silakan hubungi Administrator.';
    } elseif ($resp['http_code'] === 429) {
        $msg = 'Terlalu banyak percobaan login. Silakan coba kembali beberapa saat lagi.';
    } elseif ($resp['http_code'] >= 500) {
        $msg = 'Server portal kampus sedang mengalami gangguan. Silakan coba kembali.';
    } elseif ($resp['http_code'] >= 400) {
        $msg = 'Permintaan login tidak dapat diproses. Silakan coba kembali atau hubungi Administrator.';
    }

    return [
        'success' => false,
        'message' => $msg,
        'token' => null,
        'user' => null,
        'http_code' => $resp['http_code'],
    ];
}

/**
 * Mengambil Profil Lengkap Pengguna Portal
 * Endpoint: GET /api/v2/profil
 *
 * @param string $token Bearer token aktif
 * @return array{success: bool, message: string, data: ?array, http_code: int}
 */
function bridge_api_get_profil(string $token): array
{
    if (trim($token) === '') {
        return [
            'success' => false,
            'message' => 'Token API tidak valid atau kosong.',
            'data' => null,
            'http_code' => 401,
        ];
    }

    $cfg = bridge_api_config();
    $profilPath = $cfg['endpoints']['profil'] ?? '/api/v2/profil';

    $resp = bridge_api_request('GET', $profilPath, null, $token);

    if ($resp['ok'] && is_array($resp['data'])) {
        return [
            'success' => true,
            'message' => $resp['message'] ?? 'Data profil berhasil diambil.',
            'data' => $resp['data'],
            'http_code' => $resp['http_code'],
        ];
    }

    // Mock fallback untuk akun pengujian dokumentasi
    if ($cfg['mock_mode'] && str_contains($token, 'sampleplaintexttockensanctum')) {
        $mock = bridge_api_get_mock_profil_by_token($token);
        if ($mock !== null) {
            return [
                'success' => true,
                'message' => 'Data Found (Mock Dokumentasi)',
                'data' => $mock,
                'http_code' => 200,
            ];
        }
    }

    $msg = $resp['message'] ?: 'Gagal mengambil data profil dari server API portal.';
    if ($resp['http_code'] === 401) {
        $msg = 'Sesi token API telah kedaluwarsa atau tidak sah. Silakan login kembali.';
    } elseif ($resp['http_code'] === 404) {
        $msg = 'Data profil pengguna tidak ditemukan di server portal kampus.';
    }

    return [
        'success' => false,
        'message' => $msg,
        'data' => null,
        'http_code' => $resp['http_code'],
    ];
}

/**
 * Memeriksa Identitas & Abilities Token (Session Utility)
 * Endpoint: GET /api/v2/whoami
 *
 * @param string $token Bearer token aktif
 * @return array{success: bool, message: string, data: mixed, http_code: int}
 */
function bridge_api_whoami(string $token): array
{
    $cfg = bridge_api_config();
    $path = $cfg['endpoints']['whoami'] ?? '/api/v2/whoami';
    $resp = bridge_api_request('GET', $path, null, $token);

    if ($resp['ok']) {
        return [
            'success' => true,
            'message' => $resp['message'],
            'data' => $resp['data'],
            'http_code' => $resp['http_code'],
        ];
    }

    if ($cfg['mock_mode'] && str_contains($token, 'sampleplaintexttockensanctum')) {
        return [
            'success' => true,
            'message' => 'OK',
            'data' => str_contains($token, '52|') ? '2281050030 - LANGIT KALA FAJAR' : '198810112011012019 - BINTANG HADAR',
            'http_code' => 200,
        ];
    }

    return [
        'success' => false,
        'message' => $resp['message'],
        'data' => null,
        'http_code' => $resp['http_code'],
    ];
}

/**
 * Memeriksa Validitas Objek User dan Status Token
 * Endpoint: GET /api/v2/cek-token
 *
 * @param string $token Bearer token aktif
 * @return array{success: bool, message: string, data: mixed, http_code: int}
 */
function bridge_api_cek_token(string $token): array
{
    $cfg = bridge_api_config();
    $path = $cfg['endpoints']['cek_token'] ?? '/api/v2/cek-token';
    $resp = bridge_api_request('GET', $path, null, $token);

    if ($resp['ok']) {
        return [
            'success' => true,
            'message' => $resp['message'],
            'data' => $resp['data'],
            'http_code' => $resp['http_code'],
        ];
    }

    if ($cfg['mock_mode'] && str_contains($token, 'sampleplaintexttockensanctum')) {
        return [
            'success' => true,
            'message' => 'Token valid',
            'data' => ['status' => 'valid', 'active' => true],
            'http_code' => 200,
        ];
    }

    return [
        'success' => false,
        'message' => $resp['message'],
        'data' => null,
        'http_code' => $resp['http_code'],
    ];
}

/**
 * Mencabut Token Akses Aktif pada Bridge API
 * Endpoint: POST /api/v2/logout
 *
 * @param string|null $token Bearer token
 * @return array{success: bool, message: string, http_code: int}
 */
function bridge_api_logout(?string $token = null): array
{
    if ($token === null || trim($token) === '') {
        return [
            'success' => true,
            'message' => 'Tidak ada token sesi API aktif.',
            'http_code' => 200,
        ];
    }

    $cfg = bridge_api_config();
    $logoutPath = $cfg['endpoints']['logout'] ?? '/api/v2/logout';

    // Mock handler untuk pengujian akun sampel dokumentasi
    if ($cfg['mock_mode'] && str_contains($token, 'sampleplaintexttockensanctum')) {
        return [
            'success' => true,
            'message' => 'Logout berhasil, token dicabut (Mock Dokumentasi).',
            'http_code' => 200,
        ];
    }

    $resp = bridge_api_request('POST', $logoutPath, [], $token);

    // Logout dianggap selesai baik API berhasil merespons 200 atau tidak,
    // demi memastikan sesi lokal tetap terhapus dengan aman (Tahap 6).
    return [
        'success' => $resp['ok'],
        'message' => $resp['message'],
        'http_code' => $resp['http_code'],
    ];
}

/**
 * Data Mock Resmi Sesuai Dokumentasi_API_v2_Login_dan_Profil.docx
 */
function bridge_api_get_mock_login(string $username, string $password): ?array
{
    // Akun A: Mahasiswa (LANGIT KALA FAJAR) - Bagian 1.2 & 2.2.A
    if ($username === '2281050030') {
        if ($password !== '123') {
            return [
                'success' => false,
                'message' => 'Username atau password salah',
                'token' => null,
                'user' => null,
                'http_code' => 401,
            ];
        }
        return [
            'success' => true,
            'message' => 'Data Found',
            'token' => '52|abcde12345sampleplaintexttockensanctum',
            'user' => [
                'username' => '2281050030',
                'nama' => 'LANGIT KALA FAJAR',
                'role' => 'mahasiswa',
            ],
            'http_code' => 200,
        ];
    }

    // Akun B: Dosen (BINTANG HADAR) - Bagian 1.2 & 2.2.B
    if ($username === '198810112011012019') {
        if ($password !== '123') {
            return [
                'success' => false,
                'message' => 'Username atau password salah',
                'token' => null,
                'user' => null,
                'http_code' => 401,
            ];
        }
        return [
            'success' => true,
            'message' => 'Data Found',
            'token' => '53|abcde12345sampleplaintexttockensanctum',
            'user' => [
                'username' => '198810112011012019',
                'nama' => 'BINTANG HADAR',
                'role' => 'dosen',
            ],
            'http_code' => 200,
        ];
    }

    return null;
}

/**
 * Data Profil Mock Resmi Sesuai Dokumentasi_API_v2_Login_dan_Profil.docx Bagian 3.1
 */
function bridge_api_get_mock_profil_by_token(string $token): ?array
{
    if (str_contains($token, '52|')) {
        // Profil Mahasiswa (Bagian 3.1.A)
        return [
            'nim' => '2281050030',
            'nama' => 'LANGIT KALA FAJAR',
            'no_hp' => '08123456789',
            'email' => 'kalafajar@gmail.com',
            'email_kampus' => '-',
            'tempat_lahir' => 'Cirebon',
            'tanggal_lahir' => '2005-02-25',
            'jenis_kelamin' => 'L',
            'fakultas_nama' => 'ILMU TARBIYAH DAN KEGURUAN',
            'program_studi_kode' => '105',
            'program_studi_nama' => 'TADRIS MATEMATIKA',
            'tahun_masuk' => 2022,
            'alamat' => 'Alamat Mahasiswa',
            'nama_bapak' => 'Nama Bapaknya',
            'nama_ibu' => 'Nama Ibunya',
            'jenjang' => 'S1',
            'foto' => 'fotonya.jpeg',
            'ip_kumulatif' => '3.58',
            'status' => 'AKTIF',
            'dosen_wali' => 'NAMA DOSENNYA, M.Kom',
            'dosen_wali_username' => '1234567890',
            'semester_lulus' => null,
            'tanggal_lulus' => null,
        ];
    }

    if (str_contains($token, '53|')) {
        // Profil Dosen (Bagian 3.1.B)
        return [
            'nip' => '198810112011012019',
            'nidn' => '1234567890',
            'nama' => 'BINTANG HADAR',
            'gelar_depan' => '',
            'gelar_belakang' => 'S.T., M.Kom.',
            'no_hp' => '081299887766',
            'no_telp' => '0231001234',
            'alamat' => 'Jl. Perjuangan No. 45 Cirebon',
            'kode_pos' => '45132',
            'nomor_ktp' => '3214569871236547',
            'tempat_lahir' => 'Cirebon',
            'tanggal_lahir' => '1988-10-11',
            'golongan' => '4/b',
            'fakultas' => 'ILMU TARBIYAH DAN KEGURUAN',
            'program_studi' => 'S1 - INFORMATIKA',
            'email_kampus' => 'bintanghadar@uinssc.ac.id',
            'status' => 'Dosen Tetap',
            'awal_login' => '2024-09-20 09:28:33',
        ];
    }

    return null;
}

/**
 * Status Pembayaran UKT Mahasiswa
 * Sesuai Tahap 8: Endpoint UKT belum tersedia dalam Dokumentasi API v2.
 * Sistem mempertahankan mekanisme verifikasi administrasi UKT lokal FITK.
 *
 * @param string $nim
 * @return array
 */
function api_cek_status_ukt(string $nim): array
{
    require_once __DIR__ . '/../config/database.php';
    $pdo = getDbConnection();
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT status_ukt FROM mahasiswa WHERE nim = ? LIMIT 1");
        $stmt->execute([$nim]);
        $row = $stmt->fetch();
        if ($row && !empty($row['status_ukt'])) {
            return [
                'ok' => true,
                'source' => 'local_db',
                'status_ukt' => $row['status_ukt'],
                'pesan' => 'Status UKT diverifikasi melalui data administrasi fakultas (API pembayaran UKT belum tersedia pada Bridge API v2).',
            ];
        }
    }

    return [
        'ok' => true,
        'source' => 'local_default',
        'status_ukt' => 'Menunggu Verifikasi',
        'pesan' => 'Status UKT menunggu verifikasi panitia administrasi FITK.',
    ];
}
