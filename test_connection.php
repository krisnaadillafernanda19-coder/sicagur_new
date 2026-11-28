<?php
/**
 * Pengujian Koneksi Database - Sistem Informasi PLP dan Magang
 * 
 * File ini digunakan untuk menguji konektivitas PDO ke database MySQL Laragon
 * secara visual melalui peramban (browser) tanpa mengekspos kata sandi atau data kredensial sensitif.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Diagnostik hanya untuk Administrator (tidak boleh publik)
requireRole(ROLE_ADMIN, 'index.php');

$diag = testDbConnection();
$pdoLoaded = extension_loaded('pdo');
$pdoMysqlLoaded = extension_loaded('pdo_mysql');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uji Koneksi Database | SI PLP &amp; Magang</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --bg-color: #0b1120;
            --surface-color: #131d32;
            --surface-card: #1e293b;
            --border-color: rgba(255, 255, 255, 0.08);
            --primary: #3b82f6;
            --primary-light: #60a5fa;
            --success: #10b981;
            --success-bg: rgba(16, 185, 129, 0.12);
            --danger: #ef4444;
            --danger-bg: rgba(239, 68, 68, 0.12);
            --warning: #f59e0b;
            --warning-bg: rgba(245, 158, 11, 0.12);
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --text-dim: #64748b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--bg-color);
            background-image:
                radial-gradient(at 0% 0%, rgba(59, 130, 246, 0.15) 0px, transparent 50%),
                radial-gradient(at 100% 100%, rgba(16, 185, 129, 0.1) 0px, transparent 50%);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }

        .container {
            width: 100%;
            max-width: 760px;
        }

        .card {
            background: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 20px;
            padding: 36px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(12px);
        }

        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 20px;
        }

        .header-title {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .icon-badge {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: rgba(59, 130, 246, 0.15);
            border: 1px solid rgba(59, 130, 246, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-light);
        }

        .header-title h1 {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--text-main);
            letter-spacing: -0.02em;
        }

        .header-title p {
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 9999px;
            font-size: 0.825rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .status-badge.success {
            background: var(--success-bg);
            color: var(--success);
            border: 1px solid rgba(16, 185, 129, 0.3);
        }

        .status-badge.error {
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: currentColor;
            box-shadow: 0 0 10px currentColor;
        }

        .banner-message {
            background:
                <?php echo $diag['success'] ? 'var(--success-bg)' : 'var(--danger-bg)'; ?>
            ;
            border: 1px solid
                <?php echo $diag['success'] ? 'rgba(16, 185, 129, 0.3)' : 'rgba(239, 68, 68, 0.3)'; ?>
            ;
            color:
                <?php echo $diag['success'] ? 'var(--text-main)' : '#fca5a5'; ?>
            ;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .grid-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .info-item {
            background: var(--surface-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px;
        }

        .info-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-dim);
            margin-bottom: 6px;
        }

        .info-value {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-main);
            word-break: break-all;
        }

        .info-value.secure {
            color: var(--success);
            font-family: monospace;
            font-size: 0.875rem;
        }

        .tables-section {
            background: var(--surface-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 28px;
        }

        .tables-title {
            font-size: 0.95rem;
            font-weight: 700;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .badge-count {
            background: rgba(59, 130, 246, 0.2);
            color: var(--primary-light);
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .tables-empty {
            color: var(--warning);
            background: var(--warning-bg);
            border: 1px dashed rgba(245, 158, 11, 0.4);
            border-radius: 10px;
            padding: 14px 18px;
            font-size: 0.875rem;
            line-height: 1.5;
        }

        .tables-list {
            list-style: none;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }

        .table-pill {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border-color);
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.825rem;
            font-family: monospace;
            color: var(--primary-light);
        }

        .action-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            border-top: 1px solid var(--border-color);
            padding-top: 20px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
            cursor: pointer;
            border: none;
        }

        .btn-primary {
            background: var(--primary);
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #2563eb;
            transform: translateY(-1px);
        }

        .btn-outline {
            background: transparent;
            color: var(--text-muted);
            border: 1px solid var(--border-color);
        }

        .btn-outline:hover {
            color: var(--text-main);
            background: rgba(255, 255, 255, 0.05);
        }

        .security-notice {
            font-size: 0.775rem;
            color: var(--text-dim);
            display: flex;
            align-items: center;
            gap: 6px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="card">
            <header class="header">
                <div class="header-title">
                    <div class="icon-badge">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                        </svg>
                    </div>
                    <div>
                        <h1>Pengujian Koneksi Database</h1>
                        <p>Sistem Informasi PLP dan Magang (PDO Driver)</p>
                    </div>
                </div>
                <div>
                    <?php if ($diag['success']): ?>
                        <span class="status-badge success">
                            <span class="status-dot"></span> Terhubung
                        </span>
                    <?php else: ?>
                        <span class="status-badge error">
                            <span class="status-dot"></span> Gagal Terhubung
                        </span>
                    <?php endif; ?>
                </div>
            </header>

            <div class="banner-message">
                <strong>Status:</strong> <?php echo htmlspecialchars($diag['message']); ?>
            </div>

            <div class="grid-info">
                <div class="info-item">
                    <div class="info-label">Host Database</div>
                    <div class="info-value">
                        <?php echo htmlspecialchars($diag['host']); ?>:<?php echo htmlspecialchars((string) $diag['port']); ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Nama Database</div>
                    <div class="info-value"><?php echo htmlspecialchars($diag['database']); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Pengguna (User)</div>
                    <div class="info-value"><?php echo htmlspecialchars($diag['user']); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Kata Sandi (Password)</div>
                    <div class="info-value secure">[DIKOSONGKAN / DIRAHSIAKAN]</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Driver Database</div>
                    <div class="info-value">
                        <?php echo $pdoMysqlLoaded ? 'PDO MySQL (Aktif)' : 'PDO MySQL (Tidak Aktif)'; ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Versi MySQL Server</div>
                    <div class="info-value"><?php echo htmlspecialchars($diag['server_version'] ?? 'N/A'); ?></div>
                </div>
            </div>

            <div class="tables-section">
                <div class="tables-title">
                    <span>Tabel di Database `<?php echo htmlspecialchars($diag['database']); ?>`</span>
                    <span class="badge-count"><?php echo (int) $diag['tables_count']; ?> Tabel Ditemukan</span>
                </div>

                <?php if ($diag['tables_count'] === 0): ?>
                    <div class="tables-empty">
                        <strong>Perhatian:</strong> Database <code><?php echo htmlspecialchars($diag['database']); ?></code>
                        saat ini belum memiliki tabel sama sekali. Struktur tabel (seperti tabel pengguna/akun) belum dibuat
                        dan akan disiapkan pada tahap migrasi skema database selanjutnya.
                    </div>
                <?php else: ?>
                    <ul class="tables-list">
                        <?php foreach ($diag['tables'] as $tbl): ?>
                            <li class="table-pill"><?php echo htmlspecialchars($tbl); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="action-bar">
                <div class="security-notice">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    Kredensial sensitif disembunyikan untuk menjaga keamanan sistem.
                </div>
                <div style="display: flex; gap: 8px;">
                    <a href="test_connection.php" class="btn btn-outline">Muat Ulang</a>
                    <a href="index.php" class="btn btn-primary">&larr; Kembali ke Login</a>
                </div>
            </div>
        </div>
    </div>
</body>

</html>