<?php
/**
 * Halaman Login SICAGUR+ FITK
 * Fakultas Ilmu Tarbiyah dan Keguruan (FITK) UIN Siber Syekh Nurjati Cirebon
 * Sistem Informasi Calon Guru Terintegrasi Plus - Khusus Pengenalan Lapangan Persekolahan (PLP)
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

if (isLoggedIn()) {
  redirect(getRoleDashboardUrl((string) getCurrentRole()));
}

$authError = $_SESSION['auth_error'] ?? null;
unset($_SESSION['auth_error']);
$oldIdentity = $_SESSION['old_identity'] ?? '';
unset($_SESSION['old_identity']);
$logoutNotice = (isset($_GET['status']) && $_GET['status'] === 'logout_success') ? 'Anda telah berhasil keluar dari sistem SICAGUR+ FITK.' : null;
$dbOk = getDbConnection() !== null;
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Masuk | SICAGUR+ FITK · Pengenalan Lapangan Persekolahan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&family=Inter:wght@400;500;600;700&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>
  <div class="login-wrap">
    <section class="hero">
      <div class="hero-top">
        <img src="assets/images/logo-uinssc.png" alt="Logo UINSSC">
        <div>
          <strong>FAKULTAS ILMU TARBIYAH DAN KEGURUAN</strong>
          <span>UIN Siber Syekh Nurjati Cirebon</span>
        </div>
      </div>
      <div class="hero-main">
        <span class="pill"><?= icon('grad', 14) ?> PORTAL RESMI PLP FITK</span>
        <h1>SICAGUR+ FITK</h1>
        <p class="tagline">Sistem Informasi Calon Guru Terintegrasi Plus</p>
        <p>Layanan terpadu pengelolaan Pengenalan Lapangan Persekolahan (PLP) FITK. Terintegrasi mulai dari pendaftaran,
          penempatan sekolah mitra, kelompok, logbook, portofolio Google Drive, penilaian 5 aspek Juknis 2026, hingga
          monitoring pimpinan.</p>
        <ul class="points">
          <li><?= icon('check-circle', 15) ?> Standar Rubrik Juknis FITK 2026</li>
          <li><?= icon('check-circle', 15) ?> Dokumentasi Google Drive Terverifikasi</li>
          <li><?= icon('check-circle', 15) ?> Monitoring Multi-Role (DPL, Pamong, Mentor, Mitra)</li>
        </ul>
      </div>
      <div class="hero-foot">&copy; <?= date('Y') ?> Fakultas Ilmu Tarbiyah dan Keguruan · UIN Siber Syekh Nurjati
        Cirebon</div>
      <div class="hero-foot">&copy; <?= date('Y') ?> Krisna Adilla Fernanda, Informatika23</div>
    </section>

    <section class="panel">
      <div class="panel-top"><a href="mailto:fitk@uinssc.ac.id"><?= icon('headset', 15) ?> Butuh Bantuan?</a></div>
      <div class="login-card">
        <h2>Selamat Datang</h2>
        <p class="lead">Masuk ke akun SICAGUR+ FITK Anda untuk melanjutkan aktivitas PLP.</p>

        <?php if ($logoutNotice): ?>
          <div class="msg ok"><?= e($logoutNotice) ?></div><?php endif; ?>
        <?php if ($authError): ?>
          <div class="msg bad"><?= icon('alert', 16) ?>
            <div><b>Login gagal</b><br><?= e($authError) ?></div>
          </div>
        <?php endif; ?>
        <?php if (!$dbOk): ?>
          <div class="msg warn"><?= icon('alert', 16) ?>
            <div>Database tidak dapat dihubungi. Pastikan MySQL di Laragon berjalan.</div>
          </div>
        <?php endif; ?>

        <form id="loginForm" action="auth/login.php" method="POST" novalidate>
          <label for="identityInput">Email, NIM, atau NIP/Username *</label>
          <div class="inp"><?= icon('user', 16) ?><input type="text" id="identityInput" name="identity"
              value="<?= e($oldIdentity) ?>" placeholder="Masukkan email, NIM, atau username" autocomplete="username"
              required autofocus></div>
          <div id="identityError" class="client-error"></div>

          <label for="passwordInput">Password *</label>
          <div class="inp"><?= icon('lock', 16) ?><input type="password" id="passwordInput" name="password"
              placeholder="Masukkan password" autocomplete="current-password" required>
            <button type="button" id="togglePassword" class="eye" aria-label="Tampilkan password"><span
                class="icon-eye"><?= icon('eye', 16) ?></span><span class="icon-eye-off"
                style="display:none"><?= icon('eye-off', 16) ?></span></button>
          </div>
          <div id="passwordError" class="client-error"></div>

          <label for="roleSelect">Masuk sebagai *</label>
          <div class="inp"><?= icon('grad', 16) ?>
            <select id="roleSelect" name="role">
              <option value="mahasiswa">Mahasiswa PLP</option>
              <option value="dpl">Dosen Pembimbing Lapangan (DPL)</option>
              <option value="pamong">Guru Pamong (Sekolah)</option>
              <option value="mentor">Mentor (Pimpinan/Fakultas)</option>
              <option value="mitra">Mitra (Sekolah)</option>
              <option value="admin">Administrator</option>
            </select>
          </div>

          <button type="submit" id="btnSubmit" class="btn-login"><?= icon('logout', 16) ?> Masuk ke SICAGUR+</button>
        </form>
        <hr>
        <p class="note">Gedung FITK UIN Siber Syekh Nurjati Cirebon. Mahasiswa aktif wajib memastikan status pembayaran
          UKT telah tervalidasi.</p>
      </div>
      <div class="panel-foot">Direkomendasikan menggunakan Google Chrome / Microsoft Edge versi terbaru.</div>
    </section>
  </div>
  <script src="assets/js/main.js"></script>
</body>

</html>