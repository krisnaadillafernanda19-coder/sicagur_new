<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MENTOR);
$profil = profil_mentor();
$mentorId = (int) ($profil['id'] ?? 0);
$penugasan = $mentorId ? q_all("SELECT pm.*, l.nama_lokasi, l.alamat, l.wilayah, (SELECT COUNT(*) FROM kunjungan_mentoring km WHERE km.penugasan_id=pm.id AND km.status='Selesai') AS realisasi FROM penugasan_mentor pm JOIN lokasi l ON l.id=pm.lokasi_id WHERE pm.mentor_id=? ORDER BY l.nama_lokasi", [$mentorId]) : [];
$riwayat = $mentorId ? q_all("SELECT k.*,l.nama_lokasi FROM kunjungan_mentoring k JOIN lokasi l ON l.id=k.lokasi_id JOIN penugasan_mentor p ON p.id=k.penugasan_id WHERE p.mentor_id=? ORDER BY k.tanggal_kunjungan DESC", [$mentorId]) : [];
page_start(['title' => 'Riwayat Mentoring', 'active' => 'riwayat.php', 'desc' => 'Data sesuai penugasan akun Anda.']);
?>
<div class="card"><?= card_head('Riwayat kunjungan', count($riwayat) . ' kunjungan', 'activity') ?>
    <div class="tbl-wrap">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Sekolah</th>
                    <th>Tanggal</th>
                    <th>Ke</th>
                    <th>Catatan</th>
                    <th>Dokumentasi</th>
                </tr>
            </thead>
            <tbody><?php foreach ($riwayat as $r): ?>
                    <tr>
                        <td><?= e($r['nama_lokasi']) ?></td>
                        <td><?= e($r['tanggal_kunjungan']) ?></td>
                        <td><?= (int) $r['kunjungan_ke'] ?></td>
                        <td><?= nl2br(e($r['catatan_mentoring'])) ?></td>
                        <td><?php if (!empty($r['link_drive'])): ?><a class="btn btn-outline btn-sm"
                                    href="<?= e($r['link_drive']) ?>" target="_blank" rel="noopener noreferrer">Buka Google
                                    Drive</a><?php else: ?><span class="sub">Belum ada</span><?php endif; ?></td>
                    </tr><?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_end();
