<?php
/**
 * Layout portal (sidebar, header, breadcrumb) mengikuti desain Figma.
 * Pemakaian: page_start([...]); ...konten...; page_end();
 */

function portal_menu(string $role): array
{
  return match ($role) {
    ROLE_ADMIN => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Persyaratan Prodi', 'persyaratan.php', 'clipboard'],
      ['Informasi & Timeline', 'informasi.php', 'calendar'],
      ['Sekolah Mitra', 'lokasi.php', 'pin'],
      ['Kelompok PLP', 'kelompok.php', 'users'],
      ['Plotting & Penempatan', 'plotting.php', 'route'],
      ['Verifikasi Berkas', 'berkas.php', 'file'],
      ['Konfigurasi Rubrik', 'rubrik.php', 'star'],
      ['Monitoring Mentoring', 'mentoring.php', 'activity'],
      ['Rekap & Publikasi Nilai', 'rekap.php', 'award'],
      ['Arsip Berkas', 'arsip.php', 'book'],
      ['Sinkronisasi API', 'sinkronisasi.php', 'refresh'],
      ['Data Master', 'master.php', 'database'],
      ['Profil', 'profil.php', 'user'],
    ],
    ROLE_MAHASISWA => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Persyaratan & Timeline', 'informasi.php', 'help'],
      ['Pendaftaran PLP', 'pendaftaran.php', 'clipboard'],
      ['Kelompok Saya', 'kelompok.php', 'users'],
      ['Logbook Kegiatan', 'logbook.php', 'book'],
      ['Bimbingan DPL', 'bimbingan.php', 'message'],
      ['Laporan Akhir PLP', 'laporan.php', 'file'],
      ['Status Pendaftaran', 'status.php', 'checks'],
      ['Nilai Akhir PLP', 'nilai.php', 'chart'],
      ['Profil', 'profil.php', 'user'],
    ],
    ROLE_DPL => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Mahasiswa Bimbingan', 'mahasiswa.php', 'users'],
      ['Monitoring Kegiatan', 'monitoring.php', 'activity'],
      ['Validasi Logbook', 'logbook.php', 'check-circle'],
      ['Jadwal Bimbingan', 'bimbingan.php', 'calendar'],
      ['Laporan Mahasiswa', 'laporan.php', 'file'],
      ['Penilaian PLP', 'penilaian.php', 'star'],
      ['Profil', 'profil.php', 'user'],
    ],
    ROLE_PAMONG => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Data Mahasiswa', 'mahasiswa.php', 'users'],
      ['Monitoring Logbook', 'monitoring.php', 'activity'],
      ['Penilaian Guru Pamong', 'penilaian.php', 'star'],
      ['Profil', 'profil.php', 'user'],
    ],
    ROLE_MENTOR => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Sekolah Penugasan', 'sekolah.php', 'pin'],
      ['Catatan Mentoring', 'kunjungan.php', 'clipboard'],
      ['Riwayat & Rekap', 'riwayat.php', 'activity'],
      ['Profil', 'profil.php', 'user'],
    ],
    ROLE_MITRA => [
      ['Dashboard', 'index.php', 'dashboard'],
      ['Daftar Mahasiswa', 'mahasiswa.php', 'users'],
      ['Guru Pamong', 'pamong.php', 'user'],
      ['Monitoring PLP', 'monitoring.php', 'activity'],
      ['Status Penilaian', 'nilai.php', 'award'],
      ['Profil Sekolah', 'profil.php', 'pin'],
    ],
    default => [],
  };
}

function portal_label(string $role): string
{
  return match ($role) {
    ROLE_ADMIN => 'PORTAL ADMINISTRATOR',
    ROLE_MAHASISWA => 'PORTAL MAHASISWA',
    ROLE_DPL => 'PORTAL DOSEN PEMBIMBING LAPANGAN',
    ROLE_PAMONG => 'PORTAL GURU PAMONG',
    ROLE_MENTOR => 'PORTAL MENTOR PIMPINAN FITK',
    ROLE_MITRA => 'PORTAL MITRA SEKOLAH',
    default => 'PORTAL SICAGUR+ FITK',
  };
}

function user_subtitle(string $role): string
{
  switch ($role) {
    case ROLE_MAHASISWA:
      $m = profil_mahasiswa();
      return $m ? 'NIM ' . $m['nim'] : 'Mahasiswa PLP';
    case ROLE_DPL:
      return 'Dosen Pembimbing Lapangan';
    case ROLE_PAMONG:
      $p = profil_pamong();
      return 'Guru Pamong' . (($p && !empty($p['nama_instansi'])) ? ' · ' . $p['nama_instansi'] : '');
    case ROLE_MENTOR:
      return 'Mentor Pimpinan Fakultas FITK';
    case ROLE_MITRA:
      return 'Mitra Sekolah PLP';
    default:
      return 'Administrator Sistem';
  }
}

/** Navigasi tab terpadu untuk alur Pendaftaran Mahasiswa */
function pendaftaran_nav_tabs(string $current = 'pendaftaran.php'): string
{
  $tabs = [
    ['pendaftaran.php', '1. Data Pendaftaran', 'clipboard'],
    ['lokasi.php', '2. Pengajuan Lokasi & Jalur', 'pin'],
    ['berkas.php', '3. Upload Berkas Persyaratan', 'upload'],
  ];
  $html = '<div class="tabs pendaftaran-tabs" style="margin-bottom:20px">';
  foreach ($tabs as [$url, $label, $ico]) {
    $act = ($current === $url) ? ' active' : '';
    $html .= '<a href="' . e($url) . '" class="' . $act . '">' . icon($ico, 15) . ' ' . e($label) . '</a>';
  }
  $html .= '</div>';
  return $html;
}

/**
 * @param array $o ['title'=>'Dashboard Admin','h1'=>..., 'desc'=>..., 'active'=>'index.php',
 *                  'actions'=>html, 'badge'=>html]
 */
function page_start(array $o): void
{
  $user = getCurrentUser();
  $role = getCurrentRole();
  $title = $o['title'] ?? 'Halaman';
  $h1 = $o['h1'] ?? $title;
  $active = $o['active'] ?? basename($_SERVER['SCRIPT_NAME']);
  $per = periode_aktif();
  $hasAttention = false;

  if ($role === ROLE_MAHASISWA) {
    $m = profil_mahasiswa();

    if ($m) {
      $pd = pendaftaran_aktif((int) $m['id']);
      $pt = mhs_penempatan((int) $m['id']);

      if ($pd) {
        $rs = berkas_ringkasan((int) $pd['id']);

        if ($rs['belum'] > 0) {
          $hasAttention = true;
        }

        foreach (berkas_map((int) $pd['id']) as $b) {
          if (in_array($b['status_verifikasi'], ['Perlu Revisi', 'Ditolak'], true)) {
            $hasAttention = true;
            break;
          }
        }
      }

      if ($pt) {
        $lg = logbook_ringkasan((int) $pt['id']);

        if ($lg['draf'] > 0 || $lg['revisi'] > 0 || $lg['ditolak'] > 0) {
          $hasAttention = true;
        }
      }
    }
  }
  ?>
  <!DOCTYPE html>
  <html lang="id">

  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($title) ?> | SICAGUR+ FITK · UIN Siber Syekh Nurjati</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
      href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&family=Inter:wght@400;500;600;700&display=swap"
      rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/portal.css">
  </head>

  <body class="portal">
    <div class="shell">
      <div class="side-backdrop" id="sideBackdrop" aria-hidden="true"></div>
      <aside class="sidebar" id="sidebar">
        <div class="side-brand">
          <img src="../../assets/images/logo-uinssc.png" alt="Logo UINSSC">
          <div><strong>SICAGUR+ FITK</strong><span>PLP TERPADU 2026</span></div>
        </div>
        <nav class="side-nav">
          <?php foreach (portal_menu($role) as [$label, $file, $ico]):
            $isAct = ($active === $file)
              || ($file === 'pendaftaran.php' && in_array($active, ['pendaftaran.php', 'lokasi.php', 'berkas.php'], true))
              || ($file === 'logbook.php' && in_array($active, ['logbook.php', 'dokumentasi.php'], true))
              || ($file === 'rekap.php' && in_array($active, ['rekap.php', 'rekap_detail.php'], true));
            ?>
            <a href="<?= e($file) ?>" class="<?= $isAct ? 'active' : '' ?>">
              <?= icon($ico) ?>

              <?php if ($role === ROLE_MAHASISWA && $file === 'status.php' && $hasAttention): ?>
                <span class="side-attention-dot" title="Ada tindak lanjut yang perlu diperhatikan"
                  aria-label="Ada tindak lanjut"></span>
              <?php endif; ?>

              <span>
                <?= e($label) ?>
              </span>
              <?= $isAct ? '<i class="bar"></i>' : '' ?>
            </a>
          <?php endforeach; ?>
          <a href="../../auth/logout.php" class="logout"><?= icon('logout') ?><span>Logout</span></a>
        </nav>
        <div class="side-foot">
          <small>PERIODE AKTIF PLP</small>
          <strong><?= $per ? e($per['nama']) : 'Belum ada periode aktif' ?></strong>
        </div>
      </aside>
      <div class="main">
        <header class="topbar">
          <button class="burger" type="button" id="burger" aria-label="Menu" aria-controls="sidebar"
            aria-expanded="false"><?= icon('filter', 20) ?></button>
          <div class="top-title"><small><?= e(portal_label($role)) ?></small><strong><?= e($title) ?></strong></div>
          <div class="top-user" id="userMenu">
            <button type="button" class="user-btn" aria-haspopup="true">
              <?= user_avatar_html($user, 34) ?>
              <span
                class="u-text"><strong><?= e($user['nama']) ?></strong><small><?= e(user_subtitle($role)) ?></small></span>
              <?= icon('chevron', 16) ?>
            </button>
            <div class="user-dd">
              <a href="profil.php"><?= icon('user', 16) ?> Profil</a>
              <a href="../../auth/logout.php"><?= icon('logout', 16) ?> Logout</a>
            </div>
          </div>
        </header>
        <main class="content">
          <div class="crumbs">SICAGUR+ FITK / <b><?= e($title) ?></b></div>
          <div class="page-head">
            <div>
              <h1><?= e($h1) ?></h1>
              <?php if (!empty($o['desc'])): ?>
                <p><?= e($o['desc']) ?></p><?php endif; ?>
            </div>
            <div class="page-actions">
              <?php if (!empty($o['badge'])): ?>
                <?= $o['badge'] ?>
              <?php elseif ($role === ROLE_ADMIN && $per): ?>
                <span class="badge badge-ok">Periode aktif · <?= e($per['nama']) ?></span>
              <?php endif; ?>
              <?php if (!empty($o['actions']))
                echo $o['actions']; ?>
            </div>
          </div>
          <?php foreach (flash_pull() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>">

              <?= icon($f['type'] === 'success' ? 'check-circle' : 'alert', 18) ?>
              <div><?= e($f['msg']) ?></div>
            </div>
          <?php endforeach; ?>
          <?php
}

function page_end(): void
{
  ?>
        </main>
      </div>
    </div>
    <script src="../../assets/js/portal.js"></script>
  </body>

  </html>
  <?php
}

/** Kartu statistik ala Figma */
function stat_card(string $label, string $value, string $sub, string $icon, string $tone = 'green'): string
{
  return '<div class="stat"><div class="stat-top"><span>' . e($label) . '</span><i class="ic ic-' . e($tone) . '">' . icon($icon, 18) . '</i></div>'
    . '<div class="stat-val">' . $value . '</div><div class="stat-sub">' . e($sub) . '</div></div>';
}

/** Kepala kartu: ikon + judul + subjudul (+ aksi di kanan) */
function card_head(string $title, string $sub = '', string $icon = 'database', string $right = ''): string
{
  return '<div class="card-head"><div class="ch-l"><i class="ic ic-green">' . icon($icon, 18) . '</i><div><h3>' . e($title) . '</h3>'
    . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div></div>' . ($right !== '' ? '<div class="ch-r">' . $right . '</div>' : '') . '</div>';
}

/** Tampilkan pesan error validasi per field */
function field_err(array $errors, string $f): string
{
  return isset($errors[$f]) ? '<div class="field-err">' . e($errors[$f]) . '</div>' : '';
}

/** Halaman pemberitahuan saat profil role belum dilengkapi di tabel profil */
function profile_missing_notice(string $role, string $active = 'index.php', string $title = 'Profil belum lengkap'): never
{
  page_start(['title' => $title, 'active' => $active, 'desc' => 'Akun Anda belum terhubung ke data profil.']);
  echo '<div class="card"><div class="empty">' . icon('alert', 32) . '<h3>Data profil belum tersedia</h3><p>Akun Anda belum memiliki data profil '
    . e(getRoleLabel($role)) . ' di database. Hubungi Administrator agar data Anda ditambahkan pada menu <b>Data Master</b>.</p></div></div>';
  page_end();
  exit;
}
