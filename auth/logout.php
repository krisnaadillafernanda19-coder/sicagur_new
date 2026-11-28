<?php
/**
 * Handler Logout Pengguna - SICAGUR+ FITK
 * Terintegrasi dengan Bridge API v2 (POST /api/v2/logout)
 * 
 * Alur Logout (Tahap 6):
 * 1. Panggil POST /api/v2/logout menggunakan Bearer Token yang aktif.
 * 2. Hapus token dari session lokal.
 * 3. Hapus seluruh data autentikasi session.
 * 4. Hancurkan session lokal dan arahkan pengguna kembali ke halaman login.
 * 5. Apabila pemanggilan API logout gagal, tetap akhiri session lokal dengan aman
 *    dan catat kegagalannya tanpa menyimpan token mentah.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_client.php';
require_once __DIR__ . '/../includes/auth.php';

$apiToken = $_SESSION['api_token'] ?? null;

if (!empty($apiToken)) {
    try {
        bridge_api_logout($apiToken);
    } catch (\Throwable $e) {
        // Jangan pernah mencatat token mentah ke log (Tahap 5 & Tahap 6)
        error_log('[API_LOGOUT_NOTICE] Sesi API portal dicabut dengan peringatan: ' . $e->getMessage());
    }
}

// Hapus token dan data autentikasi dari session
unset($_SESSION['api_token']);
unset($_SESSION['auth_source']);

// Hancurkan session dan bersihkan cookie
logoutUser();

// Arahkan kembali ke halaman login dengan pesan konfirmasi
header('Location: ../index.php?status=logout_success');
exit;
