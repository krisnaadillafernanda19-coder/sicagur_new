<?php
/** Monitoring kegiatan mahasiswa bimbingan + verifikasi dokumentasi */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('monitoring.php');
$id = (int)$d['id'];
$per = periode_aktif();
$targetLog = (int)($per['target_hari_logbook'] ?? 36);
$targetDok = (int)($per['target_dokumentasi'] ?? 15);

if (is_post()) {
    csrf_check();
    if (post('action') === 'verifikasi_dok') {
        $dk = q_one(
            "SELECT dk.id FROM dokumentasi dk
             JOIN logbook lg ON lg.id = dk.logbook_id
             JOIN penempatan pt ON pt.id = lg.penempatan_id
             WHERE dk.id = ? AND pt.dpl_id = ?",
            [post_int('id'), $id]
        );
        if ($dk) {
            q("UPDATE dokumentasi SET status_verifikasi = 'Terverifikasi' WHERE id = ?", [$dk['id']]);
            flash('success', 'Dokumentasi diverifikasi.');
        } else {
            flash('danger', 'Dokumentasi tidak ditemukan.');
        }
    }
    redirect('monitoring.php?pt=' . post_int('pt'));
}

$ptId = get_int('pt');
$rows = mahasiswa_bimbingan('dpl_id', $id);
$sel  = null;
foreach ($rows as $r) {
    if ((int)$r['pt_id'] === $ptId) { $sel = $r; break; }
}

page_start([
    'title'  => 'Monitoring',
    'active' => 'monitoring.php',
    'desc'   => 'Pantau progres logbook dan dokumentasi mahasiswa bimbingan.',
]);

if ($sel):
    $logs = q_all(
        "SELECT * FROM logbook
         WHERE penempatan_id = ? AND status_validasi <> 'Draf'
         ORDER BY tanggal DESC LIMIT 15",
        [$ptId]
    );
    $doks = q_all("
        SELECT
            dk.id,
            dk.judul,
            dk.link_drive,
            dk.status_verifikasi,
            COALESCE(dk.tanggal_kegiatan, lg.tanggal) AS tanggal_kegiatan,
            1 AS bisa_verifikasi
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
            lg.tanggal AS tanggal_kegiatan,
            0 AS bisa_verifikasi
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
    <?= card_head(
        $sel['nama'],
        $sel['nim'] . ' · ' . $sel['nama_lokasi'],
        'user',
        '<a class="btn btn-outline btn-sm" href="monitoring.php">Kembali</a>'
    ) ?>
    <div class="stats" style="margin:0">
      <?= stat_card('Logbook disetujui', $sel['log_ok'] . '/' . $targetLog, $sel['log_wait'] . ' menunggu validasi', 'book') ?>
      <?= stat_card('Dokumentasi Google Drive', count($doks) . '/' . $targetDok, 'Tautan dokumentasi terdaftar', 'link', 'blue') ?>
      <?= stat_card('Logbook terakhir', e($sel['log_terakhir'] ? tgl($sel['log_terakhir'], 'mid') : '—'), 'Tanggal entri terbaru', 'calendar', 'gold') ?>
    </div>
  </div>

  <!-- Logbook Terbaru -->
  <div class="card">
    <?= card_head('Logbook terbaru', '', 'book') ?>
    <?php if (!$logs): ?>
      <p class="hint">Belum ada logbook diajukan.</p>
    <?php else: ?>
      <table class="tbl">
        <thead><tr><th>Tanggal</th><th>Aktivitas</th><th>Status</th></tr></thead>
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

  <!-- Dokumentasi Google Drive -->
  <div class="card">
    <?= card_head('Dokumentasi Google Drive', 'Tautan bukti kegiatan mahasiswa', 'link') ?>
    <?php if (!$doks): ?>
      <p class="hint">Belum ada tautan dokumentasi Google Drive.</p>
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
            <?php foreach ($doks as $f): ?>
              <?php
                $url      = $f['link_drive'] ?? '';
                $validUrl = !empty($url) && filter_var($url, FILTER_VALIDATE_URL);
              ?>
              <tr>
                <td><?= e(tgl($f['tanggal_kegiatan'], 'short')) ?></td>
                <td><strong><?= e($f['judul']) ?></strong></td>
                <td><?= badge($f['status_verifikasi']) ?></td>
                <td class="act">
                  <?php if ($validUrl): ?>
                    <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                      <?= icon('eye', 14) ?> Buka Link
                    </a>
                  <?php else: ?>
                    <span class="sub">Tautan tidak valid</span>
                  <?php endif; ?>

                  <?php if ((int)$f['bisa_verifikasi'] === 1 && $f['status_verifikasi'] === 'Menunggu'): ?>
                    <form class="inline" method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="verifikasi_dok">
                      <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                      <input type="hidden" name="pt" value="<?= $ptId ?>">
                      <button class="lnk" type="submit" <?= !$validUrl ? 'disabled' : '' ?>>Verifikasi</button>
                    </form>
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

  <!-- Daftar Mahasiswa Bimbingan -->
  <div class="card">
    <?= card_head('Ringkasan monitoring', count($rows) . ' mahasiswa', 'activity') ?>
    <?php if (!$rows): ?>
      <div class="empty"><h3>Belum ada mahasiswa bimbingan</h3></div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Logbook disetujui</th>
              <th>Dokumentasi</th>
              <th>Logbook terakhir</th>
              <th>Kondisi</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r):
              $lama = $r['log_terakhir'] ? (int)floor((time() - strtotime($r['log_terakhir'])) / 86400) : null;
              $kond = $r['pt_status'] === 'Belum Mulai'
                ? ['Belum mulai', 'muted']
                : ($lama === null || $lama > 7 ? ['Perlu perhatian', 'bad'] : ['Aktif', 'ok']);
            ?>
              <tr>
                <td>
                  <strong><?= e($r['nama']) ?></strong>
                  <span class="sub"><?= e($r['nama_lokasi']) ?></span>
                </td>
                <td style="min-width:150px">
                  <?= (int)$r['log_ok'] ?>/<?= $targetLog ?>
                  <div class="progress" style="margin-top:5px">
                    <i style="width:<?= min(100, pct((int)$r['log_ok'], $targetLog)) ?>%"></i>
                  </div>
                </td>
                <td><?= (int)$r['dok_n'] ?>/<?= $targetDok ?></td>
                <td><?= $r['log_terakhir'] ? e(tgl($r['log_terakhir'], 'mid')) : '-' ?></td>
                <td><?= badge($kond[0], $kond[1]) ?></td>
                <td class="act"><a class="lnk" href="?pt=<?= (int)$r['pt_id'] ?>">Detail</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

<?php endif; page_end(); ?>
