<?php
/**
 * Pemroses Autentikasi Login - SICAGUR+ FITK
 * Terintegrasi dengan Bridge API v2 UIN Siber Syekh Nurjati Cirebon
 * 
 * Alur Autentikasi:
 * 1. Mahasiswa & DPL: Autentikasi ke Bridge API v2 (POST /api/v2/portal/login)
 *    - Validasi token & role
 *    - Verifikasi khusus DPL (role dosen di API harus memiliki penugasan DPL di SICAGUR+)
 *    - Sinkronisasi profil otomatis (GET /api/v2/profil)
 *    - Simpan session & Bearer token di sisi server
 *    - Fallback ke kredensial lokal jika mode pengujian lokal aktif
 * 2. Administrator, Guru Pamong, Mentor, dan Mitra: Autentikasi lokal PDO
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/api_client.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/local_test_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

// Pastikan hanya melayani metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

// Ambil dan bersihkan data masukan
$identity = trim($_POST['identity'] ?? '');
$password = $_POST['password'] ?? '';
$roleDipilih = trim($_POST['role'] ?? '');

// Simpan identifier lama untuk kenyamanan pengisian ulang form
$_SESSION['old_identity'] = $identity;

// 1. Validasi masukan dasar
$errors = [];
if ($identity === '') {
    $errors[] = 'Email, NIM, atau NIP/Username wajib diisi.';
}
if ($password === '') {
    $errors[] = 'Password wajib diisi.';
}

if (!empty($errors)) {
    $_SESSION['auth_error'] = implode(' ', $errors);
    header('Location: ../index.php');
    exit;
}

// 2. Pemeriksaan koneksi database PDO
$pdo = getDbConnection();
if (!$pdo) {
    $_SESSION['auth_error'] = 'Koneksi ke database lokal SICAGUR+ FITK terputus. Pastikan database MySQL aktif.';
    header('Location: ../index.php');
    exit;
}

$roleNormalized = normalizeRole($roleDipilih);

// =========================================================================
// A. JALUR INTEGRASI BRIDGE API v2 (UNTUK MAHASISWA & DPL)
// =========================================================================
if ($roleNormalized === ROLE_MAHASISWA || $roleNormalized === ROLE_DPL) {
    $apiResp = bridge_api_login($identity, $password);

    if ($apiResp['success'] && !empty($apiResp['token'])) {
        $token = $apiResp['token'];
        $apiUser = $apiResp['user'];
        $apiRole = strtolower($apiUser['role'] ?? '');

        // Validasi kesesuaian role API dengan role pilihan
        if ($roleNormalized === ROLE_MAHASISWA && $apiRole !== 'mahasiswa') {
            $_SESSION['auth_error'] = 'Akun portal Anda memiliki role "' . htmlspecialchars($apiRole) . '", bukan Mahasiswa. Silakan pilih role yang sesuai.';
            header('Location: ../index.php');
            exit;
        }

        if ($roleNormalized === ROLE_DPL && !in_array($apiRole, ['dosen', 'dpl'], true)) {
            $_SESSION['auth_error'] = 'Akun portal Anda memiliki role "' . htmlspecialchars($apiRole) . '", bukan Dosen. Silakan pilih role yang sesuai.';
            header('Location: ../index.php');
            exit;
        }

        // -----------------------------------------------------------------
        // VERIFIKASI KHUSUS DOSEN -> DPL (Tahap 3 & Tahap 7)
        // Role "dosen" pada API tidak otomatis berarti DPL.
        // Dosen wajib memiliki penugasan / role DPL sah di database lokal.
        // -----------------------------------------------------------------
        if ($roleNormalized === ROLE_DPL) {
            $stmtDpl = $pdo->prepare("
                SELECT u.*, d.id AS dpl_table_id, d.nidn, d.nip 
                FROM users u 
                INNER JOIN dpl d ON d.user_id = u.id 
                WHERE u.username = :ident1 OR d.nip = :ident2 OR d.nidn = :ident3 OR u.email = :ident4 
                LIMIT 1
            ");
            $stmtDpl->execute([
                'ident1' => $identity,
                'ident2' => $identity,
                'ident3' => $identity,
                'ident4' => $identity,
            ]);
            $localDpl = $stmtDpl->fetch();

            if (!$localDpl) {
                // Pengguna dosen tidak memiliki penugasan DPL (Tahap 7)
                $_SESSION['auth_error'] = 'Akun Dosen Anda terverifikasi di portal kampus, namun belum memiliki penugasan aktif sebagai Dosen Pembimbing Lapangan (DPL) di SICAGUR+ FITK. Silakan hubungi Panitia PLP / Administrator.';
                header('Location: ../index.php');
                exit;
            }

            // Dosen terverifikasi sebagai DPL sah -> Sinkronisasi profil
            $profResp = bridge_api_get_profil($token);
            $profData = ($profResp['success'] && is_array($profResp['data'])) ? $profResp['data'] : [];

            $pdo->beginTransaction();
            try {
                // Update profil DPL secara aman tanpa menimpa data lokal non-kosong jika API kosong
                $stmtUpdUser = $pdo->prepare("UPDATE users SET nama = COALESCE(NULLIF(:nama, ''), nama), auth_provider = 'api_portal', is_active = 1 WHERE id = :id");
                $stmtUpdUser->execute([
                    'nama' => $profData['nama'] ?? $apiUser['nama'] ?? '',
                    'id' => $localDpl['id'],
                ]);

                $stmtUpdDpl = $pdo->prepare("
                    UPDATE dpl SET 
                        nip = COALESCE(NULLIF(:nip, ''), nip),
                        nidn = COALESCE(NULLIF(:nidn, ''), nidn),
                        gelar_depan = COALESCE(NULLIF(:gelar_depan, ''), gelar_depan),
                        gelar_belakang = COALESCE(NULLIF(:gelar_belakang, ''), gelar_belakang),
                        fakultas = COALESCE(NULLIF(:fakultas, ''), fakultas),
                        program_studi = COALESCE(NULLIF(:prodi, ''), program_studi),
                        no_hp = COALESCE(NULLIF(:no_hp, ''), no_hp),
                        alamat = COALESCE(NULLIF(:alamat, ''), alamat),
                        email_kampus = COALESCE(NULLIF(:email_kampus, ''), email_kampus),
                        status_kepegawaian = COALESCE(NULLIF(:status_kpg, ''), status_kepegawaian)
                    WHERE id = :dpl_id
                ");
                $stmtUpdDpl->execute([
                    'nip' => $profData['nip'] ?? $identity,
                    'nidn' => $profData['nidn'] ?? null,
                    'gelar_depan' => $profData['gelar_depan'] ?? null,
                    'gelar_belakang' => $profData['gelar_belakang'] ?? null,
                    'fakultas' => $profData['fakultas'] ?? null,
                    'prodi' => $profData['program_studi'] ?? null,
                    'no_hp' => $profData['no_hp'] ?? null,
                    'alamat' => $profData['alamat'] ?? null,
                    'email_kampus' => $profData['email_kampus'] ?? null,
                    'status_kpg' => $profData['status'] ?? null,
                    'dpl_id' => $localDpl['dpl_table_id'],
                ]);

                // Ambil data user terbaru untuk session
                $stmtFresh = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmtFresh->execute([$localDpl['id']]);
                $userData = $stmtFresh->fetch();

                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("[DPL_SYNC_ERROR] " . $e->getMessage());
                $userData = $localDpl;
            }

            // Simpan Bearer token di session server secara aman (Tahap 5)
            $_SESSION['api_token'] = $token;
            $_SESSION['auth_source'] = 'bridge_api_v2';
            unset($_SESSION['old_identity']);
            unset($_SESSION['auth_error']);

            loginUser($userData);
            header('Location: ' . getRoleDashboardUrl(ROLE_DPL, '../'));
            exit;
        }

        // -----------------------------------------------------------------
        // SINKRONISASI AKUN & PROFIL MAHASISWA (Tahap 2, 3 & 4)
        // -----------------------------------------------------------------
        if ($roleNormalized === ROLE_MAHASISWA) {
            $profResp = bridge_api_get_profil($token);
            if (!$profResp['success']) {
                $_SESSION['auth_error'] = $profResp['message'] ?: 'Gagal mengambil data profil mahasiswa dari portal kampus.';
                header('Location: ../index.php');
                exit;
            }

            $profData = is_array($profResp['data']) ? $profResp['data'] : [];
            $nim = trim((string) ($profData['nim'] ?? $apiUser['username'] ?? $identity));
            $nama = trim((string) ($profData['nama'] ?? $apiUser['nama'] ?? 'Mahasiswa PLP'));
            $rawEmail = trim((string) ($profData['email'] ?? ''));
            $email = (!empty($rawEmail) && $rawEmail !== '-')
                ? strtolower($rawEmail)
                : (strtolower($nim) . '@uinssc.ac.id');
            $noHp = !empty($profData['no_hp']) ? trim((string) $profData['no_hp']) : null;
            $rawFakultas = trim((string) ($profData['fakultas_nama'] ?? $profData['fakultas'] ?? ''));
            $rawProdi = trim((string) ($profData['program_studi_nama'] ?? $profData['program_studi'] ?? ''));
            $tahunMasuk = !empty($profData['tahun_masuk']) ? (int) $profData['tahun_masuk'] : null;
            $statusAkademik = !empty($profData['status']) ? trim((string) $profData['status']) : 'AKTIF';
            $alamat = !empty($profData['alamat']) ? trim((string) $profData['alamat']) : null;

            if ($nim === '') {
                $_SESSION['auth_error'] = 'NIM mahasiswa tidak ditemukan pada respon portal kampus.';
                header('Location: ../index.php');
                exit;
            }

            // -----------------------------------------------------------------
            // VALIDASI KETAT KHUSUS MAHASISWA FITK (Backend Enforcement)
            // -----------------------------------------------------------------
            if ($rawFakultas === '') {
                $_SESSION['auth_error'] = 'Data fakultas pada akun portal Anda tidak ditemukan atau tidak valid. Silakan hubungi Administrator untuk verifikasi data akademik.';
                header('Location: ../index.php');
                exit;
            }

            if (!is_fakultas_fitk($rawFakultas)) {
                $_SESSION['auth_error'] = 'Mohon maaf, sistem SICAGUR+ hanya diperuntukkan bagi mahasiswa Fakultas Ilmu Tarbiyah dan Keguruan (FITK).';
                header('Location: ../index.php');
                exit;
            }

            if ($rawProdi === '' || !is_prodi_fitk($rawProdi)) {
                $_SESSION['auth_error'] = 'Program studi Anda tidak terdaftar di bawah Fakultas Ilmu Tarbiyah dan Keguruan (FITK). Silakan hubungi Administrator.';
                header('Location: ../index.php');
                exit;
            }

            // Standarisasi nama fakultas resmi FITK
            $fakultas = FAKULTAS_FITK;
            $prodi = $rawProdi;

            // Gunakan transaksi database untuk menjamin konsistensi & idempotensi (Tahap 2)
            $pdo->beginTransaction();
            try {
                // 1. Periksa keberadaan data di tabel mahasiswa berdasarkan NIM
                $stmtMhs = $pdo->prepare("SELECT * FROM mahasiswa WHERE nim = ? LIMIT 1");
                $stmtMhs->execute([$nim]);
                $existingMhs = $stmtMhs->fetch(PDO::FETCH_ASSOC);

                // 2. Periksa keberadaan akun user berdasarkan username (NIM atau identifier login)
                $stmtUserByUname = $pdo->prepare("SELECT * FROM users WHERE username = ? OR username = ? LIMIT 1");
                $stmtUserByUname->execute([$nim, $identity]);
                $userByUname = $stmtUserByUname->fetch(PDO::FETCH_ASSOC);

                // 3. Periksa keberadaan akun user berdasarkan email
                $stmtUserByEmail = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
                $stmtUserByEmail->execute([$email]);
                $userByEmail = $stmtUserByEmail->fetch(PDO::FETCH_ASSOC);

                $targetUser = null;
                $targetMhs = null;

                if ($existingMhs) {
                    // NIM sudah terdaftar pada tabel mahasiswa
                    $targetMhs = $existingMhs;

                    // Ambil akun user pemilik data mahasiswa ini
                    $stmtUserOfMhs = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
                    $stmtUserOfMhs->execute([$existingMhs['user_id']]);
                    $userOfMhs = $stmtUserOfMhs->fetch(PDO::FETCH_ASSOC);

                    if ($userOfMhs) {
                        // Pastikan role akun adalah mahasiswa
                        if ($userOfMhs['role'] !== ROLE_MAHASISWA) {
                            $pdo->rollBack();
                            $_SESSION['auth_error'] = 'Konflik relasi: Akun yang terhubung dengan NIM ' . htmlspecialchars($nim) . ' terdaftar sebagai peran "' . htmlspecialchars(getRoleLabel($userOfMhs['role'])) . '". Silakan hubungi Administrator.';
                            header('Location: ../index.php');
                            exit;
                        }
                        $targetUser = $userOfMhs;
                    } else {
                        // Jika entri mahasiswa ada tapi relasi user_id hilang, hubungkan ke userByUname atau buatkan user baru
                        if ($userByUname && $userByUname['role'] === ROLE_MAHASISWA) {
                            $targetUser = $userByUname;
                            $pdo->prepare("UPDATE mahasiswa SET user_id = ? WHERE id = ?")->execute([$targetUser['id'], $targetMhs['id']]);
                        } else {
                            $dummyHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                            $stmtInsUser = $pdo->prepare("
                                INSERT INTO users (nama, username, email, password, role, is_active, auth_provider) 
                                VALUES (:nama, :username, :email, :password, 'mahasiswa', 1, 'api_portal')
                            ");
                            $stmtInsUser->execute([
                                'nama' => $nama,
                                'username' => $nim,
                                'email' => $email,
                                'password' => $dummyHash,
                            ]);
                            $newUserId = (int) $pdo->lastInsertId();
                            $pdo->prepare("UPDATE mahasiswa SET user_id = ? WHERE id = ?")->execute([$newUserId, $targetMhs['id']]);
                            $targetUser = $pdo->query("SELECT * FROM users WHERE id = $newUserId")->fetch(PDO::FETCH_ASSOC);
                        }
                    }

                    // Pembersihan orphan user tanpa data mahasiswa (misal record gagal dari bug sebelumnya)
                    if ($userByUname && (int) $userByUname['id'] !== (int) $targetUser['id']) {
                        $chkOrphan = $pdo->prepare("SELECT COUNT(*) FROM mahasiswa WHERE user_id = ?");
                        $chkOrphan->execute([$userByUname['id']]);
                        if ((int) $chkOrphan->fetchColumn() === 0) {
                            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userByUname['id']]);
                        }
                    }

                    // Penanganan konflik email: jika email API dipakai oleh akun lain yang aktif
                    if ($userByEmail && (int) $userByEmail['id'] !== (int) $targetUser['id']) {
                        $chkEmailOrphan = $pdo->prepare("SELECT COUNT(*) FROM mahasiswa WHERE user_id = ?");
                        $chkEmailOrphan->execute([$userByEmail['id']]);
                        if ((int) $chkEmailOrphan->fetchColumn() === 0) {
                            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userByEmail['id']]);
                        } else {
                            // Email terdaftar pada mahasiswa lain -> Pertahankan email lokal untuk mencegah Duplicate entry
                            $email = $targetUser['email'];
                        }
                    }

                } elseif ($userByUname || $userByEmail) {
                    // NIM belum ada di tabel mahasiswa, tetapi akun user sudah ada
                    $candidateUser = $userByUname ?: $userByEmail;

                    // Periksa apakah akun user ini sudah memiliki record mahasiswa dengan NIM berbeda
                    $stmtChkCandidateMhs = $pdo->prepare("SELECT * FROM mahasiswa WHERE user_id = ? LIMIT 1");
                    $stmtChkCandidateMhs->execute([$candidateUser['id']]);
                    $candidateMhs = $stmtChkCandidateMhs->fetch(PDO::FETCH_ASSOC);

                    if ($candidateMhs && !empty($candidateMhs['nim']) && $candidateMhs['nim'] !== $nim) {
                        $pdo->rollBack();
                        $_SESSION['auth_error'] = 'Konflik identitas: Akun lokal (' . htmlspecialchars($candidateUser['username']) . ') telah terdaftar dengan NIM berbeda (' . htmlspecialchars($candidateMhs['nim']) . '). Silakan hubungi Administrator.';
                        header('Location: ../index.php');
                        exit;
                    }

                    if ($candidateUser['role'] !== ROLE_MAHASISWA) {
                        $pdo->rollBack();
                        $_SESSION['auth_error'] = 'Alamat email atau username portal sudah terdaftar untuk peran non-mahasiswa (' . htmlspecialchars(getRoleLabel($candidateUser['role'])) . '). Silakan hubungi Administrator.';
                        header('Location: ../index.php');
                        exit;
                    }

                    $targetUser = $candidateUser;

                    if ($candidateMhs) {
                        $targetMhs = $candidateMhs;
                        if (empty($targetMhs['nim'])) {
                            $pdo->prepare("UPDATE mahasiswa SET nim = ? WHERE id = ?")->execute([$nim, $targetMhs['id']]);
                            $targetMhs['nim'] = $nim;
                        }
                    } else {
                        $stmtInsMhs = $pdo->prepare("
                            INSERT INTO mahasiswa (user_id, nim, program_studi, fakultas, no_hp, alamat, tahun_masuk, status_akademik, status_ukt, is_pjj) 
                            VALUES (:user_id, :nim, :prodi, :fakultas, :no_hp, :alamat, :tahun_masuk, :status_akademik, 'Menunggu Verifikasi', 0)
                        ");
                        $stmtInsMhs->execute([
                            'user_id' => $targetUser['id'],
                            'nim' => $nim,
                            'prodi' => $prodi,
                            'fakultas' => $fakultas,
                            'no_hp' => $noHp,
                            'alamat' => $alamat,
                            'tahun_masuk' => $tahunMasuk,
                            'status_akademik' => $statusAkademik,
                        ]);
                        $newMhsId = (int) $pdo->lastInsertId();
                        $targetMhs = $pdo->query("SELECT * FROM mahasiswa WHERE id = $newMhsId")->fetch(PDO::FETCH_ASSOC);
                    }

                } else {
                    // Akun baru murni (belum ada di users maupun mahasiswa)
                    $dummyHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                    $stmtInsUser = $pdo->prepare("
                        INSERT INTO users (nama, username, email, password, role, is_active, auth_provider) 
                        VALUES (:nama, :username, :email, :password, 'mahasiswa', 1, 'api_portal')
                    ");
                    $stmtInsUser->execute([
                        'nama' => $nama,
                        'username' => $nim,
                        'email' => $email,
                        'password' => $dummyHash,
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();

                    $stmtInsMhs = $pdo->prepare("
                        INSERT INTO mahasiswa (user_id, nim, program_studi, fakultas, no_hp, alamat, tahun_masuk, status_akademik, status_ukt, is_pjj) 
                        VALUES (:user_id, :nim, :prodi, :fakultas, :no_hp, :alamat, :tahun_masuk, :status_akademik, 'Menunggu Verifikasi', 0)
                    ");
                    $stmtInsMhs->execute([
                        'user_id' => $newUserId,
                        'nim' => $nim,
                        'prodi' => $prodi,
                        'fakultas' => $fakultas,
                        'no_hp' => $noHp,
                        'alamat' => $alamat,
                        'tahun_masuk' => $tahunMasuk,
                        'status_akademik' => $statusAkademik,
                    ]);
                    $newMhsId = (int) $pdo->lastInsertId();

                    $targetUser = $pdo->query("SELECT * FROM users WHERE id = $newUserId")->fetch(PDO::FETCH_ASSOC);
                    $targetMhs = $pdo->query("SELECT * FROM mahasiswa WHERE id = $newMhsId")->fetch(PDO::FETCH_ASSOC);
                }

                // -------------------------------------------------------------
                // UPDATE PROFIL AMAN (IDEMPOTENT & PRESERVE LOCAL DATA)
                // -------------------------------------------------------------
                // Pastikan email tidak bentrok dengan user lain sebelum update
                $stmtCheckEmailClash = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
                $stmtCheckEmailClash->execute([$email, $targetUser['id']]);
                $hasEmailClash = $stmtCheckEmailClash->fetch();

                if (!$hasEmailClash) {
                    $stmtUpdUser = $pdo->prepare("
                        UPDATE users SET 
                            nama = :nama, 
                            email = :email,
                            auth_provider = 'api_portal',
                            is_active = 1
                        WHERE id = :id
                    ");
                    $stmtUpdUser->execute([
                        'nama' => $nama,
                        'email' => $email,
                        'id' => $targetUser['id'],
                    ]);
                } else {
                    $stmtUpdUser = $pdo->prepare("
                        UPDATE users SET 
                            nama = :nama, 
                            auth_provider = 'api_portal',
                            is_active = 1
                        WHERE id = :id
                    ");
                    $stmtUpdUser->execute([
                        'nama' => $nama,
                        'id' => $targetUser['id'],
                    ]);
                }

                // Update data mahasiswa (pertahankan status_ukt, is_pjj, dan semester lokal)
                $stmtUpdMhs = $pdo->prepare("
                    UPDATE mahasiswa SET 
                        program_studi = COALESCE(NULLIF(:prodi, ''), program_studi),
                        fakultas = COALESCE(NULLIF(:fakultas, ''), fakultas),
                        no_hp = COALESCE(NULLIF(:no_hp, ''), no_hp),
                        alamat = COALESCE(NULLIF(:alamat, ''), alamat),
                        tahun_masuk = COALESCE(:tahun_masuk, tahun_masuk),
                        status_akademik = COALESCE(NULLIF(:status_akademik, ''), status_akademik)
                    WHERE id = :mhs_id
                ");
                $stmtUpdMhs->execute([
                    'prodi' => $prodi,
                    'fakultas' => $fakultas,
                    'no_hp' => $noHp,
                    'alamat' => $alamat,
                    'tahun_masuk' => $tahunMasuk,
                    'status_akademik' => $statusAkademik,
                    'mhs_id' => $targetMhs['id'],
                ]);

                // Ambil data user terbaru untuk session
                $stmtFresh = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmtFresh->execute([$targetUser['id']]);
                $userData = $stmtFresh->fetch(PDO::FETCH_ASSOC);

                // Commit transaksi database
                $pdo->commit();

            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("[LOGIN_SYNC_ERROR] " . $e->getMessage());
                $_SESSION['auth_error'] = 'Terjadi kesalahan saat menyelaraskan data akun mahasiswa dengan portal kampus. Silakan coba kembali atau hubungi Administrator.';
                header('Location: ../index.php');
                exit;
            }

            // Simpan Bearer token di session server secara aman (Tahap 5)
            $_SESSION['api_token'] = $token;
            $_SESSION['auth_source'] = 'bridge_api_v2';
            unset($_SESSION['old_identity']);
            unset($_SESSION['auth_error']);

            loginUser($userData);
            header('Location: ' . getRoleDashboardUrl(ROLE_MAHASISWA, '../'));
            exit;
        }
    }

    if (sicagur_local_test_enabled()) {
        try {
            $stmtLocal = $pdo->prepare("SELECT * FROM users WHERE (username = :u OR email = :e) AND auth_provider = 'local' LIMIT 1");
            $stmtLocal->execute(['u' => $identity, 'e' => $identity]);
            $localUser = $stmtLocal->fetch();

            if ($localUser && password_verify($password, $localUser['password'] ?? '')) {
                if ((int) ($localUser['is_active'] ?? 0) !== 1) {
                    $_SESSION['auth_error'] = 'Akun Anda sedang dinonaktifkan. Silakan hubungi Administrator.';
                    header('Location: ../index.php');
                    exit;
                }

                if (normalizeRole($localUser['role'] ?? '') === $roleNormalized) {
                    if ($roleNormalized === ROLE_MAHASISWA) {
                        $mhsCheck = $pdo->prepare("SELECT fakultas, program_studi FROM mahasiswa WHERE user_id = ? LIMIT 1");
                        $mhsCheck->execute([$localUser['id']]);
                        $localMhs = $mhsCheck->fetch();
                        if (!$localMhs || !is_mahasiswa_fitk($localMhs)) {
                            $_SESSION['auth_error'] = 'Mohon maaf, sistem SICAGUR+ hanya diperuntukkan bagi mahasiswa Fakultas Ilmu Tarbiyah dan Keguruan (FITK).';
                            header('Location: ../index.php');
                            exit;
                        }
                    }
                    unset($_SESSION['old_identity'], $_SESSION['auth_error'], $_SESSION['api_token']);
                    $_SESSION['auth_source'] = 'local_fallback';
                    loginUser($localUser);
                    header('Location: ' . getRoleDashboardUrl($localUser['role'], '../'));
                    exit;
                }
            }
        } catch (\Throwable $t) {
            error_log('[LOCAL_TEST_AUTH_ERROR] ' . $t->getMessage());
        }
    }

    // Tampilkan pesan error resmi dalam Bahasa Indonesia yang mudah dipahami (Tahap 7)
    $_SESSION['auth_error'] = $apiResp['message'] ?: 'Email/NIM atau password portal salah. Silakan periksa kembali.';
    header('Location: ../index.php');
    exit;
}

// =========================================================================
// B. JALUR AUTENTIKASI LOKAL (ADMIN, GURU PAMONG, MENTOR, MITRA)
// =========================================================================
// Tahap 3: Untuk Administrator, Guru Pamong, Mentor, dan Mitra, pertahankan
// mekanisme autentikasi yang sudah digunakan (database lokal).
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE (username = :username OR email = :email) LIMIT 1");
    $stmt->execute([
        'username' => $identity,
        'email' => $identity,
    ]);
    $user = $stmt->fetch();

    if (!$user) {
        $_SESSION['auth_error'] = 'Email/Username atau Kata Sandi yang dimasukkan tidak sesuai.';
        header('Location: ../index.php');
        exit;
    }

    // Verifikasi kata sandi aman (password_hash)
    $passwordField = $user['password'] ?? '';
    if (!password_verify($password, $passwordField)) {
        $_SESSION['auth_error'] = 'Email/Username atau Kata Sandi yang dimasukkan tidak sesuai.';
        header('Location: ../index.php');
        exit;
    }

    // Periksa status aktif akun
    if (isset($user['is_active']) && (int) $user['is_active'] !== 1) {
        $_SESSION['auth_error'] = 'Akun Anda sedang dinonaktifkan. Silakan hubungi Administrator.';
        header('Location: ../index.php');
        exit;
    }

    // Validasi pilihan "Masuk sebagai"
    if ($roleDipilih !== '' && normalizeRole($user['role'] ?? '') !== $roleNormalized) {
        $_SESSION['auth_error'] = 'Akun ini terdaftar sebagai role "' . getRoleLabel($user['role'] ?? '') . '". Pilih role "Masuk sebagai" yang sesuai.';
        header('Location: ../index.php');
        exit;
    }

    // Validasi tambahan jika login role mahasiswa via database lokal
    if (normalizeRole($user['role'] ?? '') === ROLE_MAHASISWA) {
        $stmtMhs = $pdo->prepare("SELECT fakultas, program_studi FROM mahasiswa WHERE user_id = ? LIMIT 1");
        $stmtMhs->execute([$user['id']]);
        $localMhs = $stmtMhs->fetch();
        if (!$localMhs || !is_mahasiswa_fitk($localMhs)) {
            $_SESSION['auth_error'] = 'Mohon maaf, sistem SICAGUR+ hanya diperuntukkan bagi mahasiswa Fakultas Ilmu Tarbiyah dan Keguruan (FITK).';
            header('Location: ../index.php');
            exit;
        }
    }

    // Hapus temporary sesi form
    unset($_SESSION['old_identity']);
    unset($_SESSION['auth_error']);
    $_SESSION['auth_source'] = 'local_db';

    // Simpan sesi login
    loginUser($user);

    $role = $user['role'] ?? ROLE_MAHASISWA;
    if (in_array(normalizeRole($role), [ROLE_MITRA, ROLE_PAMONG, ROLE_MENTOR], true) && (int) ($user['must_change_password'] ?? 0) === 1) {
        header('Location: ../pages/' . normalizeRole($role) . '/profil.php?mode=password');
        exit;
    }

    header('Location: ' . getRoleDashboardUrl($role, '../'));
    exit;

} catch (PDOException $e) {
    $_SESSION['auth_error'] = 'Terjadi kesalahan kueri database saat memvalidasi akun.';
    error_log('[LOGIN_QUERY_ERROR] ' . $e->getMessage());
    header('Location: ../index.php');
    exit;
}
