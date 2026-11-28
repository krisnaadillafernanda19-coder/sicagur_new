<?php
/** Upload Berkas — unggah/ganti 6 berkas wajib, lihat status verifikasi */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('berkas.php');
$pd = pendaftaran_aktif((int)$m['id']);
$pt = $pd ? q_one("SELECT id FROM penempatan WHERE pendaftaran_id = ? AND status <> 'Dibatalkan'", [$pd['id']]) : null;

if (is_post()) {
    csrf_check();
    if (!$pd) { flash('danger', 'Lakukan pendaftaran terlebih dahulu.'); redirect('berkas.php'); }
    if ($pt) { flash('danger', 'Berkas tidak dapat diubah setelah penempatan PLP ditetapkan.'); redirect('berkas.php'); }
    $jenis = post('jenis');
    if (!isset(BERKAS_WAJIB[$jenis])) { flash('danger', 'Jenis berkas tidak valid.'); redirect('berkas.php'); }
    $ex = q_one("SELECT * FROM berkas WHERE pendaftaran_id = ? AND jenis_berkas = ?", [$pd['id'], $jenis]);
    if ($ex && $ex['status_verifikasi'] === 'Valid') { flash('danger', 'Berkas yang sudah valid tidak dapat diganti.'); redirect('berkas.php'); }
    $res = save_upload($_FILES['berkas'] ?? [], 'berkas', BERKAS_WAJIB[$jenis], 'b' . (int)$pd['id']);
    if (!$res['ok']) { flash('danger', $jenis . ': ' . $res['error']); redirect('berkas.php'); }
    if ($ex) {
        q("UPDATE berkas SET nama_berkas=?, nama_file=?, path_file=?, ukuran_file=?, status_verifikasi='Menunggu', catatan_verifikasi=NULL, diverifikasi_oleh=NULL, tanggal_verifikasi=NULL, tanggal_upload=NOW() WHERE id=?",
          [$jenis, $res['nama_file'], $res['path_file'], $res['ukuran'], $ex['id']]);
        delete_upload($ex['path_file']);
    } else {
        q("INSERT INTO berkas (pendaftaran_id, nama_berkas, jenis_berkas, nama_file, path_file, ukuran_file, status_verifikasi) VALUES (?,?,?,?,?,?, 'Menunggu')",
          [$pd['id'], $jenis, $jenis, $res['nama_file'], $res['path_file'], $res['ukuran']]);
    }
    sync_status_pendaftaran((int)$pd['id']);
    flash('success', $jenis . ' berhasil diunggah dan menunggu verifikasi Admin.');
    redirect('berkas.php');
}
$map = $pd ? berkas_map((int)$pd['id']) : [];
$rs = $pd ? berkas_ringkasan((int)$pd['id']) : null;
page_start(['title' => 'Upload Berkas', 'active' => 'berkas.php', 'desc' => 'Unggah seluruh berkas wajib agar pendaftaran dapat diverifikasi.']);
?>

<?= pendaftaran_nav_tabs('berkas.php') ?>

<?php if (!$pd): ?><div class="alert alert-warning"><?= icon('alert', 18) ?><div>Anda belum mendaftar. <a href="pendaftaran.php"><b>Buka halaman Pendaftaran</b></a> terlebih dahulu.</div></div><?php endif; ?>
<?php if ($rs): ?><div class="stats">
  <?= stat_card('Terunggah', $rs['diunggah'] . ' dari ' . $rs['wajib'], pct($rs['diunggah'], $rs['wajib']) . '% terunggah', 'upload') ?>
  <?= stat_card('Valid', (string)$rs['valid'], 'Terverifikasi Admin', 'check-circle', 'blue') ?>
  <?= stat_card('Perlu tindakan', (string)$rs['perlu'], 'Belum diunggah / perlu revisi', 'alert', 'gold') ?></div><?php endif; ?>
<div class="card">
  <?= card_head('Berkas wajib', count(BERKAS_WAJIB) . ' dokumen · format & ukuran sesuai petunjuk tiap dokumen', 'file') ?>
  <?php foreach (BERKAS_WAJIB as $jenis => $rule): $b = $map[$jenis] ?? null; $st = $b['status_verifikasi'] ?? 'Belum diunggah'; $bisa = $pd && !$pt && $st !== 'Valid'; ?>
    <div class="berkas-item">
      <div class="bi-main"><b><?= e($jenis) ?></b>
        <small><?= $b ? e($b['nama_file']) . ' · ' . e(bytes_fmt($b['ukuran_file'] ? (int)$b['ukuran_file'] : null)) : e($rule['hint']) ?></small>
        <?php if ($b && $b['catatan_verifikasi']): ?><small style="display:block;color:var(--bad)">Catatan Admin: <?= e($b['catatan_verifikasi']) ?></small><?php endif; ?></div>
      <?= badge($st) ?>
      <?php if ($b): ?><a class="lnk" target="_blank" rel="noopener" href="../file.php?t=berkas&id=<?= (int)$b['id'] ?>">Lihat</a><?php endif; ?>
      <?php if ($bisa): ?>
        <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center"><?= csrf_field() ?><input type="hidden" name="jenis" value="<?= e($jenis) ?>">
          <input type="file" name="berkas" required accept=".<?= e(implode(',.', $rule['ext'])) ?>" style="max-width:210px;font-size:12px"><button class="btn btn-outline btn-sm" type="submit"><?= $b ? 'Ganti' : 'Unggah' ?></button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php page_end();
