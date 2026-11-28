<?php
/**
 * Data Sekolah Mitra & Kuota PLP FITK - SICAGUR+ FITK
 * Pengelolaan sekolah mitra (~114 sekolah), NPSN, Guru Pamong, akun Mitra, MoU, dan kuota penempatan.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

const JENIS_LOKASI = ['Sekolah', 'Madrasah', 'Instansi Lain'];
$errors = [];
$fd = [];

function buat_akun_mitra_sekolah(array $sekolah): ?array
{
  $pdo = db();
  $lokasiId = (int) $sekolah['id'];
  $pdo->beginTransaction();
  try {
    $locked = q_one("SELECT id, nama_lokasi, npsn, email_sekolah, mitra_user_id FROM lokasi WHERE id = ? FOR UPDATE", [$lokasiId]);
    if (!$locked || !empty($locked['mitra_user_id'])) {
      $pdo->commit();
      return null;
    }

    $nama = trim($locked['nama_lokasi']);
    $username = mb_substr($nama, 0, 50);
    $suffix = '-' . $lokasiId;
    if (q_val("SELECT id FROM users WHERE username = ?", [$username])) {
      $username = mb_substr($nama, 0, 50 - mb_strlen($suffix)) . $suffix;
    }
    if (q_val("SELECT id FROM users WHERE username = ?", [$username])) {
      throw new RuntimeException('Username tidak tersedia untuk sekolah ID ' . $lokasiId);
    }

    $emailAsli = trim((string) ($locked['email_sekolah'] ?? ''));
    $email = filter_var($emailAsli, FILTER_VALIDATE_EMAIL) && !q_val("SELECT id FROM users WHERE email = ?", [$emailAsli])
      ? $emailAsli
      : 'mitra-' . $lokasiId . '@accounts.invalid';
    if (q_val("SELECT id FROM users WHERE email = ?", [$email])) {
      throw new RuntimeException('Email akun sudah dipakai untuk sekolah ID ' . $lokasiId);
    }

    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
    q("INSERT INTO users (nama, username, email, password, role, is_active, must_change_password) VALUES (?, ?, ?, ?, 'mitra', 1, 1)", [
      mb_substr($nama, 0, 100),
      $username,
      $email,
      password_hash($password, PASSWORD_DEFAULT)
    ]);
    $userId = (int) $pdo->lastInsertId();
    q("UPDATE lokasi SET mitra_user_id = ? WHERE id = ? AND mitra_user_id IS NULL", [$userId, $lokasiId]);
    $pdo->commit();
    return ['sekolah' => $nama, 'username' => $username, 'password' => $password];
  } catch (Throwable $e) {
    if ($pdo->inTransaction())
      $pdo->rollBack();
    throw $e;
  }
}

// Handle POST actions
if (is_post()) {
  csrf_check();
  $act = post('action');
  $id = post_int('id');

  if ($act === 'download_kredensial') {
    $kredensial = $_SESSION['mitra_kredensial_baru'] ?? [];
    if (!$kredensial) {
      flash('warning', 'Tidak ada kredensial baru untuk diunduh.');
      redirect('lokasi.php');
    }
    unset($_SESSION['mitra_kredensial_baru']);
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Data_Akun_Mitra_Sekolah.csv"');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No.', 'Nama Sekolah', 'Username', 'Password Sementara'], ',', '"', "\\");
    $no = 1;
    foreach ($kredensial as $item) {
      fputcsv($out, [$no++, $item['sekolah'], $item['username'], $item['password']], ',', '"', "\\");
    }
    fclose($out);
    exit;
  }

  if ($act === 'generate_mitra_bulk') {
    $belumAda = q_all("SELECT l.id, l.nama_lokasi FROM lokasi l LEFT JOIN users u ON u.id = l.mitra_user_id WHERE l.mitra_user_id IS NULL");
    $dibuat = [];
    $gagal = 0;
    foreach ($belumAda as $sekolah) {
      try {
        $baru = buat_akun_mitra_sekolah($sekolah);
        if ($baru)
          $dibuat[] = $baru;
      } catch (Throwable $e) {
        error_log('Gagal membuat akun mitra lokasi ' . (int) $sekolah['id'] . ': ' . $e->getMessage());
        $gagal++;
      }
    }
    if ($dibuat)
      $_SESSION['mitra_kredensial_baru'] = $dibuat;
    flash($gagal ? 'warning' : 'success', count($dibuat) . ' akun Mitra berhasil dibuat. ' . $gagal . ' sekolah gagal diproses. Unduh kredensial sementara sebelum meninggalkan halaman.');
    redirect('lokasi.php');
  }

  if ($act === 'delete') {
    try {
      q("DELETE FROM lokasi WHERE id = ?", [$id]);
      flash('success', 'Sekolah mitra berhasil dihapus.');
    } catch (PDOException $e) {
      flash('danger', $e->getCode() === '23000' ? 'Sekolah tidak dapat dihapus karena sudah memiliki data penempatan mahasiswa. Ubah statusnya menjadi Tidak Aktif.' : 'Gagal menghapus sekolah mitra.');
    }
    redirect('lokasi.php');
  }

  if ($act === 'save') {
    $fd = [
      'id' => $id,
      'nama_lokasi' => trim(post('nama_lokasi')),
      'npsn' => trim(post('npsn')),
      'jenis_lokasi' => post('jenis_lokasi'),
      'alamat' => trim(post('alamat')),
      'wilayah' => trim(post('wilayah')),
      'nama_pembimbing' => trim(post('nama_pembimbing')),
      'no_hp_pembimbing' => trim(post('no_hp_pembimbing')),
      'email_sekolah' => trim(post('email_sekolah')),
      'kontak_person' => trim(post('kontak_person')),
      'kuota' => post('kuota'),
      'status_mou' => post('status_mou', 'Aktif'),
      'status' => post('status', 'Aktif'),
      'deskripsi' => trim(post('deskripsi')),
    ];

    $errors = validate($fd, [
      'nama_lokasi' => ['label' => 'Nama sekolah / mitra', 'rules' => 'required|max:150'],
      'jenis_lokasi' => ['label' => 'Jenis lokasi', 'rules' => 'required|in:' . implode(',', JENIS_LOKASI)],
      'alamat' => ['label' => 'Alamat sekolah', 'rules' => 'required|max:500'],
      'wilayah' => ['label' => 'Wilayah / Kab / Kota', 'rules' => 'max:100'],
      'kuota' => ['label' => 'Kuota mahasiswa', 'rules' => 'required|int|between:0,1000'],
      'status' => ['label' => 'Status', 'rules' => 'required|in:Aktif,Tidak Aktif'],
    ]);

    if (!isset($errors['kuota']) && $id) {
      $terisi = (int) q_val("SELECT COUNT(*) FROM penempatan WHERE lokasi_id = ? AND status <> 'Dibatalkan'", [$id]);
      if ((int) $fd['kuota'] < $terisi) {
        $errors['kuota'] = "Kuota tidak boleh lebih kecil dari jumlah mahasiswa yang sudah ditempatkan ({$terisi}).";
      }
    }

    if (!$errors) {
      $n = fn($k) => $fd[$k] === '' ? null : $fd[$k];
      $v = [
        $fd['nama_lokasi'],
        $n('npsn'),
        $fd['jenis_lokasi'],
        $fd['alamat'],
        $n('wilayah'),
        $n('nama_pembimbing'),
        $n('no_hp_pembimbing'),
        $n('email_sekolah'),
        $n('kontak_person'),
        (int) $fd['kuota'],
        $fd['status_mou'],
        $n('deskripsi'),
        $fd['status']
      ];

      try {
        $pdo = db();
        $pdo->beginTransaction();
        if ($id) {
          q("UPDATE lokasi SET nama_lokasi=?, npsn=?, jenis_lokasi=?, alamat=?, wilayah=?, nama_pembimbing=?, no_hp_pembimbing=?, email_sekolah=?, kontak_person=?, kuota=?, status_mou=?, deskripsi=?, status=? WHERE id=?", array_merge($v, [$id]));
        } else {
          q("INSERT INTO lokasi (nama_lokasi, npsn, jenis_lokasi, alamat, wilayah, nama_pembimbing, no_hp_pembimbing, email_sekolah, kontak_person, kuota, status_mou, deskripsi, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", $v);
          $id = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
        $akunBaru = buat_akun_mitra_sekolah(['id' => $id]);
        if ($akunBaru) {
          $_SESSION['mitra_kredensial_baru'] = [$akunBaru];
          flash('info', 'Akun Mitra baru berhasil dibuat. Unduh password sementara pada panel kredensial.');
        }
        flash('success', 'Data sekolah mitra berhasil disimpan.');
        redirect('lokasi.php');
      } catch (Throwable $e) {
        if (db()->inTransaction())
          db()->rollBack();
        error_log('Gagal menyimpan sekolah mitra: ' . $e->getMessage());
        $errors['umum'] = 'Gagal menyimpan data atau membuat akun Mitra. Periksa log server.';
      }
    }
  }
}

$q = get('q');
$fj = get('jenis');
$fs = get('status');
$detailId = get_int('detail');
$where = ['1=1'];
$params = [];
if ($q !== '') {
  $where[] = '(l.nama_lokasi LIKE ? OR l.alamat LIKE ? OR l.wilayah LIKE ? OR l.npsn LIKE ?)';
  array_push($params, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
}
if (in_array($fj, JENIS_LOKASI, true)) {
  $where[] = 'l.jenis_lokasi = ?';
  $params[] = $fj;
}
$having = '';
if ($fs === 'Tersedia') {
  $where[] = "l.status = 'Aktif'";
  $having = ' HAVING terisi < kuota';
} elseif ($fs === 'Penuh') {
  $where[] = "l.status = 'Aktif'";
  $having = ' HAVING terisi >= kuota';
} elseif ($fs === 'Tidak Aktif') {
  $where[] = "l.status = 'Tidak Aktif'";
}

$W = implode(' AND ', $where);
$base = "SELECT l.*, u.username AS mitra_username, u.email AS mitra_email, " . SQL_TERISI . " AS terisi FROM lokasi l LEFT JOIN users u ON u.id = l.mitra_user_id WHERE {$W}{$having}";
$total = (int) q_val("SELECT COUNT(*) FROM ({$base}) x", $params);
$pg = paginate($total, 12);
$rows = q_all("{$base} ORDER BY l.nama_lokasi LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

$sum = q_one("SELECT COUNT(*) n, COALESCE(SUM(kuota),0) k FROM lokasi WHERE status = 'Aktif'");

// Ambil Detail Sekolah jika diminta
$detailData = null;
if ($detailId > 0) {
  $detailData = q_one("SELECT l.*, u.username AS mitra_username, u.email AS mitra_email, " . SQL_TERISI . " AS terisi FROM lokasi l LEFT JOIN users u ON u.id = l.mitra_user_id WHERE l.id = ?", [$detailId]);
  if ($detailData) {
    $detailData['mahasiswa'] = q_all("SELECT pt.*, m.nim, m.program_studi, u.nama, ud.nama AS dpl_nama, up.nama AS pamong_nama
                                           FROM penempatan pt
                                           JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                                           JOIN users u ON u.id = m.user_id
                                           LEFT JOIN dpl d ON d.id = pt.dpl_id
                                           LEFT JOIN users ud ON ud.id = d.user_id
                                           LEFT JOIN pamong pm ON pm.id = pt.pamong_id
                                           LEFT JOIN users up ON up.id = pm.user_id
                                           WHERE pt.lokasi_id = ? AND pt.status <> 'Dibatalkan'", [$detailId]);
    $detailData['pamong'] = q_all("SELECT pm.*, u.nama, u.email FROM pamong pm JOIN users u ON u.id = pm.user_id WHERE pm.nama_instansi LIKE ? OR pm.alamat LIKE ?", ["%{$detailData['nama_lokasi']}%", "%{$detailData['nama_lokasi']}%"]);
  }
}

$editId = get_int('edit');
$showForm = get('new') === '1' || $editId > 0 || $errors;
if ($showForm && !$errors) {
  $fd = $editId ? (q_one("SELECT * FROM lokasi WHERE id = ?", [$editId]) ?: []) : ['status' => 'Aktif', 'jenis_lokasi' => 'Sekolah', 'kuota' => 10, 'status_mou' => 'Aktif'];
}

page_start(['title' => 'Manajemen Sekolah Mitra', 'active' => 'lokasi.php', 'desc' => 'Kelola direktori ~114 sekolah mitra PLP FITK, kuota, akun mitra, data pamong, dan penempatan mahasiswa.']);
?>

<!-- Modal / Panel Detail Sekolah -->
<?php if ($detailData): ?>
  <div class="card" style="margin-bottom: 24px; border-left: 4px solid var(--primary);">
    <?= card_head('Detail Sekolah: ' . $detailData['nama_lokasi'], 'Informasi lengkap kemitraan, pamong, dan mahasiswa', 'building', '<a href="lokasi.php" class="btn btn-sm btn-outline">Tutup Detail</a>') ?>
    <div style="padding: 18px 20px;">
      <div class="grid"
        style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 20px;">
        <div><small
            style="color:var(--muted);">NPSN</small><br><strong><?= e($detailData['npsn'] ?: 'Belum diisi') ?></strong>
        </div>
        <div><small style="color:var(--muted);">Jenis & Wilayah</small><br><strong><?= e($detailData['jenis_lokasi']) ?> ·
            <?= e($detailData['wilayah'] ?: 'Ciayumajakuning') ?></strong></div>
        <div><small style="color:var(--muted);">Status MoU</small><br><?= badge($detailData['status_mou'] ?? 'Aktif') ?>
        </div>
        <div><small style="color:var(--muted);">Kapasitas Kuota</small><br><strong><?= (int) $detailData['terisi'] ?> /
            <?= (int) $detailData['kuota'] ?> Mahasiswa</strong></div>
        <div><small style="color:var(--muted);">Akun Login Mitra</small><br>
          <?php if ($detailData['mitra_username']): ?>
            <span class="badge badge-ok">Aktif (<?= e($detailData['mitra_username']) ?>)</span>
          <?php else: ?>
            <span class="badge">Belum dibuat</span>
          <?php endif; ?>
        </div>
        <div><small style="color:var(--muted);">Kontak /
            Email</small><br><span><?= e($detailData['no_hp_pembimbing'] ?: $detailData['email_sekolah'] ?: '-') ?></span>
        </div>
      </div>

      <!-- Tab Section di dalam Detail -->
      <div style="margin-top: 14px;">
        <h4 style="margin: 0 0 10px 0; font-size: 0.95rem; color:var(--primary);">Daftar Mahasiswa Ditempatkan
          (<?= count($detailData['mahasiswa']) ?>)</h4>
        <?php if (empty($detailData['mahasiswa'])): ?>
          <p class="sub">Belum ada mahasiswa yang ditempatkan di sekolah ini.</p>
        <?php else: ?>
          <div class="tbl-wrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>NIM</th>
                  <th>Nama Mahasiswa</th>
                  <th>Program Studi</th>
                  <th>DPL</th>
                  <th>Guru Pamong</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($detailData['mahasiswa'] as $m): ?>
                  <tr>
                    <td><code><?= e($m['nim']) ?></code></td>
                    <td><strong><?= e($m['nama']) ?></strong></td>
                    <td><?= e($m['program_studi']) ?></td>
                    <td><?= e($m['dpl_nama'] ?: '-') ?></td>
                    <td><?= e($m['pamong_nama'] ?: '-') ?></td>
                    <td><?= badge($m['status']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($showForm): ?>
  <div class="card" style="margin-bottom: 24px;">
    <?= card_head(!empty($fd['id']) ? 'Edit Sekolah Mitra' : 'Tambah Sekolah Mitra', 'Data identitas dan kemitraan PLP', 'edit', '<a class="btn btn-outline btn-sm" href="lokasi.php">Batal</a>') ?>
    <div style="padding: 16px 20px;">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($fd['id'] ?? 0) ?>">

        <div class="grid" style="grid-template-columns: 2fr 1fr 1fr; gap: 14px; margin-bottom: 14px;">
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Nama Sekolah / Madrasah
              Mitra *</label>
            <input class="input" name="nama_lokasi" maxlength="150" value="<?= e($fd['nama_lokasi'] ?? '') ?>" required
              placeholder="Contoh: MAN 1 Kota Cirebon">
            <?= field_err($errors, 'nama_lokasi') ?>
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">NPSN (Nomor Pokok
              Sekolah)</label>
            <input class="input" name="npsn" maxlength="20" value="<?= e($fd['npsn'] ?? '') ?>"
              placeholder="8 digit NPSN">
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Jenis Lembaga *</label>
            <select class="select" name="jenis_lokasi">
              <?php foreach (JENIS_LOKASI as $j): ?>
                <option <?= ($fd['jenis_lokasi'] ?? '') === $j ? 'selected' : '' ?>><?= e($j) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid" style="grid-template-columns: 2fr 1fr; gap: 14px; margin-bottom: 14px;">
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Alamat Lengkap *</label>
            <textarea class="textarea" style="min-height:64px;" name="alamat" required
              placeholder="Jl. ..."><?= e($fd['alamat'] ?? '') ?></textarea>
            <?= field_err($errors, 'alamat') ?>
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Wilayah / Kota /
              Kabupaten</label>
            <input class="input" name="wilayah" maxlength="100" value="<?= e($fd['wilayah'] ?? '') ?>"
              placeholder="Kota Cirebon / Kab. Cirebon / dll">
          </div>
        </div>

        <div class="grid"
          style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Kepala Sekolah /
              Koordinator</label>
            <input class="input" name="nama_pembimbing" maxlength="100" value="<?= e($fd['nama_pembimbing'] ?? '') ?>"
              placeholder="Nama Kepala Sekolah / Wakasek">
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">No. HP / WhatsApp</label>
            <input class="input" name="no_hp_pembimbing" maxlength="20" value="<?= e($fd['no_hp_pembimbing'] ?? '') ?>"
              placeholder="08xxxxxxxxxx">
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Email Resmi
              Sekolah</label>
            <input class="input" type="email" name="email_sekolah" maxlength="100"
              value="<?= e($fd['email_sekolah'] ?? '') ?>" placeholder="sekolah@kemenag.go.id">
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Kuota Mahasiswa *</label>
            <input class="input" type="number" min="0" name="kuota" value="<?= e($fd['kuota'] ?? 10) ?>" required>
            <?= field_err($errors, 'kuota') ?>
          </div>
        </div>

        <div class="grid" style="grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Status Kerjasama
              (MoU)</label>
            <select class="select" name="status_mou">
              <option value="Aktif" <?= ($fd['status_mou'] ?? '') === 'Aktif' ? 'selected' : '' ?>>MoU Aktif / Berlaku
              </option>
              <option value="Proses" <?= ($fd['status_mou'] ?? '') === 'Proses' ? 'selected' : '' ?>>Dalam Proses Pembaruan
              </option>
              <option value="Belum Ada" <?= ($fd['status_mou'] ?? '') === 'Belum Ada' ? 'selected' : '' ?>>Belum Ada MoU
                Resmi</option>
            </select>
          </div>
          <div class="field">
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Status Ketersediaan
              Sekolah</label>
            <select class="select" name="status">
              <option value="Aktif" <?= ($fd['status'] ?? '') === 'Aktif' ? 'selected' : '' ?>>Aktif (Dapat dipilih
                mahasiswa)</option>
              <option value="Tidak Aktif" <?= ($fd['status'] ?? '') === 'Tidak Aktif' ? 'selected' : '' ?>>Tidak Aktif
                (Ditutup sementara)</option>
            </select>
          </div>
        </div>

        <div class="hint" style="margin-bottom:16px">Akun Mitra akan dibuat otomatis jika sekolah belum memiliki akun.
          Password sementara dapat diunduh sekali melalui panel Administrator.</div>

        <div class="field" style="margin-bottom: 16px;">
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Keterangan Tambahan /
            Catatan Mitra</label>
          <textarea class="textarea" style="min-height:50px;" name="deskripsi"><?= e($fd['deskripsi'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Data Sekolah</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($errors['umum'])): ?>
  <div class="alert alert-danger" style="margin-bottom:18px"><?= e($errors['umum']) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px">
  <?= card_head('Akun Login Sekolah Mitra', 'Akun baru otomatis, akun lama tidak diubah', 'user') ?>
  <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;justify-content:space-between">
    <div>
      <strong><?= (int) q_val("SELECT COUNT(*) FROM lokasi WHERE mitra_user_id IS NULL") ?> sekolah belum memiliki
        akun</strong>
      <div class="hint">Buat akun untuk sekolah yang belum terhubung tanpa mereset password sekolah lain.</div>
    </div>
    <form method="post" data-confirm="Buat akun untuk seluruh sekolah yang belum memiliki akun Mitra?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="generate_mitra_bulk">
      <button type="submit" class="btn btn-primary"><?= icon('plus', 16) ?> Buat Akun yang Belum Ada</button>
    </form>
  </div>
  <?php if (!empty($_SESSION['mitra_kredensial_baru'])): ?>
    <div style="margin-top:18px;padding:14px;border:1px solid var(--gold);border-radius:10px">
      <strong><?= count($_SESSION['mitra_kredensial_baru']) ?> kredensial baru siap diunduh</strong>
      <p class="hint" style="margin:8px 0">File berisi password sementara. Unduh sekarang dan distribusikan secara
        terpisah kepada masing-masing sekolah. File tidak bisa diunduh ulang setelah tombol ditekan.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="download_kredensial">
        <button type="submit" class="btn btn-outline btn-sm"><?= icon('download', 14) ?> Unduh CSV Kredensial</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<form class="toolbar" method="get">
  <div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>"
      placeholder="Cari nama sekolah, NPSN, wilayah..."></div>
  <select class="select" name="jenis">
    <option value="">Semua jenis</option><?php foreach (JENIS_LOKASI as $j): ?>
      <option <?= $fj === $j ? 'selected' : '' ?>><?= e($j) ?></option><?php endforeach; ?>
  </select>
  <select class="select" name="status">
    <option value="">Semua status</option><?php foreach (['Tersedia', 'Penuh', 'Tidak Aktif'] as $s): ?>
      <option <?= $fs === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Filter</button>
  <?php if ($q || $fj || $fs): ?><a href="lokasi.php" class="btn btn-outline">Reset</a><?php endif; ?>
</form>

<div class="card">
  <?= card_head('Daftar Sekolah Mitra PLP FITK', (int) $sum['n'] . ' sekolah mitra aktif · Total kuota penempatan ' . (int) $sum['k'] . ' mahasiswa', 'pin', '<a class="btn btn-primary" href="?new=1">' . icon('plus', 16) . ' Tambah Sekolah Mitra</a>') ?>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('pin', 30) ?>
      <h3>Belum ada sekolah mitra</h3>
      <p>
        <?= ($q || $fj || $fs) ? 'Tidak ada sekolah mitra yang cocok dengan filter.' : 'Tambahkan sekolah mitra agar mahasiswa dapat memilih penempatan PLP.' ?>
      </p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Nama Sekolah & NPSN</th>
            <th>Wilayah & Alamat</th>
            <th>Kapasitas</th>
            <th>MoU</th>
            <th>Akun Mitra</th>
            <th>Status</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $sk = lokasi_status_kuota($r); ?>
            <tr>
              <td>
                <a href="?detail=<?= (int) $r['id'] ?>" style="font-weight:700; color:var(--primary); text-decoration:none;">
                  <?= e($r['nama_lokasi']) ?>
                </a>
                <span class="sub"
                  style="display:block; font-size:0.8rem;"><?= $r['npsn'] ? 'NPSN: ' . e($r['npsn']) : 'NPSN: Belum diisi' ?>
                  · <?= e($r['jenis_lokasi']) ?></span>
              </td>
              <td>
                <strong><?= e($r['wilayah'] ?: '-') ?></strong>
                <span class="sub"
                  style="display:block; font-size:0.82rem; max-width:240px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($r['alamat']) ?></span>
              </td>
              <td>
                <strong><?= (int) $r['terisi'] ?> / <?= (int) $r['kuota'] ?></strong>
                <span class="sub"><?= (int) $r['kuota'] - (int) $r['terisi'] ?> sisa slot</span>
              </td>
              <td><?= badge($r['status_mou'] ?? 'Aktif') ?></td>
              <td>
                <?php if ($r['mitra_username']): ?>
                  <span class="badge badge-ok" title="Email: <?= e($r['mitra_email']) ?>"><?= icon('user', 12) ?>
                    <?= e($r['mitra_username']) ?></span>
                <?php else: ?>
                  <span class="sub">Belum ada</span>
                <?php endif; ?>
              </td>
              <td><?= badge($sk) ?></td>
              <td style="text-align:right;">
                <div style="display:inline-flex; gap:6px;">
                  <a class="btn btn-sm btn-outline" href="?detail=<?= (int) $r['id'] ?>">Detail</a>
                  <a class="btn btn-sm btn-outline" href="?edit=<?= (int) $r['id'] ?>">Edit</a>
                  <form class="inline" method="post" data-confirm="Hapus lokasi <?= e($r['nama_lokasi']) ?>?"
                    style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="tbl-foot">
      <span>Menampilkan <?= count($rows) ?> dari <?= $total ?> sekolah mitra · Keterisian kuota dihitung real-time dari
        penempatan</span>
      <?= pager_html($pg) ?>
    </div>
  <?php endif; ?>
</div>

<?php page_end(); ?>