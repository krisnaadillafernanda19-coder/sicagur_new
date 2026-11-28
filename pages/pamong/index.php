<?php
/** Dashboard Guru Pamong */
require_once __DIR__ . '/../../includes/bootstrap.php';
$p = pamong_guard('index.php');
$id = (int)$p['id'];
$mhs = mahasiswa_bimbingan('pamong_id', $id);
$belum = (int)q_val("SELECT COUNT(*) FROM penempatan pt WHERE pt.pamong_id = ? AND pt.status <> 'Dibatalkan' AND NOT EXISTS (SELECT 1 FROM penilaian pn WHERE pn.penempatan_id = pt.id AND pn.jenis_penilai = 'Guru Pamong' AND pn.status = 'Final')", [$id]);
$sudah = count($mhs) - $belum;
$aktif = count(array_filter($mhs, fn($r) => $r['pt_status'] === 'Berlangsung'));
$catatan = (int)q_val("SELECT COUNT(*) FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE pt.pamong_id = ? AND b.jenis_pembimbing = 'Guru Pamong'", [$id]);
$per = periode_aktif();
page_start(['title' => 'Dashboard', 'h1' => 'Dashboard Guru Pamong', 'active' => 'index.php', 'desc' => 'Pantau mahasiswa di sekolah Anda dan berikan penilaian.',
    'badge' => $per ? '<span class="badge badge-warn">Periode aktif · ' . e($per['nama']) . '</span>' : '']);
?>
<div class="stats s4">
  <?= stat_card('Mahasiswa', (string)count($mhs), $aktif . ' sedang berlangsung', 'users') ?>
  <?= stat_card('Sudah dinilai (final)', (string)$sudah, 'Penilaian Guru Pamong', 'check-circle', 'blue') ?>
  <?= stat_card('Belum dinilai', (string)$belum, 'Menunggu penilaian Anda', 'star', 'gold') ?>
  <?= stat_card('Catatan monitoring', (string)$catatan, 'Catatan kegiatan lapangan', 'activity') ?>
</div>
<div class="card"><?= card_head('Mahasiswa di bawah bimbingan Anda', count($mhs) . ' mahasiswa', 'users', '<a class="btn btn-outline btn-sm" href="mahasiswa.php">Lihat semua</a>') ?>
  <?php if (!$mhs): ?><div class="empty"><h3>Belum ada mahasiswa</h3><p>Mahasiswa akan muncul setelah Administrator menetapkan Anda sebagai Guru Pamong.</p></div><?php else: ?>
  <table class="tbl"><thead><tr><th>Mahasiswa</th><th>Lokasi</th><th>Logbook</th><th>Status</th></tr></thead><tbody><?php foreach (array_slice($mhs, 0, 6) as $r): ?><tr><td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['nim']) ?></span></td><td><?= e($r['nama_lokasi']) ?></td><td><?= (int)$r['log_ok'] ?> disetujui</td><td><?= badge($r['pt_status']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
<?php page_end();
