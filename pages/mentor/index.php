
<?php
/** Dashboard Mentor: data berdasarkan sekolah penugasan. */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MENTOR);

$profil = profil_mentor();
$mentorId = (int)($profil['id'] ?? 0);

$penugasan = $mentorId ? q_all("
    SELECT
        pm.*,
        l.nama_lokasi,
        l.wilayah,
        l.alamat,
        (
            SELECT COUNT(*)
            FROM kunjungan_mentoring km
            WHERE km.penugasan_id = pm.id
              AND km.status = 'Selesai'
        ) AS realisasi,
        (
            SELECT COUNT(*)
            FROM penempatan pt
            WHERE pt.lokasi_id = pm.lokasi_id
              AND pt.status <> 'Dibatalkan'
        ) AS mahasiswa_count
    FROM penugasan_mentor pm
    JOIN lokasi l ON l.id = pm.lokasi_id
    WHERE pm.mentor_id = ?
    ORDER BY l.nama_lokasi
", [$mentorId]) : [];

$totalSekolah = count($penugasan);
$totalSelesai = array_sum(array_column($penugasan, 'realisasi'));
$totalTarget = array_sum(array_column($penugasan, 'target_kunjungan'));
$totalMahasiswa = array_sum(array_column($penugasan, 'mahasiswa_count'));

$belumTuntas = count(array_filter(
    $penugasan,
    fn($p) => (int)$p['realisasi'] < (int)$p['target_kunjungan']
));

$per = periode_aktif();

page_start([
    'title' => 'Dashboard Mentor',
    'h1' => 'Dashboard Mentor',
    'active' => 'index.php',
    'desc' => 'Ringkasan penugasan, kegiatan kunjungan dan progres monitoring sekolah.',
    'badge' => $per
        ? '<span class="badge badge-warn">Periode aktif · '.e($per['nama']).'</span>'
        : ''
]);
?>

<div class="stats s4">
    <?= stat_card(
        'Sekolah penugasan',
        (string)$totalSekolah,
        'Sekolah dalam tanggung jawab Anda',
        'pin'
    ) ?>

    <?= stat_card(
        'Kunjungan selesai',
        (string)$totalSelesai,
        'Dari '.$totalTarget.' target kunjungan',
        'check-circle',
        'blue'
    ) ?>

    <?= stat_card(
        'Perlu ditindaklanjuti',
        (string)$belumTuntas,
        'Sekolah dengan target belum tercapai',
        'calendar',
        'gold'
    ) ?>

    <?= stat_card(
        'Mahasiswa di sekolah',
        (string)$totalMahasiswa,
        'Akumulasi penempatan pada sekolah tugas',
        'users'
    ) ?>
</div>

<div class="grid g2">
    <div class="card">
        <?= card_head(
            'Prioritas mentoring',
            'Tindak lanjut sekolah yang belum memenuhi target',
            'checks'
        ) ?>

        <div class="queue">
            <div class="q">
                <b><?= $belumTuntas ?></b>
                <span>Sekolah perlu kunjungan lanjutan</span>
                <a class="badge badge-info" href="sekolah.php">
                    Lihat sekolah
                </a>
            </div>

            <div class="q">
                <b><?= max(0, $totalTarget - $totalSelesai) ?></b>
                <span>Target kunjungan tersisa</span>
                <a class="badge badge-info" href="riwayat.php">
                    Rekap
                </a>
            </div>
        </div>
    </div>

    <div class="card">
        <?= card_head(
            'Alur monitoring',
            'Aktivitas utama Mentor FITK',
            'activity'
        ) ?>

        <div class="queue">
            <div class="q">
                <b>1</b>
                <span>Periksa sekolah penugasan</span>
                <a class="badge badge-info" href="sekolah.php">Buka</a>
            </div>

            <div class="q">
                <b>2</b>
                <span>Catat kunjungan dan hasil monitoring</span>
                <a class="badge badge-info" href="kunjungan.php">Catat</a>
            </div>

            <div class="q">
                <b>3</b>
                <span>Tinjau riwayat dan rekap kunjungan</span>
                <a class="badge badge-info" href="riwayat.php">Tinjau</a>
            </div>
        </div>
    </div>
</div>

<div class="card" style="margin-top:18px">
    <?= card_head(
        'Progres sekolah penugasan',
        $totalSekolah.' sekolah',
        'pin',
        '<a class="btn btn-outline btn-sm" href="sekolah.php">Lihat semua</a>'
    ) ?>

    <?php if (!$penugasan): ?>

        <div class="empty">
            <h3>Belum ada sekolah penugasan</h3>
            <p>
                Administrator perlu menugaskan sekolah ke akun Mentor Anda.
                Setelah itu progres monitoring akan muncul di sini.
            </p>
        </div>

    <?php else: ?>

        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Sekolah</th>
                        <th>Wilayah</th>
                        <th>Mahasiswa</th>
                        <th>Kunjungan selesai</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach (array_slice($penugasan, 0, 6) as $r): ?>
                        <tr>
                            <td><strong><?= e($r['nama_lokasi']) ?></strong></td>
                            <td><?= e($r['wilayah'] ?: '-') ?></td>
                            <td><?= (int)$r['mahasiswa_count'] ?></td>
                            <td>
                                <?= (int)$r['realisasi'] ?>
                                /
                                <?= (int)$r['target_kunjungan'] ?>
                            </td>
                            <td>
                                <?= badge(
                                    (int)$r['realisasi'] >= (int)$r['target_kunjungan']
                                        ? 'Selesai'
                                        : 'Berlangsung'
                                ) ?>
                            </td>
                            <td>
                                <a class="lnk"
                                   href="kunjungan.php?penugasan=<?= (int)$r['id'] ?>">
                                    Kelola kunjungan
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>

<?php page_end(); ?>
