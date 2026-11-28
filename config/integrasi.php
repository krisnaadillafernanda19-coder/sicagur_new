<?php
/**
 * Konfigurasi Bridge API v2 UIN Siber Syekh Nurjati Cirebon
 * Sistem Informasi Pengenalan Lapangan Persekolahan (PLP) - SICAGUR+ FITK
 * 
 * Sumber Spesifikasi Resmi:
 * 1. Dokumentasi_API_v2_Login_dan_Profil.docx
 * 2. Bridge API v2 (Auth & Profil).json
 */

return [
    // Base URL resmi Bridge API v2
    // Default sesuai dokumentasi: https://bridge.uinssc.ac.id
    // Dapat diubah melalui environment variable BRIDGE_API_BASE_URL
    'base_url' => getenv('BRIDGE_API_BASE_URL') ?: 'https://bridge.uinssc.ac.id',

    // Timeout koneksi dan eksekusi cURL (detik)
    'connect_timeout' => 5,
    'timeout' => 12,

    // Verifikasi SSL (Wajib aktif; jangan menonaktifkan verifikasi SSL)
    'ssl_verify_peer' => true,
    'ssl_verify_host' => 2,

    // File CA Certificate bundle (otomatis mendeteksi cacert Laragon jika php.ini lokal belum memuat cafile)
    'ca_info' => (file_exists('E:/laragon/etc/ssl/cacert.pem'))
        ? 'E:/laragon/etc/ssl/cacert.pem'
        : (ini_get('curl.cainfo') ?: ini_get('openssl.cafile') ?: null),

    // Mode Mock Response untuk pengujian lokal / pengujian akun sampel dokumentasi
    // Sesuai Tahap 9: Pengujian lokal menggunakan mock response jika server API belum dapat diakses
    // atau untuk akun sampel dokumentasi (2281050030 dan 198810112011012019).
    'mock_mode' => (getenv('BRIDGE_API_MOCK_MODE') === 'true') || false,

    // Daftar Endpoint Resmi Bridge API v2
    'endpoints' => [
        'login'     => '/api/v2/portal/login',
        'profil'    => '/api/v2/profil',
        'whoami'    => '/api/v2/whoami',
        'cek_token' => '/api/v2/cek-token',
        'logout'    => '/api/v2/logout',
    ],
];
