<?php
/**
 * Modul Manajemen Kelompok PLP FITK - SICAGUR+ FITK
 * Administrator mengatur pembagian kelompok mahasiswa, penugasan sekolah, DPL, dan Guru Pamong.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$per = periode_aktif();
$errors = [];
$action = post('action') ?: get('action');
$kelompokId = get_int('id');

// List Sekolah, DPL, Guru Pamong
$sekolahList = q_all("SELECT id, nama_lokasi, wilayah FROM lokasi WHERE status = 'Aktif' ORDER BY nama_lokasi ASC");
$dplList = q_all("SELECT d.id, u.nama, d.nidn, d.program_studi FROM dpl d JOIN users u ON u.id = d.user_id WHERE u.is_active = 1 ORDER BY u.nama ASC");
$pamongList = q_all("SELECT p.id, u.nama, p.nama_instansi FROM pamong p JOIN users u ON u.id = p.user_id WHERE u.is_active = 1 ORDER BY u.nama ASC");

function kelompok_kandidat(int $periodeId): array
{
  return q_all("SELECT pt.mahasiswa_id, pt.lokasi_id, pt.dpl_id, pt.pamong_id,
                         m.nim, m.program_studi, u.nama, l.nama_lokasi,
                         ka.kelompok_id AS sudah_kelompok
                  FROM penempatan pt
                  JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
                  JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                  JOIN users u ON u.id = m.user_id
                  JOIN lokasi l ON l.id = pt.lokasi_id
                  LEFT JOIN kelompok_anggota ka ON ka.mahasiswa_id = pt.mahasiswa_id
                  WHERE pd.periode_id = ?
                    AND pd.jenis_program = 'PLP'
                    AND pd.status = 'Diterima'
                    AND pt.status <> 'Dibatalkan'
                  ORDER BY l.nama_lokasi, m.program_studi, u.nama", [$periodeId]);
}

function kelompok_rencana(int $periodeId): array
{
  $kandidat = kelompok_kandidat($periodeId);
  $existing = q_all("SELECT id, lokasi_id, nama_kelompok FROM kelompok_plp WHERE periode_id = ?", [$periodeId]);
  $perLokasi = [];
  foreach ($existing as $k) {
    $perLokasi[(int) $k['lokasi_id']][] = $k;
  }
  $groups = [];
  foreach ($kandidat as $m) {
    $lid = (int) $m['lokasi_id'];
    if (!isset($groups[$lid])) {
      $groups[$lid] = [
        'lokasi_id' => $lid,
        'nama_lokasi' => $m['nama_lokasi'],
        'mahasiswa' => [],
        'jumlah_sudah' => 0,
        'dpl' => [],
        'pamong' => [],
        'prodi' => [],
        'kelompok_lama' => $perLokasi[$lid] ?? []
      ];
    }
    if ($m['sudah_kelompok'] !== null) {
      $groups[$lid]['jumlah_sudah']++;
      continue;
    }
    $groups[$lid]['mahasiswa'][(int) $m['mahasiswa_id']] = $m;
    $groups[$lid]['prodi'][(string) ($m['program_studi'] ?: 'Belum tersedia')] = true;
    if ($m['dpl_id'])
      $groups[$lid]['dpl'][(int) $m['dpl_id']] = true;
    if ($m['pamong_id'])
      $groups[$lid]['pamong'][(int) $m['pamong_id']] = true;
  }
  return $groups;
}

// Handle POST actions
if (is_post()) {
  csrf_check();
  $act = post('action');

  if ($act === 'generate_otomatis') {
    if (!$per) {
      flash('danger', 'Tidak ada periode PLP aktif.');
      redirect('kelompok.php');
    }
    $pdo = db();
    try {
      $pdo->beginTransaction();
      $periodeId = (int) $per['id'];
      $rencana = kelompok_rencana($periodeId);
      $dibuat = 0;
      $ditambahkan = 0;
      $dilewati = 0;
      $konflik = 0;
      foreach ($rencana as $g) {
        if (!$g['mahasiswa'])
          continue;
        $lokasiId = (int) $g['lokasi_id'];
        q_one("SELECT id FROM lokasi WHERE id = ? FOR UPDATE", [$lokasiId]);
        $existing = q_all("SELECT id FROM kelompok_plp WHERE periode_id = ? AND lokasi_id = ? FOR UPDATE", [$periodeId, $lokasiId]);
        if (count($existing) > 1) {
          $dilewati += count($g['mahasiswa']);
          $konflik++;
          continue;
        }
        if ($existing) {
          $kid = (int) $existing[0]['id'];
        } else {
          $nomor = 'PLP-' . $periodeId . '-' . $lokasiId;
          $nama = 'Kelompok PLP ' . $g['nama_lokasi'];
          $nama = mb_substr($nama, 0, 100);
          $dplId = count($g['dpl']) === 1 ? (int) array_key_first($g['dpl']) : null;
          $pamongId = count($g['pamong']) === 1 ? (int) array_key_first($g['pamong']) : null;
          q(
            "INSERT INTO kelompok_plp (periode_id, lokasi_id, nomor_kelompok, nama_kelompok, dpl_id, pamong_id, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$periodeId, $lokasiId, $nomor, $nama, $dplId, $pamongId, 'Dibuat otomatis berdasarkan penempatan PLP periode aktif.']
          );
          $kid = (int) $pdo->lastInsertId();
          $dibuat++;
        }
        $mahasiswa = array_values($g['mahasiswa']);
        shuffle($mahasiswa);
        foreach ($mahasiswa as $m) {
          $mid = (int) $m['mahasiswa_id'];
          $terdaftar = q_val("SELECT kelompok_id FROM kelompok_anggota WHERE mahasiswa_id = ? LIMIT 1", [$mid]);
          if ($terdaftar) {
            $dilewati++;
            continue;
          }
          q("INSERT INTO kelompok_anggota (kelompok_id, mahasiswa_id, jabatan) VALUES (?, ?, 'Anggota')", [$kid, $mid]);
          $ditambahkan++;
        }
      }
      $pdo->commit();
      flash('success', "Generate selesai: {$dibuat} kelompok baru, {$ditambahkan} anggota ditambahkan, {$dilewati} dilewati."
        . ($konflik ? " {$konflik} sekolah memiliki lebih dari satu kelompok dan perlu diperiksa manual." : ''));
    } catch (Throwable $e) {
      if ($pdo->inTransaction())
        $pdo->rollBack();
      flash('danger', 'Generate gagal. Tidak ada perubahan yang disimpan. Periksa struktur database dan log aplikasi.');
    }
    redirect('kelompok.php');
  }

  if ($act === 'save_kelompok') {
    $kid = post_int('id');
    $nomor = trim(post('nomor_kelompok'));
    $nama = trim(post('nama_kelompok'));
    $lokasiId = post_int('lokasi_id');
    $dplId = post_int('dpl_id') ?: null;
    $pamongId = post_int('pamong_id') ?: null;
    $keterangan = trim(post('keterangan'));
    $periodeId = post_int('periode_id') ?: (int) ($per['id'] ?? 0);

    if ($nomor === '')
      $errors['nomor_kelompok'] = 'Nomor kelompok wajib diisi.';
    if ($nama === '')
      $errors['nama_kelompok'] = 'Nama kelompok wajib diisi.';
    if ($lokasiId <= 0)
      $errors['lokasi_id'] = 'Sekolah penempatan wajib dipilih.';
    if ($periodeId <= 0)
      $errors['lokasi_id'] = 'Periode PLP tidak tersedia.';

    if (!$errors) {
      $pdo = db();
      try {
        $pdo->beginTransaction();
        $lokasi = q_one("SELECT id FROM lokasi WHERE id = ? AND status = 'Aktif' FOR UPDATE", [$lokasiId]);
        if (!$lokasi)
          throw new RuntimeException('Sekolah tujuan tidak aktif atau tidak ditemukan.');
        if (!q_val("SELECT id FROM periode WHERE id = ?", [$periodeId]))
          throw new RuntimeException('Periode PLP tidak valid.');
        if ($dplId !== null && !q_val("SELECT d.id FROM dpl d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.is_active = 1", [$dplId]))
          throw new RuntimeException('DPL tidak tersedia atau akunnya tidak aktif.');
        if ($pamongId !== null && !q_val("SELECT p.id FROM pamong p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND u.is_active = 1", [$pamongId]))
          throw new RuntimeException('Guru Pamong tidak tersedia atau akunnya tidak aktif.');

        if ($kid > 0) {
          $existing = q_one("SELECT * FROM kelompok_plp WHERE id = ? FOR UPDATE", [$kid]);
          if (!$existing)
            throw new RuntimeException('Kelompok tidak ditemukan.');
          $anggota = q_all("SELECT ka.mahasiswa_id, pt.lokasi_id, pt.dpl_id, pt.pamong_id, pd.periode_id
              FROM kelompok_anggota ka
              LEFT JOIN penempatan pt ON pt.mahasiswa_id = ka.mahasiswa_id AND pt.status <> 'Dibatalkan'
              LEFT JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
              WHERE ka.kelompok_id = ? FOR UPDATE", [$kid]);
          if ($anggota) {
            if ((int) $existing['lokasi_id'] !== $lokasiId || (int) $existing['periode_id'] !== $periodeId)
              throw new RuntimeException('Kelompok sudah memiliki anggota. Sekolah atau periode tidak dapat diubah sebelum keanggotaan disesuaikan.');
            foreach ($anggota as $m) {
              if ($m['lokasi_id'] === null || (int) $m['lokasi_id'] !== $lokasiId || (int) $m['periode_id'] !== $periodeId)
                throw new RuntimeException('Ada anggota dengan data penempatan yang tidak sesuai. Periksa data anggota dan plotting terlebih dahulu.');
              if ($dplId !== null && (int) $m['dpl_id'] !== $dplId)
                throw new RuntimeException('DPL kelompok berbeda dengan DPL penempatan anggota. Sesuaikan plotting terlebih dahulu.');
              if ($pamongId !== null && (int) $m['pamong_id'] !== $pamongId)
                throw new RuntimeException('Guru Pamong kelompok berbeda dengan penempatan anggota. Sesuaikan plotting terlebih dahulu.');
            }
          }
          q("UPDATE kelompok_plp SET nomor_kelompok=?, nama_kelompok=?, lokasi_id=?, dpl_id=?, pamong_id=?, keterangan=?, periode_id=? WHERE id=?",
            [$nomor, $nama, $lokasiId, $dplId, $pamongId, $keterangan, $periodeId, $kid]);
          $message = 'Data kelompok berhasil diperbarui.';
        } else {
          q("INSERT INTO kelompok_plp (nomor_kelompok, nama_kelompok, lokasi_id, dpl_id, pamong_id, keterangan, periode_id) VALUES (?,?,?,?,?,?,?)",
            [$nomor, $nama, $lokasiId, $dplId, $pamongId, $keterangan, $periodeId]);
          $message = 'Kelompok PLP baru berhasil dibuat.';
        }
        $pdo->commit();
        flash('success', $message);
        redirect('kelompok.php');
      } catch (Throwable $e) {
        if ($pdo->inTransaction())
          $pdo->rollBack();
        $errors['lokasi_id'] = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan kelompok.';
        if (!($e instanceof RuntimeException))
          error_log('[KELOMPOK_SAVE] ' . $e->getMessage());
      }
    }
  } elseif ($act === 'tambah_anggota') {
    $kid = post_int('kelompok_id');
    $mhsId = post_int('mahasiswa_id');
    $jabatan = post('jabatan', 'Anggota');

    if ($kid > 0 && $mhsId > 0) {
      $tujuan = q_one("SELECT periode_id, lokasi_id FROM kelompok_plp WHERE id = ?", [$kid]);
      $layak = $tujuan ? q_val("SELECT pt.id FROM penempatan pt
                JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
                WHERE pt.mahasiswa_id = ? AND pt.lokasi_id = ? AND pd.periode_id = ?
                  AND pd.jenis_program = 'PLP' AND pd.status = 'Diterima'
                  AND pt.status <> 'Dibatalkan' LIMIT 1",
        [$mhsId, $tujuan['lokasi_id'], $tujuan['periode_id']]
      ) : false;
      $cek = q_val("SELECT kelompok_id FROM kelompok_anggota WHERE mahasiswa_id = ?", [$mhsId]);
      if (!$layak) {
        flash('danger', 'Mahasiswa belum memiliki penempatan PLP yang sesuai dengan sekolah dan periode kelompok.');
      } elseif ($cek) {
        flash('danger', 'Mahasiswa sudah terdaftar di kelompok lain.');
      } else {
        q("INSERT INTO kelompok_anggota (kelompok_id, mahasiswa_id, jabatan) VALUES (?, ?, ?)", [$kid, $mhsId, $jabatan]);
        flash('success', 'Mahasiswa berhasil ditambahkan ke dalam kelompok.');
      }
    }
    redirect('kelompok.php?detail=' . $kid);
  } elseif ($act === 'hapus_anggota') {
    $kid = post_int('kelompok_id');
    $kaId = post_int('anggota_id');
    q("DELETE FROM kelompok_anggota WHERE id = ? AND kelompok_id = ?", [$kaId, $kid]);
    flash('success', 'Anggota berhasil dikeluarkan dari kelompok.');
    redirect('kelompok.php?detail=' . $kid);
  } elseif ($act === 'delete_kelompok') {
    $kid = post_int('id');
    q("DELETE FROM kelompok_plp WHERE id = ?", [$kid]);
    flash('success', 'Kelompok PLP berhasil dihapus.');
    redirect('kelompok.php');
  }
}

// Detail Kelompok jika diminta
$detailKelompok = null;
$detailId = get_int('detail');
if ($detailId > 0) {
  $detailKelompok = q_one("SELECT kp.*, l.nama_lokasi, l.alamat AS lokasi_alamat, ud.nama AS dpl_nama, up.nama AS pamong_nama
                             FROM kelompok_plp kp
                             JOIN lokasi l ON l.id = kp.lokasi_id
                             LEFT JOIN dpl d ON d.id = kp.dpl_id
                             LEFT JOIN users ud ON ud.id = d.user_id
                             LEFT JOIN pamong pm ON pm.id = kp.pamong_id
                             LEFT JOIN users up ON up.id = pm.user_id
                             WHERE kp.id = ?", [$detailId]);
  if ($detailKelompok) {
    $detailKelompok['anggota'] = q_all("SELECT ka.*, m.nim, m.program_studi, u.nama, u.email, m.no_hp
                                            FROM kelompok_anggota ka
                                            JOIN mahasiswa m ON m.id = ka.mahasiswa_id
                                            JOIN users u ON u.id = m.user_id
                                            WHERE ka.kelompok_id = ?
                                            ORDER BY (ka.jabatan = 'Ketua') DESC, u.nama ASC", [$detailId]);
  }
}

// Mahasiswa yang belum tergabung dalam kelompok manapun
$mhsAvailable = [];
if ($detailKelompok) {
  $mhsAvailable = q_all("SELECT DISTINCT m.id, m.nim, u.nama, m.program_studi
        FROM penempatan pt
        JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
        JOIN mahasiswa m ON m.id = pt.mahasiswa_id
        JOIN users u ON u.id = m.user_id
        WHERE pt.lokasi_id = ? AND pd.periode_id = ?
          AND pd.jenis_program = 'PLP' AND pd.status = 'Diterima'
          AND pt.status <> 'Dibatalkan'
          AND NOT EXISTS (SELECT 1 FROM kelompok_anggota ka WHERE ka.mahasiswa_id = m.id)
        ORDER BY u.nama", [(int) $detailKelompok['lokasi_id'], (int) $detailKelompok['periode_id']]);
}

// Edit Data
$editRow = null;
if ($action === 'edit' && $kelompokId > 0) {
  $editRow = q_one("SELECT * FROM kelompok_plp WHERE id = ?", [$kelompokId]);
}

// List Semua Kelompok
$kelompokList = q_all("SELECT kp.*, l.nama_lokasi, l.wilayah, ud.nama AS dpl_nama, up.nama AS pamong_nama,
                              (SELECT COUNT(*) FROM kelompok_anggota ka WHERE ka.kelompok_id = kp.id) AS jumlah_anggota
                       FROM kelompok_plp kp
                       JOIN lokasi l ON l.id = kp.lokasi_id
                       LEFT JOIN dpl d ON d.id = kp.dpl_id
                       LEFT JOIN users ud ON ud.id = d.user_id
                       LEFT JOIN pamong pm ON pm.id = kp.pamong_id
                       LEFT JOIN users up ON up.id = pm.user_id
                       ORDER BY kp.nomor_kelompok ASC, kp.id DESC");

$rencanaOtomatis = $per ? kelompok_rencana((int) $per['id']) : [];

page_start(['title' => 'Kelompok PLP FITK', 'active' => 'kelompok.php', 'desc' => 'Kelola pembagian kelompok mahasiswa PLP, penugasan DPL, Guru Pamong, dan sekolah mitra.']);
?>

<div class="card" style="margin-bottom:24px">
  <?= card_head('Generate Kelompok Otomatis', 'Berdasarkan penempatan PLP pada periode aktif, tanpa mengubah sekolah pilihan mahasiswa', 'users') ?>
  <div style="padding:16px 20px">
    <?php if (!$per): ?>
      <div class="alert alert-warning">Tidak ada periode aktif. Aktifkan periode PLP terlebih dahulu.</div>
    <?php elseif (!$rencanaOtomatis): ?>
      <div class="empty">Belum ada penempatan PLP yang memenuhi syarat pada periode aktif.</div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Sekolah</th>
              <th>Calon Anggota</th>
              <th>Program Studi</th>
              <th>Kelompok Saat Ini</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rencanaOtomatis as $g):
              $nExisting = count($g['kelompok_lama']);
              $nNew = count($g['mahasiswa']);
              $berbedaPembimbing = count($g['dpl']) > 1 || count($g['pamong']) > 1;
              ?>
              <tr>
                <td><strong><?= e($g['nama_lokasi']) ?></strong></td>
                <td><?= $nNew ?> belum
                  dikelompokkan<?= $g['jumlah_sudah'] ? ' · ' . (int) $g['jumlah_sudah'] . ' sudah terdaftar' : '' ?></td>
                <td><?= count($g['prodi']) ?> prodi</td>
                <td>
                  <?= $nExisting === 0 ? 'Belum ada' : ($nExisting === 1 ? e($g['kelompok_lama'][0]['nama_kelompok']) : $nExisting . ' kelompok') ?>
                </td>
                <td>
                  <?php if ($nExisting > 1): ?>
                    <span class="badge badge-warning">Perlu diperiksa manual</span>
                  <?php elseif ($nNew === 0): ?>
                    <span class="badge">Tidak ada anggota baru</span>
                  <?php else: ?>
                    <span class="badge badge-ok"><?= $nExisting ? 'Tambah ke kelompok' : 'Buat kelompok baru' ?></span>
                  <?php endif; ?>
                  <?php if ($berbedaPembimbing): ?>
                    <div class="sub">DPL/Pamong berbeda; periksa penugasannya.</div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="sub" style="margin:12px 0">Mahasiswa tetap di sekolah penempatannya. Urutan anggota diacak saat generate,
        sedangkan jumlah program studi mengikuti data aktual. Kelompok yang sudah ada tidak dihapus.</p>
      <form method="post" data-confirm="Generate kelompok otomatis dari penempatan periode aktif?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate_otomatis">
        <button class="btn btn-primary" type="submit"><?= icon('users', 16) ?> Generate Kelompok Otomatis</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($detailKelompok): ?>
  <div class="card" style="margin-bottom: 24px; border-left: 4px solid var(--primary);">
    <?= card_head("Detail {$detailKelompok['nama_kelompok']} ({$detailKelompok['nomor_kelompok']})", "Sekolah: {$detailKelompok['nama_lokasi']}", 'users', '<a href="kelompok.php" class="btn btn-sm btn-outline">Tutup Detail</a>') ?>
    <div style="padding: 16px 20px;">
      <div class="grid"
        style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 18px;">
        <div><small style="color:var(--muted);">Dosen Pembimbing
            (DPL)</small><br><strong><?= e($detailKelompok['dpl_nama'] ?: 'Belum ditentukan') ?></strong></div>
        <div><small style="color:var(--muted);">Guru
            Pamong</small><br><strong><?= e($detailKelompok['pamong_nama'] ?: 'Belum ditentukan') ?></strong></div>
        <div><small style="color:var(--muted);">Alamat Sekolah</small><br><span
            style="font-size:0.88rem;"><?= e($detailKelompok['lokasi_alamat'] ?: '-') ?></span></div>
        <div><small style="color:var(--muted);">Total Anggota</small><br><span
            class="badge badge-ok"><?= count($detailKelompok['anggota']) ?> Mahasiswa</span></div>
      </div>

      <!-- Form Tambah Anggota ke Kelompok -->
      <div style="background:#f8faf9; padding:12px 16px; border-radius:6px; margin-bottom:16px;">
        <form method="POST" action="kelompok.php" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="tambah_anggota">
          <input type="hidden" name="kelompok_id" value="<?= $detailKelompok['id'] ?>">

          <div style="flex:1; min-width:260px;">
            <select name="mahasiswa_id" required
              style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
              <option value="">-- Pilih Mahasiswa yang Belum Memiliki Kelompok --</option>
              <?php foreach ($mhsAvailable as $am): ?>
                <option value="<?= $am['id'] ?>"><?= e($am['nama']) ?> (<?= e($am['nim']) ?>) -
                  <?= e($am['program_studi']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <select name="jabatan" style="padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
              <option value="Anggota">Sebagai Anggota</option>
              <option value="Ketua">Sebagai Ketua Kelompok</option>
            </select>
          </div>

          <button type="submit" class="btn btn-sm btn-primary"><?= icon('plus', 14) ?> Tambahkan ke Kelompok</button>
        </form>
      </div>

      <!-- Tabel Anggota Kelompok -->
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>NIM</th>
              <th>Nama Mahasiswa</th>
              <th>Program Studi</th>
              <th>Jabatan</th>
              <th>Kontak</th>
              <th style="text-align:right;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($detailKelompok['anggota'])): ?>
              <tr>
                <td colspan="6" class="empty">Belum ada mahasiswa dalam kelompok ini. Pilih mahasiswa di atas untuk
                  menambahkan.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($detailKelompok['anggota'] as $ag): ?>
                <tr>
                  <td><code><?= e($ag['nim']) ?></code></td>
                  <td><strong><?= e($ag['nama']) ?></strong></td>
                  <td><?= e($ag['program_studi']) ?></td>
                  <td>
                    <?= $ag['jabatan'] === 'Ketua' ? '<span class="badge badge-ok">Ketua Kelompok</span>' : '<span class="badge">Anggota</span>' ?>
                  </td>
                  <td><?= e($ag['no_hp'] ?: $ag['email']) ?></td>
                  <td style="text-align:right;">
                    <form method="POST" action="kelompok.php"
                      onsubmit="return confirm('Keluarkan mahasiswa ini dari kelompok?');" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="hapus_anggota">
                      <input type="hidden" name="kelompok_id" value="<?= $detailKelompok['id'] ?>">
                      <input type="hidden" name="anggota_id" value="<?= $ag['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Keluarkan</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Form Tambah / Edit Kelompok -->
<div class="card" style="margin-bottom: 24px;">
  <?= card_head($editRow ? 'Edit Kelompok PLP' : 'Buat Kelompok PLP Baru', 'Atur nomor kelompok, nama, sekolah mitra, DPL, dan pamong', 'plus') ?>
  <div style="padding: 16px 20px;">
    <form method="POST" action="kelompok.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_kelompok">
      <input type="hidden" name="id" value="<?= $editRow['id'] ?? 0 ?>">

      <div class="grid" style="grid-template-columns: 1fr 2fr 2fr; gap: 14px; margin-bottom: 14px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Nomor Kelompok *</label>
          <input type="text" name="nomor_kelompok" value="<?= e($editRow['nomor_kelompok'] ?? '') ?>" required
            placeholder="Contoh: KEL-01"
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
          <?= field_err($errors, 'nomor_kelompok') ?>
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Nama Kelompok *</label>
          <input type="text" name="nama_kelompok" value="<?= e($editRow['nama_kelompok'] ?? '') ?>" required
            placeholder="Contoh: Kelompok PLP MAN 1 Kota Cirebon"
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
          <?= field_err($errors, 'nama_kelompok') ?>
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Sekolah Mitra Penempatan
            *</label>
          <select name="lokasi_id" required
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Pilih Sekolah Mitra --</option>
            <?php foreach ($sekolahList as $s): ?>
              <option value="<?= $s['id'] ?>" <?= ($editRow['lokasi_id'] ?? 0) == $s['id'] ? 'selected' : '' ?>>
                <?= e($s['nama_lokasi']) ?> (<?= e($s['wilayah'] ?: 'Mitra') ?>)</option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'lokasi_id') ?>
        </div>
      </div>

      <div class="grid" style="grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Dosen Pembimbing Lapangan
            (DPL)</label>
          <select name="dpl_id" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Belum Ditentukan --</option>
            <?php foreach ($dplList as $d): ?>
              <option value="<?= $d['id'] ?>" <?= ($editRow['dpl_id'] ?? 0) == $d['id'] ? 'selected' : '' ?>>
                <?= e($d['nama']) ?> - <?= e($d['program_studi'] ?: 'DPL') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Guru Pamong
            (Sekolah)</label>
          <select name="pamong_id"
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Belum Ditentukan --</option>
            <?php foreach ($pamongList as $p): ?>
              <option value="<?= $p['id'] ?>" <?= ($editRow['pamong_id'] ?? 0) == $p['id'] ? 'selected' : '' ?>>
                <?= e($p['nama']) ?> (<?= e($p['nama_instansi'] ?: 'Pamong') ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Catatan / Keterangan
          Kelompok</label>
        <textarea name="keterangan" rows="2" placeholder="Catatan instruksi khusus bagi kelompok..."
          style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;"><?= e($editRow['keterangan'] ?? '') ?></textarea>
      </div>

      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?>
          <?= $editRow ? 'Simpan Perubahan' : 'Buat Kelompok' ?></button>
        <?php if ($editRow): ?><a href="kelompok.php" class="btn btn-outline">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Daftar Kelompok PLP -->
<div class="card">
  <?= card_head('Daftar Kelompok PLP FITK', 'Total ' . count($kelompokList) . ' kelompok terdaftar', 'users') ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>No. Kelompok</th>
          <th>Nama Kelompok & Sekolah</th>
          <th>DPL</th>
          <th>Guru Pamong</th>
          <th style="text-align:center;">Anggota</th>
          <th style="text-align:right;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($kelompokList)): ?>
          <tr>
            <td colspan="6" class="empty">Belum ada kelompok PLP yang dibuat.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($kelompokList as $k): ?>
            <tr>
              <td><span class="badge badge-info"><?= e($k['nomor_kelompok']) ?></span></td>
              <td>
                <a href="?detail=<?= $k['id'] ?>" style="font-weight:700; color:var(--primary); text-decoration:none;">
                  <?= e($k['nama_kelompok']) ?>
                </a>
                <span class="sub" style="display:block; font-size:0.82rem;"><?= e($k['nama_lokasi']) ?>
                  (<?= e($k['wilayah'] ?: 'Mitra') ?>)</span>
              </td>
              <td><?= e($k['dpl_nama'] ?: '-') ?></td>
              <td><?= e($k['pamong_nama'] ?: '-') ?></td>
              <td style="text-align:center;">
                <a href="?detail=<?= $k['id'] ?>" class="badge badge-ok" style="text-decoration:none;">
                  <?= (int) $k['jumlah_anggota'] ?> Mahasiswa
                </a>
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex; gap:6px;">
                  <a href="?detail=<?= $k['id'] ?>" class="btn btn-sm btn-outline">Anggota</a>
                  <a href="?action=edit&id=<?= $k['id'] ?>" class="btn btn-sm btn-outline">Edit</a>
                  <form method="POST" action="kelompok.php" onsubmit="return confirm('Hapus kelompok ini?');"
                    style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_kelompok">
                    <input type="hidden" name="id" value="<?= $k['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end(); ?>