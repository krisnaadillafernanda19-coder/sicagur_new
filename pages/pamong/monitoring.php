<?php
/** Monitoring Kegiatan Lapangan — lihat logbook/dokumentasi, catat monitoring */
require_once __DIR__ . '/../../includes/bootstrap.php';
$p = pamong_guard('monitoring.php');
$id = (int) $p['id'];
$user = getCurrentUser();
$errors = [];
$per = periode_aktif();
$targetLog = (int) ($per['target_hari_logbook'] ?? 36);

if (is_post()) {
  csrf_check();
  $ptId = post_int('pt');
  if (post('action') === 'hapus') {
    q("DELETE b FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE b.id = ? AND pt.pamong_id = ? AND b.pembimbing_id = ? AND b.jenis_pembimbing = 'Guru Pamong'", [post_int('id'), $id, $user['id']]);
    flash('success', 'Catatan dihapus.');
    redirect('monitoring.php?pt=' . $ptId);
  }
  $d = ['tanggal' => post('tanggal'), 'topik' => post('topik'), 'hasil_bimbingan' => post('hasil_bimbingan')];
  $errors = validate($d, ['tanggal' => ['label' => 'Tanggal', 'rules' => 'required|date'], 'topik' => ['label' => 'Fokus monitoring', 'rules' => 'required|max:500'], 'hasil_bimbingan' => ['label' => 'Temuan / catatan', 'rules' => 'max:2000']]);
  if (!$errors && !q_val("SELECT id FROM penempatan WHERE id = ? AND pamong_id = ? AND status <> 'Dibatalkan'", [$ptId, $id]))
    $errors['topik'] = 'Mahasiswa tidak valid.';
  if (!$errors) {
    q("INSERT INTO bimbingan (penempatan_id, pembimbing_id, jenis_pembimbing, tanggal, topik, hasil_bimbingan, status) VALUES (?,?, 'Guru Pamong', ?,?,?, 'Selesai')", [$ptId, $user['id'], $d['tanggal'], $d['topik'], $d['hasil_bimbingan'] ?: null]);
    flash('success', 'Catatan monitoring disimpan dan dapat dilihat mahasiswa.');
    redirect('monitoring.php?pt=' . $ptId);
  }
  $_GET['pt'] = (string) $ptId;
  old_set($d);
}
$rows = mahasiswa_bimbingan('pamong_id', $id);
$ptId = get_int('pt');
$sel = null;
foreach ($rows as $r)
  if ((int) $r['pt_id'] === $ptId)
    $sel = $r;
$f = $_SESSION['_old'] ?? ['tanggal' => date('Y-m-d')];
page_start(['title' => 'Monitoring Kegiatan Lapangan', 'active' => 'monitoring.php', 'desc' => 'Pantau kegiatan mahasiswa dan catat hasil monitoring di lapangan.']);
if ($sel):
  $logs = q_all("SELECT * FROM logbook WHERE penempatan_id = ? AND status_validasi <> 'Draf' ORDER BY tanggal DESC LIMIT 10", [$ptId]);
  $cat = q_all("SELECT * FROM bimbingan WHERE penempatan_id = ? AND jenis_pembimbing = 'Guru Pamong' ORDER BY tanggal DESC LIMIT 20", [$ptId]);
  $doks = q_all("
    SELECT
        dk.id,
        dk.judul,
        dk.link_drive,
        dk.status_verifikasi,
        COALESCE(dk.tanggal_kegiatan, lg.tanggal) AS tanggal_kegiatan
    FROM dokumentasi dk
    JOIN logbook lg ON lg.id = dk.logbook_id
    WHERE lg.penempatan_id = ?
      AND dk.link_drive IS NOT NULL
      AND dk.link_drive <> ''

    UNION ALL

    SELECT
        NULL AS id,
        'Dokumentasi Logbook' AS judul,
        lg.link_drive,
        'Tercantum di Logbook' AS status_verifikasi,
        lg.tanggal AS tanggal_kegiatan
    FROM logbook lg
    WHERE lg.penempatan_id = ?
      AND lg.link_drive IS NOT NULL
      AND lg.link_drive <> ''
      AND NOT EXISTS (
          SELECT 1
          FROM dokumentasi dk
          WHERE dk.logbook_id = lg.id
            AND dk.link_drive = lg.link_drive
      )

    ORDER BY tanggal_kegiatan DESC
", [$ptId, $ptId]);
  ?>
  <div class="card">
    <?= card_head($sel['nama'], $sel['nim'] . ' · ' . $sel['nama_lokasi'], 'user', '<a class="btn btn-outline btn-sm" href="monitoring.php">Kembali</a>') ?>
    <div class="stats" style="margin:0">
      <?= stat_card('Logbook disetujui', $sel['log_ok'] . '/' . $targetLog, $sel['log_total'] . ' entri diajukan', 'book') ?>
      <?= stat_card('Dokumentasi Google Drive', (string) count($doks), 'Tautan dokumentasi terdaftar', 'link', 'blue') ?>
      <?= stat_card('Logbook terakhir', e($sel['log_terakhir'] ? tgl($sel['log_terakhir'], 'mid') : '—'), 'Entri terbaru', 'calendar', 'gold') ?>
    </div>
  </div>

  <div class="grid g2">
    <div class="card">
      <?= card_head('Logbook terbaru', 'Hanya lihat', 'book') ?>
      <?php if (!$logs): ?>
        <p class="hint">Belum ada logbook diajukan.</p>
      <?php else: ?>
        <table class="tbl">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Aktivitas</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td><?= e(tgl($l['tanggal'], 'short')) ?></td>
                <td><?= e(mb_strimwidth($l['kegiatan'], 0, 50, '…')) ?></td>
                <td><?= badge($l['status_validasi']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div class="card">
      <?= card_head('Catatan monitoring', 'Tambah temuan di lapangan', 'activity') ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="pt" value="<?= $ptId ?>">
        <div class="row2">
          <div class="field"><label>Tanggal *</label><input class="input" type="date" name="tanggal"
              value="<?= e($f['tanggal'] ?? '') ?>"><?= field_err($errors, 'tanggal') ?></div>
          <div class="field"><label>Fokus monitoring *</label><input class="input" name="topik" maxlength="500"
              value="<?= e($f['topik'] ?? '') ?>"><?= field_err($errors, 'topik') ?></div>
        </div>
        <div class="field"><label>Temuan / catatan</label><textarea class="textarea" style="min-height:70px"
            name="hasil_bimbingan"><?= e($f['hasil_bimbingan'] ?? '') ?></textarea><?= field_err($errors, 'hasil_bimbingan') ?>
        </div>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Catatan</button>
      </form>
      <?php foreach ($cat as $c): ?>
        <div class="berkas-item" style="margin-top:10px">
          <div class="bi-main"><b><?= e($c['topik']) ?></b><small><?= e(tgl($c['tanggal'], 'mid')) ?> ·
              <?= e($c['hasil_bimbingan'] ?? '-') ?></small></div>
          <form method="post" class="inline" data-confirm="Hapus catatan ini?"><?= csrf_field() ?><input type="hidden"
              name="action" value="hapus"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden"
              name="pt" value="<?= $ptId ?>"><button class="lnk" type="submit">Hapus</button></form>
        </div><?php endforeach; ?>
    </div>
  </div>

  <div class="card" style="margin-top:18px">
    <?= card_head(
      'Dokumentasi Google Drive',
      'Tautan bukti kegiatan PLP mahasiswa',
      'link'
    ) ?>

    <?php if (!$doks): ?>
      <div class="empty">
        <h3>Belum Ada Dokumentasi</h3>
        <p>Mahasiswa belum mencantumkan tautan dokumentasi Google Drive.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Dokumentasi</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($doks as $dok): ?>
              <?php
              $url = trim((string) ($dok['link_drive'] ?? ''));
              $host = strtolower((string) parse_url($url, PHP_URL_HOST));

              $validUrl = filter_var($url, FILTER_VALIDATE_URL)
                && parse_url($url, PHP_URL_SCHEME) === 'https'
                && in_array($host, [
                  'drive.google.com',
                  'docs.google.com',
                  'sheets.google.com',
                  'photos.google.com'
                ], true);
              ?>
              <tr>
                <td>
                  <?= e(tgl($dok['tanggal_kegiatan'], 'short')) ?>
                </td>

                <td>
                  <strong><?= e($dok['judul']) ?></strong>
                </td>

                <td>
                  <?= e($dok['status_verifikasi']) ?>
                </td>

                <td>
                  <?php if ($validUrl): ?>
                    <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                      <?= icon('external-link', 14) ?>
                      Buka Google Drive
                    </a>
                  <?php else: ?>
                    <span class="hint">Tautan tidak valid</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="card"><?= card_head('Kegiatan mahasiswa', count($rows) . ' mahasiswa', 'activity') ?>
    <?php if (!$rows): ?>
      <div class="empty">
        <h3>Belum ada mahasiswa</h3>
      </div><?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Logbook disetujui</th>
              <th>Dokumentasi</th>
              <th>Logbook terakhir</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['nama_lokasi']) ?></span></td>
                <td style="min-width:150px"><?= (int) $r['log_ok'] ?>/<?= $targetLog ?>
                  <div class="progress" style="margin-top:5px"><i
                      style="width:<?= min(100, pct((int) $r['log_ok'], $targetLog)) ?>%"></i></div>
                </td>
                <td><?= (int) $r['dok_n'] ?></td>
                <td><?= $r['log_terakhir'] ? e(tgl($r['log_terakhir'], 'mid')) : '-' ?></td>
                <td class="act"><a class="lnk" href="?pt=<?= (int) $r['pt_id'] ?>">Detail</a></td>
              </tr><?php endforeach; ?>
          </tbody>
        </table>
      </div><?php endif; ?>
  </div>
<?php endif;
old_clear();
page_end();
