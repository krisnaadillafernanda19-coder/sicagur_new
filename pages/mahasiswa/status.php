<?php
/** Status Pendaftaran/Logbook — ringkasan tahapan & tindak lanjut */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('status.php');
$per = periode_aktif();
$pd = pendaftaran_aktif((int)$m['id']);
$pt = mhs_penempatan((int)$m['id']);
$rs = $pd ? berkas_ringkasan((int)$pd['id']) : null;
$lg = $pt ? logbook_ringkasan((int)$pt['id']) : null;
$pilihan = $pd ? (int)q_val("SELECT COUNT(*) FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND status <> 'Dibatalkan'", [$pd['id']]) : 0;

$step = fn($done, $now = false) => $done ? '' : ($now ? 'now' : 'todo');
$steps = [
    ['Pendaftaran', $pd ? 'Status: ' . $pd['status'] . ' (' . tgl($pd['tanggal_daftar'], 'mid') . ')' : 'Belum mendaftar', $pd && $pd['status'] !== 'Draf', !$pd || $pd['status'] === 'Draf'],
    ['Pengajuan lokasi', $pt ? 'Lokasi ditetapkan' : ($pilihan ? $pilihan . ' pilihan diajukan' : 'Belum memilih lokasi'), $pilihan > 0 || $pt, $pd && !$pilihan && !$pt],
    ['Berkas & verifikasi', $rs ? $rs['valid'] . ' dari ' . $rs['wajib'] . ' berkas valid' : 'Belum ada berkas', $rs && $rs['lengkap'], $pd && $rs && !$rs['lengkap']],
    ['Penempatan', $pt ? $pt['nama_lokasi'] . ' · DPL ' . ($pt['dpl_nama'] ?? '-') : 'Menunggu plotting Admin', (bool)$pt, $rs && $rs['lengkap'] && !$pt],
    ['Pelaksanaan & logbook', $lg ? $lg['disetujui'] . ' logbook disetujui' : 'Belum dimulai', $pt && $pt['status'] === 'Selesai', (bool)$pt && $pt['status'] !== 'Selesai'],
    ['Nilai & sertifikat', $pt ? 'Status: ' . $pt['status_kelulusan'] : 'Belum tersedia', $pt && $pt['status_kelulusan'] !== 'Belum Final', $pt && $pt['status'] === 'Selesai'],
];
$perhatian = [];
if ($pd) foreach (berkas_map((int)$pd['id']) as $b) if (in_array($b['status_verifikasi'], ['Perlu Revisi', 'Ditolak'], true)) $perhatian[] = [$b['jenis_berkas'] . ' ' . strtolower($b['status_verifikasi']), $b['catatan_verifikasi'] ?: 'Unggah ulang berkas.', 'berkas.php', 'Buka Berkas'];
if ($rs && $rs['belum']) $perhatian[] = [$rs['belum'] . ' berkas wajib belum diunggah', 'Lengkapi agar pendaftaran dapat diverifikasi.', 'berkas.php', 'Unggah'];
if ($pt) foreach (q_all("SELECT tanggal, catatan_dpl FROM logbook WHERE penempatan_id = ? AND status_validasi IN ('Perlu Revisi','Ditolak') ORDER BY tanggal DESC LIMIT 5", [$pt['id']]) as $l) $perhatian[] = ['Logbook ' . tgl($l['tanggal'], 'mid') . ' perlu revisi', $l['catatan_dpl'] ?: 'Perbaiki sesuai catatan pembimbing.', 'logbook.php', 'Buka Logbook'];
if ($lg && $lg['draf']) $perhatian[] = [$lg['draf'] . ' logbook masih draf', 'Ajukan agar dapat divalidasi DPL.', 'logbook.php', 'Buka Logbook'];
$bimb = $pt ? q_all("SELECT * FROM bimbingan WHERE penempatan_id = ? ORDER BY tanggal DESC, waktu DESC LIMIT 8", [$pt['id']]) : [];

page_start(['title' => 'Status Pendaftaran/Logbook', 'active' => 'status.php', 'desc' => 'Pantau tahapan proses dan tindak lanjut yang masih perlu diselesaikan.']);
?>
<div class="grid g2">
  <div class="card">
    <?= card_head('Tahapan proses', $per ? $per['nama'] : '', 'route') ?>
    <ul class="timeline"><?php foreach ($steps as [$t, $sub, $done, $now]): ?><li class="<?= $step($done, $now) ?>"><i></i><b><?= e($t) ?></b><small><?= e($sub) ?></small></li><?php endforeach; ?></ul>
  </div>
  <div class="card">
    <?= card_head('Perlu perhatian', 'Tindak lanjut yang belum selesai', 'alert') ?>
    <?php if (!$perhatian): ?><div class="empty" style="padding:20px"><?= icon('check-circle', 28) ?><p>Tidak ada tindak lanjut. Semua berjalan baik.</p></div><?php endif; ?>
    <?php foreach ($perhatian as [$t, $d, $href, $lbl]): ?>
      <div class="berkas-item"><div class="bi-main"><b><?= e($t) ?></b><small><?= e($d) ?></small></div><a class="btn btn-outline btn-sm" href="<?= e($href) ?>"><?= e($lbl) ?></a></div>
    <?php endforeach; ?>
  </div>
</div>
<?php if ($pt): ?>
<div class="card">
  <?= card_head('Riwayat bimbingan', 'Dicatat oleh DPL / Guru Pamong', 'message') ?>
  <?php if (!$bimb): ?><div class="empty" style="padding:16px"><p>Belum ada catatan bimbingan.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tanggal</th><th>Pembimbing</th><th>Topik</th><th>Hasil</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($bimb as $b): ?><tr><td><?= e(tgl($b['tanggal'], 'mid')) ?><?= $b['waktu'] ? '<span class="sub">' . e(substr($b['waktu'], 0, 5)) . ' WIB</span>' : '' ?></td><td><?= e($b['jenis_pembimbing']) ?></td><td><?= e($b['topik']) ?></td><td><?= e($b['hasil_bimbingan'] ?? '-') ?></td><td><?= badge($b['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php endif; ?>
<?php page_end();
