<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MITRA);
$sekolah = profil_mitra();
$lokasiId = (int)($sekolah['id'] ?? 0);
$mahasiswa = $lokasiId ? q_all("SELECT pt.id AS pt_id, u.nama, m.nim, m.program_studi, pt.status, pt.status_kelulusan, pt.is_published, pt.nilai_akhir FROM penempatan pt JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id WHERE pt.lokasi_id=? AND pt.status <> 'Dibatalkan' ORDER BY u.nama", [$lokasiId]) : [];
$log = $lokasiId ? q_all("SELECT u.nama, b.tanggal,b.kegiatan,b.status_validasi FROM logbook b JOIN penempatan pt ON pt.id=b.penempatan_id JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id WHERE pt.lokasi_id=? AND b.status_validasi <> 'Draf' ORDER BY b.tanggal DESC LIMIT 100",[$lokasiId]) : [];
page_start(['title'=>'Monitoring PLP', 'active'=>'monitoring.php', 'desc'=>'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Logbook mahasiswa', count($log).' entri terbaru', 'book') ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Mahasiswa</th><th>Tanggal</th><th>Kegiatan</th><th>Status</th></tr></thead><tbody><?php foreach($log as $l): ?><tr><td><?= e($l['nama']) ?></td><td><?= e($l['tanggal']) ?></td><td><?= e($l['kegiatan']) ?></td><td><?= badge($l['status_validasi']) ?></td></tr><?php endforeach ?></tbody></table></div></div>
<?php page_end();
