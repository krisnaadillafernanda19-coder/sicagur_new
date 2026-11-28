<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MITRA);
$sekolah = profil_mitra();
$lokasiId = (int)($sekolah['id'] ?? 0);
$mahasiswa = $lokasiId ? q_all("SELECT pt.id AS pt_id, u.nama, m.nim, m.program_studi, pt.status, CASE WHEN pt.is_published = 1 THEN pt.status_kelulusan ELSE NULL END AS status_kelulusan, pt.is_published, CASE WHEN pt.is_published = 1 THEN pt.nilai_akhir ELSE NULL END AS nilai_akhir FROM penempatan pt JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id WHERE pt.lokasi_id=? AND pt.status <> 'Dibatalkan' ORDER BY u.nama", [$lokasiId]) : [];

page_start(['title'=>'Status Penilaian', 'active'=>'nilai.php', 'desc'=>'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Status penilaian mahasiswa',count($mahasiswa).' mahasiswa','award') ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Mahasiswa</th><th>Status Penilaian</th><th>Nilai diumumkan</th></tr></thead><tbody><?php foreach($mahasiswa as $m): ?><tr><td><?= e($m['nama']) ?></td><td><?= !empty($m['is_published']) ? e($m['status_kelulusan'] ?: 'Belum ditetapkan') : 'Belum dipublikasikan' ?></td><td><?= !empty($m['is_published']) ? e(nilai_fmt($m['nilai_akhir'])) : 'Belum dipublikasikan' ?></td></tr><?php endforeach ?></tbody></table></div></div>
<?php page_end();
