<?php
/** Sertifikat siap cetak (A4 landscape). Admin: semua status; Mahasiswa: miliknya & sudah Terbit. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/rekap_query.php';
requireLogin('../index.php');
$role = getCurrentRole(); $uid = (int)getCurrentUser()['id'];
$id = get_int('id');
$r = q_one(rekap_base_sql() . ' AND pt.id = ?', [$id]);
$s = $r ? q_one("SELECT * FROM sertifikat WHERE penempatan_id = ?", [$id]) : null;
$owner = $r ? (int)q_val("SELECT m.user_id FROM penempatan pt JOIN mahasiswa m ON m.id = pt.mahasiswa_id WHERE pt.id = ?", [$id]) : 0;
$ok = $r && $s && (($role === ROLE_ADMIN) || ($role === ROLE_MAHASISWA && $owner === $uid && $s['status'] === 'Terbit'));
if (!$ok) { http_response_code(404); echo 'Sertifikat tidak tersedia.'; exit; }
$pt = q_one("SELECT tanggal_mulai, tanggal_selesai FROM penempatan WHERE id = ?", [$id]);
[$pred, $predLabel] = predikat_nilai((float)$r['nilai_akhir']);
$draft = $s['status'] !== 'Terbit';
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Sertifikat <?= e($s['nomor_sertifikat']) ?></title>
<style>
@page{size:A4 landscape;margin:0}
body{margin:0;background:#e9ecea;font-family:Georgia,'Times New Roman',serif;color:#1c2b26}
.sheet{width:297mm;height:210mm;margin:10px auto;background:#fff;position:relative;box-sizing:border-box;padding:16mm 22mm;border:10px double #0b5d44;text-align:center}
.sheet:before{content:"";position:absolute;inset:6px;border:1px solid #d2a23b;pointer-events:none}
img{height:26mm}h1{font-size:34pt;letter-spacing:6px;margin:6mm 0 2mm;color:#0b5d44;font-weight:400}
.sub{font-size:12pt;color:#555}.nama{font-size:30pt;margin:6mm 0 2mm;border-bottom:1px solid #d2a23b;display:inline-block;padding:0 14mm 2mm}
p{font-size:13pt;line-height:1.6;margin:3mm 0}.no{font-size:11pt;color:#555;margin-top:2mm}
.ttd{position:absolute;bottom:14mm;right:30mm;font-size:11pt;width:70mm}.ttd i{display:block;height:20mm}
.wm{position:absolute;inset:0;display:grid;place-items:center;font-size:110pt;color:rgba(192,57,43,.12);transform:rotate(-20deg);font-family:Arial;pointer-events:none}
.bar{text-align:center;padding:8px}@media print{body{background:#fff}.sheet{margin:0}.bar{display:none}}
</style></head><body>
<div class="bar"><button onclick="window.print()">Cetak</button></div>
<div class="sheet">
<?php if ($draft): ?><div class="wm">DRAFT</div><?php endif; ?>
<img src="../assets/images/logo-uinssc.png" alt="UINSSC">
<h1>SERTIFIKAT</h1><div class="sub">Nomor: <?= e($s['nomor_sertifikat']) ?></div>
<p style="margin-top:8mm">Diberikan kepada</p>
<div class="nama"><?= e($r['nama']) ?></div>
<p>NIM <?= e($r['nim']) ?> · <?= e($r['program_studi']) ?></p>
<p>yang telah menyelesaikan <b><?= $r['jenis_program'] === 'Magang' ? 'Magang' : 'Pengenalan Lapangan Persekolahan (PLP)' ?></b> di <b><?= e($r['nama_lokasi']) ?></b><br>
pada <?= e(tgl($pt['tanggal_mulai'])) ?> sampai <?= e(tgl($pt['tanggal_selesai'])) ?><br>
dengan nilai akhir <b><?= e(nilai_fmt($r['nilai_akhir'])) ?> (<?= e($pred) ?> — <?= e($predLabel) ?>)</b>.</p>
<div class="ttd">Cirebon, <?= e(tgl($s['status'] === 'Terbit' ? $s['tanggal_terbit'] : date('Y-m-d'))) ?><br>Lembaga Penjaminan Mutu &amp; Pengembangan Akademik<br><?= e(APP_INSTITUSI) ?><i></i>_______________________</div>
</div></body></html>
