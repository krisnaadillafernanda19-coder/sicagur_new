<?php
/** Daftar Mahasiswa Bimbingan */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('mahasiswa.php');
$q = get('q');
$rows = mahasiswa_bimbingan('dpl_id', (int)$d['id'], $q);
$per = periode_aktif(); $target = (int)($per['target_hari_logbook'] ?? 36);
page_start(['title' => 'Daftar Mahasiswa Bimbingan', 'active' => 'mahasiswa.php', 'desc' => 'Mahasiswa yang ditempatkan di bawah bimbingan Anda.']);
?>
<form class="toolbar" method="get"><div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari NIM atau nama"></div><button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button></form>
<div class="card"><?= card_head('Mahasiswa bimbingan', count($rows) . ' mahasiswa', 'users') ?>
  <?php if (!$rows): ?><div class="empty"><?= icon('users', 30) ?><h3>Belum ada mahasiswa</h3><p>Mahasiswa akan muncul setelah Administrator menetapkan Anda sebagai DPL pada menu Plotting.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Mahasiswa</th><th>Lokasi</th><th>Guru Pamong</th><th>Logbook</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['nim']) ?> · <?= e($r['program_studi']) ?></span></td><td><?= e($r['nama_lokasi']) ?></td><td><?= e($r['pamong_nama'] ?? '-') ?></td>
      <td><?= (int)$r['log_ok'] ?>/<?= $target ?><span class="sub"><?= (int)$r['log_wait'] ?> menunggu</span></td><td><?= badge($r['pt_status']) ?></td>
      <td class="act"><a class="lnk" href="monitoring.php?pt=<?= (int)$r['pt_id'] ?>">Monitoring</a><a class="lnk" href="bimbingan.php?pt=<?= (int)$r['pt_id'] ?>">Bimbingan</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php page_end();
