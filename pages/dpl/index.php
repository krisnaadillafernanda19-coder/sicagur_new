<?php
/** Dashboard DPL */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('index.php');
$id = (int) $d['id'];
$mhs = mahasiswa_bimbingan('dpl_id', $id);
$wait = (int) q_val("SELECT COUNT(*) FROM logbook lg JOIN penempatan pt ON pt.id = lg.penempatan_id WHERE pt.dpl_id = ? AND lg.status_validasi = 'Menunggu'", [$id]);
$dokWait = (int) q_val("SELECT COUNT(*) FROM dokumentasi dk JOIN logbook lg ON lg.id = dk.logbook_id JOIN penempatan pt ON pt.id = lg.penempatan_id WHERE pt.dpl_id = ? AND dk.status_verifikasi = 'Menunggu'", [$id]);
$jadwal = (int) q_val("SELECT COUNT(*) FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE pt.dpl_id = ? AND b.status = 'Terjadwal' AND b.tanggal >= CURDATE()", [$id]);
$belumNilai = (int) q_val("SELECT COUNT(*) FROM penempatan pt WHERE pt.dpl_id = ? AND pt.status <> 'Dibatalkan' AND NOT EXISTS (SELECT 1 FROM penilaian pn WHERE pn.penempatan_id = pt.id AND pn.jenis_penilai = 'DPL' AND pn.status = 'Final')", [$id]);
$next = q_all("SELECT b.*, u.nama FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE pt.dpl_id = ? AND b.status = 'Terjadwal' AND b.tanggal >= CURDATE() ORDER BY b.tanggal, b.waktu LIMIT 4", [$id]);
$per = periode_aktif();
page_start([
  'title' => 'Dashboard',
  'h1' => 'Dashboard DPL',
  'active' => 'index.php',
  'desc' => 'Pantau mahasiswa bimbingan, validasi logbook, bimbingan, dan penilaian.',
  'badge' => $per ? '<span class="badge badge-warn">Periode aktif · ' . e($per['nama']) . '</span>' : ''
]);
?>
<div class="stats s4">
  <?= stat_card('Mahasiswa bimbingan', (string) count($mhs), 'Ditempatkan di bawah bimbingan Anda', 'users') ?>
  <?= stat_card('Logbook menunggu', (string) $wait, 'Perlu divalidasi', 'book', 'gold') ?>
  <?= stat_card('Bimbingan terjadwal', (string) $jadwal, 'Sesi mendatang', 'message', 'blue') ?>
  <?= stat_card('Penilaian belum final', (string) $belumNilai, 'Mahasiswa belum Anda nilai', 'star', 'gold') ?>
</div>
<div class="grid g2">
  <div class="card"><?= card_head('Antrean kerja', 'Prioritas hari ini', 'checks') ?>
    <div class="queue">
      <div class="q"><b><?= $wait ?></b><span>Logbook menunggu validasi</span><a class="badge badge-info"
          href="logbook.php?status=Menunggu">Validasi</a></div>
      <div class="q"><b><?= $dokWait ?></b><span>Dokumentasi menunggu verifikasi</span><a class="badge badge-info"
          href="monitoring.php">Monitoring</a></div>
      <div class="q"><b><?= $belumNilai ?></b><span>Mahasiswa belum dinilai</span><a class="badge badge-info"
          href="penilaian.php">Nilai</a></div>
    </div>
  </div>
  <div class="card"><?= card_head('Bimbingan mendatang', '', 'calendar') ?>
    <?php if (!$next): ?>
      <div class="empty" style="padding:20px">
        <p>Tidak ada sesi terjadwal. <a href="bimbingan.php">Jadwalkan bimbingan</a>.</p>
      </div><?php else: ?>
      <table class="tbl">
        <thead>
          <tr>
            <th>Mahasiswa</th>
            <th>Waktu</th>
            <th>Topik</th>
          </tr>
        </thead>
        <tbody><?php foreach ($next as $n): ?>
            <tr>
              <td><strong><?= e($n['nama']) ?></strong></td>
              <td>
                <?= e(tgl($n['tanggal'], 'mid')) ?>    <?= $n['waktu'] ? '<span class="sub">' . e(substr($n['waktu'], 0, 5)) . ' WIB</span>' : '' ?>
              </td>
              <td><?= e(mb_strimwidth($n['topik'], 0, 40, '…')) ?></td>
            </tr><?php endforeach; ?>
        </tbody>
      </table><?php endif; ?>
  </div>
</div>
<?php page_end();
