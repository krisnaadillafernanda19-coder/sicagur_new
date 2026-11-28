<?php
/** Detail rekap nilai satu mahasiswa */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/rekap_query.php';
guard(ROLE_ADMIN);

$id = get_int('id');
if (is_post()) {
    csrf_check();
    if (post('action') === 'hitung') { hitung_ulang_rekap(post_int('id')); flash('success', 'Rekap nilai dihitung ulang.'); }
    redirect('rekap_detail.php?id=' . post_int('id'));
}
$r = q_one(rekap_base_sql() . ' AND pt.id = ?', [$id]);
if (!$r) { flash('danger', 'Data rekap tidak ditemukan.'); redirect('rekap.php'); }
$detail = [];
foreach (['DPL', 'Guru Pamong'] as $j) {
    $pn = q_one("SELECT * FROM penilaian WHERE penempatan_id = ? AND jenis_penilai = ?", [$id, $j]);
    $detail[$j] = ['row' => $pn, 'komp' => $pn ? q_all("SELECT * FROM penilaian_detail WHERE penilaian_id = ? ORDER BY id", [$pn['id']]) : []];
}
page_start(['title' => 'Detail Rekap Nilai', 'active' => 'rekap.php', 'h1' => $r['nama'], 'desc' => $r['nim'] . ' · ' . $r['program_studi'] . ' · ' . $r['nama_lokasi'],
    'actions' => '<a class="btn btn-outline" href="rekap.php">Kembali</a>']);
?>
<div class="stats">
  <?= stat_card('Nilai DPL', e(nilai_fmt($r['nilai_dpl'])), $r['dpl_nama'] ?? 'DPL belum ditetapkan', 'star', 'green') ?>
  <?= stat_card('Nilai Guru Pamong', e(nilai_fmt($r['nilai_pamong'])), $r['pamong_nama'] ?? 'Guru Pamong belum ditetapkan', 'star', 'blue') ?>
  <?= stat_card('Nilai akhir', e(nilai_fmt($r['nilai_akhir'])), 'Status: ' . $r['status_kelulusan'], 'award', 'gold') ?>
</div>
<div class="grid g2">
<?php foreach ($detail as $j => $dt): ?>
  <div class="card">
    <?= card_head('Penilaian ' . $j, $dt['row'] ? 'Status: ' . $dt['row']['status'] . ' · ' . tgl($dt['row']['tanggal_penilaian'], 'mid') : 'Belum dinilai', 'star') ?>
    <?php if (!$dt['row']): ?><div class="empty" style="padding:16px"><p>Penilai belum mengisi rubrik.</p></div>
    <?php else: ?>
      <table class="tbl"><thead><tr><th>Komponen</th><th>Bobot</th><th>Nilai</th></tr></thead><tbody>
        <?php foreach ($dt['komp'] as $k): ?><tr><td><?= e($k['komponen']) ?></td><td><?= e(nilai_fmt($k['bobot'], 0)) ?>%</td><td><?= e(nilai_fmt($k['nilai'])) ?></td></tr><?php endforeach; ?>
        <tr><td><strong>Total</strong></td><td></td><td><strong><?= e(nilai_fmt($dt['row']['nilai'])) ?> (<?= e($dt['row']['predikat']) ?>)</strong></td></tr></tbody></table>
      <?php if ($dt['row']['catatan']): ?><p class="hint" style="margin-top:10px">Catatan: <?= e($dt['row']['catatan']) ?></p><?php endif; ?>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="hitung"><input type="hidden" name="id" value="<?= (int)$id ?>">
  <button class="btn btn-outline" type="submit"><?= icon('activity', 16) ?> Hitung ulang rekap</button></form>
<?php page_end();
