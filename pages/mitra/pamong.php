<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MITRA);
$sekolah = profil_mitra();
$lokasiId = (int)($sekolah['id'] ?? 0);
$mahasiswa = $lokasiId ? q_all("SELECT pt.id AS pt_id, u.nama, m.nim, m.program_studi, pt.status, pt.status_kelulusan, pt.is_published, pt.nilai_akhir FROM penempatan pt JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id WHERE pt.lokasi_id=? AND pt.status <> 'Dibatalkan' ORDER BY u.nama", [$lokasiId]) : [];
$guru = $lokasiId ? q_all("SELECT DISTINCT u.nama, u.email, p.jabatan FROM penempatan pt JOIN pamong p ON p.id=pt.pamong_id JOIN users u ON u.id=p.user_id WHERE pt.lokasi_id=? ORDER BY u.nama",[$lokasiId]) : [];
page_start(['title'=>'Guru Pamong', 'active'=>'pamong.php', 'desc'=>'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Guru Pamong di sekolah',count($guru).' guru','users') ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nama</th><th>Email</th><th>Jabatan</th></tr></thead><tbody><?php foreach($guru as $g): ?><tr><td><?= e($g['nama']) ?></td><td><?= e($g['email']) ?></td><td><?= e($g['jabatan'] ?: '-') ?></td></tr><?php endforeach ?></tbody></table></div></div>
<?php page_end();
