<?php
/** Plotting Mahasiswa — tetapkan lokasi, DPL, Guru Pamong, periode pelaksanaan */
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = guard(ROLE_ADMIN);
$per = periode_aktif();
$errors = [];
$periodeId = (int) ($per['id'] ?? 0);

if (is_post()) {
  csrf_check();
  $pid = post_int('pendaftaran_id');
  $d = ['lokasi_id' => post('lokasi_id'), 'dpl_id' => post('dpl_id'), 'pamong_id' => post('pamong_id'), 'mulai' => post('mulai'), 'selesai' => post('selesai')];
  $errors = validate($d, [
    'lokasi_id' => ['label' => 'Lokasi', 'rules' => 'required|int'],
    'dpl_id' => ['label' => 'DPL', 'rules' => 'required|int'],
    'pamong_id' => ['label' => 'Guru Pamong', 'rules' => 'required|int'],
    'mulai' => ['label' => 'Tanggal mulai', 'rules' => 'required|date'],
    'selesai' => ['label' => 'Tanggal selesai', 'rules' => 'required|date'],
  ]);
  if (!$errors && $d['selesai'] < $d['mulai'])
    $errors['selesai'] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
  if (!$errors && $per && $per['batas_plotting'] && date('Y-m-d') > $per['batas_plotting'] && post('action') === 'plot') {
    $errors['lokasi_id'] = 'Batas plotting periode ini (' . tgl($per['batas_plotting']) . ') sudah terlewati.';
  }
  if (!$errors) {
    if (post('action') === 'plot') {
      $r = plot_mahasiswa($pid, (int) $d['lokasi_id'], (int) $d['dpl_id'], (int) $d['pamong_id'], $d['mulai'], $d['selesai'], (int) $admin['id']);
      if ($r['ok']) {
        flash('success', 'Penempatan berhasil ditetapkan.');
        redirect('plotting.php');
      }
      $errors['lokasi_id'] = $r['error'];
    } elseif (post('action') === 'ubah') {
      $pt = q_one("SELECT * FROM penempatan WHERE pendaftaran_id = ?", [$pid]);
      $pdo = db();
      try {
        $pdo->beginTransaction();
        if (!$pt || $pt['status'] === 'Dibatalkan')
          throw new RuntimeException('Penempatan tidak ditemukan atau sudah dibatalkan.');
        $pd = q_one("SELECT mahasiswa_id, periode_id, jenis_program FROM pendaftaran WHERE id = ? FOR UPDATE", [$pid]);
        if (!$pd || !$periodeId || (int) $pd['periode_id'] !== $periodeId)
          throw new RuntimeException('Pendaftaran bukan dari periode aktif.');
        $anggota = q_one("SELECT ka.kelompok_id, kp.nama_kelompok, kp.lokasi_id, kp.dpl_id, kp.pamong_id
                                  FROM kelompok_anggota ka
                                  JOIN kelompok_plp kp ON kp.id = ka.kelompok_id
                                  WHERE ka.mahasiswa_id = ? AND kp.periode_id = ? FOR UPDATE", [(int) $pd['mahasiswa_id'], $periodeId]);
        if ($anggota && (int) $d['lokasi_id'] !== (int) $pt['lokasi_id']) {
          throw new RuntimeException('Mahasiswa sudah menjadi anggota ' . $anggota['nama_kelompok'] . '. Sesuaikan keanggotaan di menu Kelompok PLP sebelum mengganti sekolah penempatan.');
        }
        if ($anggota && ((int) $d['dpl_id'] !== (int) $pt['dpl_id'] || (int) $d['pamong_id'] !== (int) $pt['pamong_id'])) {
          $bedaDpl = $anggota['dpl_id'] !== null && (int) $anggota['dpl_id'] !== (int) $d['dpl_id'];
          $bedaPamong = $anggota['pamong_id'] !== null && (int) $anggota['pamong_id'] !== (int) $d['pamong_id'];
          if ($bedaDpl || $bedaPamong)
            throw new RuntimeException('DPL atau Guru Pamong berbeda dengan penugasan kelompok yang sudah terbentuk. Periksa dan selaraskan di menu Kelompok PLP terlebih dahulu.');
        }
        if ((int) $d['lokasi_id'] !== (int) $pt['lokasi_id']) {
          $lok = q_one("SELECT * FROM lokasi WHERE id = ? FOR UPDATE", [(int) $d['lokasi_id']]);
          if (!$lok || $lok['status'] !== 'Aktif')
            throw new RuntimeException('Lokasi tidak tersedia.');
          $terisi = (int) q_val("SELECT COUNT(*) FROM penempatan WHERE lokasi_id = ? AND status <> 'Dibatalkan'", [(int) $d['lokasi_id']]);
          if ($terisi >= (int) $lok['kuota'])
            throw new RuntimeException('Kuota lokasi tujuan sudah penuh.');
        }
        if (!q_val("SELECT id FROM dpl WHERE id = ?", [(int) $d['dpl_id']]) || !q_val("SELECT id FROM pamong WHERE id = ?", [(int) $d['pamong_id']]))
          throw new RuntimeException('DPL / Guru Pamong tidak valid.');
        q("UPDATE penempatan SET lokasi_id=?, dpl_id=?, pamong_id=?, tanggal_mulai=?, tanggal_selesai=? WHERE id=?", [(int) $d['lokasi_id'], (int) $d['dpl_id'], (int) $d['pamong_id'], $d['mulai'], $d['selesai'], $pt['id']]);
        q("UPDATE pendaftaran SET lokasi_id = ? WHERE id = ?", [(int) $d['lokasi_id'], $pid]);
        $pdo->commit();
        flash('success', 'Penempatan berhasil diperbarui.');
        redirect('plotting.php');
      } catch (Throwable $e) {
        if ($pdo->inTransaction())
          $pdo->rollBack();
        $errors['lokasi_id'] = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memperbarui penempatan.';
      }
    }
  }
}

$q = get('q');
$fs = get('status');
$filterLokasi = get_int('lokasi');
$where = [
  "pd.status NOT IN ('Draf','Dibatalkan')",
  "(m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')"
];
$params = [];
if ($periodeId) {
  $where[] = 'pd.periode_id = ?';
  $params[] = $periodeId;
}
if ($filterLokasi > 0) {
  $where[] = "(pt.lokasi_id = ? OR (pt.id IS NULL AND EXISTS (SELECT 1 FROM pengajuan_lokasi px WHERE px.pendaftaran_id = pd.id AND px.lokasi_id = ? AND px.status <> 'Dibatalkan')))";
  $params[] = $filterLokasi;
  $params[] = $filterLokasi;
}
if ($q !== '') {
  $where[] = '(u.nama LIKE ? OR m.nim LIKE ? OR m.program_studi LIKE ? OR m.fakultas LIKE ?)';
  array_push($params, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
}
$W = implode(' AND ', $where);
$stateExpr = "CASE WHEN pt.id IS NOT NULL AND pt.status <> 'Dibatalkan' THEN 'Ditempatkan' WHEN pd.status = 'Diterima' THEN 'Siap plotting' ELSE 'Belum siap' END";
if (in_array($fs, ['Ditempatkan', 'Siap plotting', 'Belum siap'], true)) {
  $W .= " AND {$stateExpr} = ?";
  $params[] = $fs;
}
$from = "FROM pendaftaran pd JOIN mahasiswa m ON m.id = pd.mahasiswa_id JOIN users u ON u.id = m.user_id
         LEFT JOIN penempatan pt ON pt.pendaftaran_id = pd.id LEFT JOIN lokasi l ON l.id = pt.lokasi_id WHERE {$W}";
$total = (int) q_val("SELECT COUNT(*) {$from}", $params);
$pg = paginate($total, 8);
$rows = q_all("SELECT pd.id AS pid, pd.status AS pd_status, u.nama, m.nim, m.program_studi, m.fakultas, l.nama_lokasi, {$stateExpr} AS state,
    (SELECT l2.nama_lokasi FROM pengajuan_lokasi pl JOIN lokasi l2 ON l2.id = pl.lokasi_id WHERE pl.pendaftaran_id = pd.id AND pl.status <> 'Dibatalkan' ORDER BY pl.prioritas LIMIT 1) AS pilihan
    {$from} ORDER BY FIELD({$stateExpr}, 'Siap plotting','Belum siap','Ditempatkan'), u.nama LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

$sel = null;
$selId = get_int('sel') ?: post_int('pendaftaran_id');
if ($selId) {
  $sel = q_one("SELECT pd.id AS pid, pd.status AS pd_status, pd.jenis_program, u.nama, m.nim, pt.id AS pt_id, pt.lokasi_id, pt.dpl_id, pt.pamong_id, pt.tanggal_mulai, pt.tanggal_selesai, pt.status AS pt_status
                  FROM pendaftaran pd JOIN mahasiswa m ON m.id = pd.mahasiswa_id JOIN users u ON u.id = m.user_id LEFT JOIN penempatan pt ON pt.pendaftaran_id = pd.id WHERE pd.id = ? AND pd.periode_id = ?", [$selId, $periodeId]);
}
$lokasiList = q_all("SELECT l.*, " . SQL_TERISI . " AS terisi FROM lokasi l WHERE l.status = 'Aktif' ORDER BY l.nama_lokasi");
$dplList = q_all("SELECT d.id, u.nama, (SELECT COUNT(*) FROM penempatan p WHERE p.dpl_id = d.id AND p.status <> 'Dibatalkan') AS jml FROM dpl d JOIN users u ON u.id = d.user_id WHERE u.is_active = 1 ORDER BY u.nama");
$pamongList = q_all("SELECT p.id, u.nama, p.nama_instansi FROM pamong p JOIN users u ON u.id = p.user_id WHERE u.is_active = 1 ORDER BY u.nama");
$selSiap = $sel && ($sel['pt_id'] || $sel['pd_status'] === 'Diterima');
$kelompokSel = null;
if ($sel && $sel['jenis_program'] === 'PLP') {
  $kelompokSel = q_one("SELECT kp.id, kp.nama_kelompok, kp.lokasi_id, kp.dpl_id, kp.pamong_id
                          FROM kelompok_anggota ka JOIN kelompok_plp kp ON kp.id = ka.kelompok_id
                          JOIN mahasiswa m ON m.id = ka.mahasiswa_id
                          JOIN pendaftaran pd ON pd.mahasiswa_id = m.id
                          WHERE pd.id = ? AND kp.periode_id = ? LIMIT 1", [(int) $sel['pid'], $periodeId]);
}
$ringkasan = ['pendaftar' => 0, 'ditempatkan' => 0, 'belum_siap' => 0];
if ($periodeId) {
  $ringkasan = q_one("SELECT COUNT(*) AS pendaftar,
        SUM(CASE WHEN pt.id IS NOT NULL AND pt.status <> 'Dibatalkan' THEN 1 ELSE 0 END) AS ditempatkan,
        SUM(CASE WHEN (pt.id IS NULL OR pt.status = 'Dibatalkan') AND pd.status <> 'Diterima' THEN 1 ELSE 0 END) AS belum_siap
        FROM pendaftaran pd LEFT JOIN penempatan pt ON pt.pendaftaran_id = pd.id
        WHERE pd.periode_id = ? AND pd.status NOT IN ('Draf','Dibatalkan')", [$periodeId]) ?: $ringkasan;
}
$perSekolah = $periodeId ? q_all("SELECT l.id, l.nama_lokasi, l.kuota,
    COUNT(DISTINCT pt.mahasiswa_id) AS total_mhs,
    COUNT(DISTINCT m.program_studi) AS total_prodi,
    COUNT(DISTINCT kp.id) AS total_kelompok
    FROM penempatan pt
    JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
    JOIN lokasi l ON l.id = pt.lokasi_id
    JOIN mahasiswa m ON m.id = pt.mahasiswa_id
    LEFT JOIN kelompok_plp kp ON kp.lokasi_id = l.id AND kp.periode_id = pd.periode_id
    WHERE pd.periode_id = ? AND pd.jenis_program = 'PLP' AND pd.status = 'Diterima'
      AND pt.status <> 'Dibatalkan'
    GROUP BY l.id, l.nama_lokasi, l.kuota
    ORDER BY l.nama_lokasi", [$periodeId]) : [];
$def = fn($k, $fallback) => post($k, (string) ($fallback ?? ''));

page_start(['title' => 'Plotting Mahasiswa', 'active' => 'plotting.php', 'desc' => 'Kelola penempatan mahasiswa dan kesesuaiannya dengan kelompok PLP periode aktif.']);
?>
<div class="grid g3" style="margin-bottom:18px">
  <?= stat_card('Total Pendaftar', (string) (int) $ringkasan['pendaftar'], 'Periode aktif', 'users') ?>
  <?= stat_card('Ditempatkan', (string) (int) $ringkasan['ditempatkan'], 'Mahasiswa telah diplot', 'check-circle', 'green') ?>
  <?= stat_card('Belum Siap', (string) (int) $ringkasan['belum_siap'], 'Perlu melengkapi persyaratan', 'alert', 'gold') ?>
</div>
<div class="card" style="margin-bottom:18px">
  <?= card_head('Ringkasan Penempatan per Sekolah', 'Jumlah mahasiswa PLP yang sudah ditempatkan pada periode aktif', 'pin', '<a class="btn btn-outline btn-sm" href="kelompok.php">Kelola Kelompok PLP</a>') ?>
  <?php if (!$perSekolah): ?>
    <p class="hint">Belum ada penempatan PLP yang diterima pada periode aktif.</p>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Sekolah</th>
            <th>Mahasiswa</th>
            <th>Program Studi</th>
            <th>Kelompok</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody><?php foreach ($perSekolah as $sk): ?>
            <tr>
              <td><strong><?= e($sk['nama_lokasi']) ?></strong></td>
              <td><?= (int) $sk['total_mhs'] ?> / <?= (int) $sk['kuota'] ?></td>
              <td><?= (int) $sk['total_prodi'] ?> prodi</td>
              <td><?= (int) $sk['total_kelompok'] ?> kelompok</td>
              <td><a class="lnk" href="?lokasi=<?= (int) $sk['id'] ?>">Lihat Mahasiswa</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<form class="toolbar" method="get">
  <div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>"
      placeholder="Cari NIM atau nama mahasiswa"></div>
  <select class="select" name="lokasi">
    <option value="">Semua sekolah</option>
    <?php foreach ($lokasiList as $lok): ?>
      <option value="<?= (int) $lok['id'] ?>" <?= $filterLokasi === (int) $lok['id'] ? 'selected' : '' ?>>
        <?= e($lok['nama_lokasi']) ?></option><?php endforeach; ?>
  </select>
  <select class="select" name="status">
    <option value="">Semua status</option><?php foreach (['Siap plotting', 'Belum siap', 'Ditempatkan'] as $s): ?>
      <option <?= $fs === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button>
</form>

<div class="grid g-main">
  <div class="card">
    <?= card_head('Daftar mahasiswa', 'Hanya pendaftar yang berkasnya lengkap dapat diplotting', 'users') ?>
    <?php if (!$rows): ?>
      <div class="empty"><?= icon('users', 30) ?>
        <h3>Belum ada pendaftar</h3>
        <p>Mahasiswa akan muncul setelah mengirim pendaftaran PLP/Magang.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Lokasi</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><strong><?= e($r['nama']) ?></strong><span
                    class="sub"><?= e($r['nim']) ?><?= !empty($r['program_studi']) ? ' · ' . e($r['program_studi']) : '' ?><?= !empty($r['fakultas']) ? ' (' . e($r['fakultas']) . ')' : '' ?></span>
                </td>
                <td>
                  <?= $r['nama_lokasi'] ? e($r['nama_lokasi']) : ($r['pilihan'] ? '<span class="sub" style="margin:0">Pilihan: ' . e($r['pilihan']) . '</span>' : '<span class="sub" style="margin:0">Belum dipilih</span>') ?>
                </td>
                <td><?= badge($r['state']) ?></td>
                <td class="act"><?php if ($r['state'] === 'Belum siap'): ?><span class="sub" style="margin:0">Berkas belum
                      lengkap</span><?php else: ?>
                    <a class="lnk"
                      href="?<?= e(http_build_query(array_filter(['sel' => $r['pid'], 'q' => $q, 'status' => $fs, 'lokasi' => $filterLokasi ?: null, 'p' => $pg['page']]))) ?>"><?= $r['state'] === 'Ditempatkan' ? 'Ubah' : 'Plot' ?></a><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="tbl-foot"><span>Menampilkan <?= count($rows) ?> dari <?= $total ?>
          pendaftar</span><?= pager_html($pg) ?></div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <?= card_head('Tetapkan penempatan', $sel ? $sel['nama'] . ' · ' . $sel['nim'] : 'Pilih mahasiswa dari daftar', 'route') ?>
      <?php if (!$sel): ?>
        <div class="empty" style="padding:18px">
          <p>Klik <b>Plot</b> pada mahasiswa berstatus <i>Siap plotting</i> untuk menetapkan lokasi, DPL, dan Guru Pamong.
          </p>
        </div>
      <?php elseif (!$selSiap): ?>
        <div class="alert alert-warning"><?= icon('alert', 18) ?>
          <div>Pendaftaran mahasiswa ini belum berstatus Diterima (seluruh berkas wajib harus Valid).</div>
        </div>
      <?php else:
        $isUbah = (bool) $sel['pt_id']; ?>
        <?php if ($kelompokSel): ?>
          <div class="alert alert-info" style="margin-bottom:14px">
            <?= icon('info', 18) ?>
            <div>Terdaftar di kelompok <strong><?= e($kelompokSel['nama_kelompok']) ?></strong>.
              Perubahan sekolah dibatasi sampai keanggotaan kelompok disesuaikan melalui menu Kelompok PLP.</div>
          </div>
        <?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="pendaftaran_id"
            value="<?= (int) $sel['pid'] ?>"><input type="hidden" name="action" value="<?= $isUbah ? 'ubah' : 'plot' ?>">
          <div class="field"><label>Lokasi penempatan *</label><select class="select" name="lokasi_id">
              <option value="">— Pilih lokasi —</option>
              <?php $curL = $def('lokasi_id', $sel['lokasi_id']);
              foreach ($lokasiList as $l):
                $sisa = (int) $l['kuota'] - (int) $l['terisi'];
                $mine = $isUbah && (int) $l['id'] === (int) $sel['lokasi_id'];
                $disabled = ($sisa <= 0 && !$mine); ?>
                <option value="<?= (int) $l['id'] ?>" <?= (string) $l['id'] === (string) $curL ? 'selected' : '' ?>     <?= $disabled ? 'disabled' : '' ?>><?= e($l['nama_lokasi']) ?> (sisa <?= max(0, $sisa) ?>)</option>
              <?php endforeach; ?>
            </select><?= field_err($errors, 'lokasi_id') ?></div>
          <div class="field"><label>DPL *</label><select class="select" name="dpl_id">
              <option value="">— Pilih DPL —</option>
              <?php $curD = $def('dpl_id', $sel['dpl_id']);
              foreach ($dplList as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= (string) $d['id'] === (string) $curD ? 'selected' : '' ?>>
                  <?= e($d['nama']) ?> (<?= (int) $d['jml'] ?> mhs)</option><?php endforeach; ?>
            </select><?= field_err($errors, 'dpl_id') ?></div>
          <div class="field"><label>Guru Pamong *</label><select class="select" name="pamong_id">
              <option value="">— Pilih Guru Pamong —</option>
              <?php $curP = $def('pamong_id', $sel['pamong_id']);
              foreach ($pamongList as $p): ?>
                <option value="<?= (int) $p['id'] ?>" <?= (string) $p['id'] === (string) $curP ? 'selected' : '' ?>>
                  <?= e($p['nama']) ?>    <?= $p['nama_instansi'] ? ' — ' . e($p['nama_instansi']) : '' ?></option>
              <?php endforeach; ?>
            </select><?= field_err($errors, 'pamong_id') ?></div>
          <div class="row2">
            <div class="field"><label>Mulai *</label><input class="input" type="date" name="mulai"
                value="<?= e($def('mulai', $sel['tanggal_mulai'] ?? ($per['tanggal_mulai'] ?? ''))) ?>"><?= field_err($errors, 'mulai') ?>
            </div>
            <div class="field"><label>Selesai *</label><input class="input" type="date" name="selesai"
                value="<?= e($def('selesai', $sel['tanggal_selesai'] ?? ($per['tanggal_selesai'] ?? ''))) ?>"><?= field_err($errors, 'selesai') ?>
            </div>
          </div>
          <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?>
              <?= $isUbah ? 'Simpan Perubahan' : 'Tetapkan Penempatan' ?></button></div>
        </form>
      <?php endif; ?>
    </div>
    <div class="card">
      <?= card_head('Ketersediaan kuota', 'Lokasi aktif', 'pin') ?>
      <?php if (!$lokasiList): ?>
        <p class="hint">Belum ada lokasi aktif.</p><?php endif; ?>
      <?php foreach (array_slice($lokasiList, 0, 6) as $l):
        $p = pct((int) $l['terisi'], max(1, (int) $l['kuota'])); ?>
        <div style="margin-bottom:12px">
          <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:5px">
            <span><?= e($l['nama_lokasi']) ?></span><b><?= (int) $l['terisi'] ?>/<?= (int) $l['kuota'] ?></b></div>
          <div class="progress"><i style="width:<?= min(100, $p) ?>%"></i></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php page_end();
