<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MENTOR);
$profil = profil_mentor();
$mentorId = (int)($profil['id'] ?? 0);
$penugasan = $mentorId ? q_all("SELECT pm.*, l.nama_lokasi, l.alamat, l.wilayah, (SELECT COUNT(*) FROM kunjungan_mentoring km WHERE km.penugasan_id=pm.id AND km.status='Selesai') AS realisasi FROM penugasan_mentor pm JOIN lokasi l ON l.id=pm.lokasi_id WHERE pm.mentor_id=? ORDER BY l.nama_lokasi", [$mentorId]) : [];

page_start(['title'=>'Sekolah Penugasan', 'active'=>'sekolah.php', 'desc'=>'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Sekolah penugasan', count($penugasan).' sekolah', 'pin') ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Sekolah</th><th>Wilayah</th><th>Kunjungan selesai</th><th>Aksi</th></tr></thead><tbody><?php foreach ($penugasan as $row): ?><tr><td><?= e($row['nama_lokasi']) ?></td><td><?= e($row['wilayah'] ?: '-') ?></td><td><?= (int)$row['realisasi'] ?> / <?= (int)$row['target_kunjungan'] ?></td><td><a class="lnk" href="kunjungan.php?penugasan=<?= (int)$row['id'] ?>">Kelola kunjungan</a></td></tr><?php endforeach; ?><?php if (!$penugasan): ?><tr><td colspan="4">Belum ada sekolah yang ditugaskan oleh Administrator.</td></tr><?php endif; ?></tbody></table></div></div>
<?php page_end();
