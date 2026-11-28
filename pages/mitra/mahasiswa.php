<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MITRA);
$sekolah = profil_mitra();
$lokasiId = (int)($sekolah['id'] ?? 0);
$mahasiswa = $lokasiId ? q_all("SELECT pt.id AS pt_id, u.nama, m.nim, m.program_studi, pt.status, pt.status_kelulusan, pt.is_published, pt.nilai_akhir FROM penempatan pt JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id WHERE pt.lokasi_id=? AND pt.status <> 'Dibatalkan' ORDER BY u.nama", [$lokasiId]) : [];

page_start(['title'=>'Mahasiswa PLP', 'active'=>'mahasiswa.php', 'desc'=>'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Mahasiswa PLP', count($mahasiswa).' mahasiswa', 'users') ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nama</th><th>NIM</th><th>Prodi</th><th>Status</th></tr></thead><tbody><?php foreach($mahasiswa as $m): ?><tr><td><?= e($m['nama']) ?></td><td><?= e($m['nim']) ?></td><td><?= e($m['program_studi']) ?></td><td><?= badge($m['status']) ?></td></tr><?php endforeach ?><?php if (!$mahasiswa): ?><tr><td colspan="4">Belum ada mahasiswa ditempatkan pada sekolah ini.</td></tr><?php endif ?></tbody></table></div></div>
<?php page_end();
