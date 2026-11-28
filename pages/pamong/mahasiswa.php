<?php
/** Data Mahasiswa (Guru Pamong) */
require_once __DIR__ . '/../../includes/bootstrap.php';
$p = pamong_guard('mahasiswa.php');
$q = get('q');
$rows = mahasiswa_bimbingan('pamong_id', (int)$p['id'], $q);
page_start(['title' => 'Data Mahasiswa', 'active' => 'mahasiswa.php', 'desc' => 'Mahasiswa yang ditempatkan di lokasi Anda.']);
?>
<form class="toolbar" method="get"><div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari NIM atau nama"></div><button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button></form>
<div class="card"><?= card_head('Data mahasiswa', count($rows) . ' mahasiswa', 'users') ?>
  <?php if (!$rows): ?><div class="empty"><h3>Belum ada mahasiswa</h3></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Mahasiswa</th><th>Program studi</th><th>DPL</th><th>Periode kegiatan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['nim']) ?><?= $r['no_hp'] ? ' · ' . e($r['no_hp']) : '' ?></span></td><td><?= e($r['program_studi']) ?></td><td><?= e($r['dpl_nama'] ?? '-') ?></td><td><?= e(tgl($r['tanggal_mulai'], 'mid')) ?> – <?= e(tgl($r['tanggal_selesai'], 'mid')) ?></td><td><?= badge($r['pt_status']) ?></td>
      <td class="act"><a class="lnk" href="monitoring.php?pt=<?= (int)$r['pt_id'] ?>">Monitoring</a><a class="lnk" href="penilaian.php?pt=<?= (int)$r['pt_id'] ?>">Nilai</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php page_end();
