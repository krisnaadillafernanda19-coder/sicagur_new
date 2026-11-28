<?php
/** Dashboard Mitra: data khusus sekolah akun Mitra. */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MITRA);

$sekolah = profil_mitra();
$lokasiId = (int) ($sekolah['id'] ?? 0);

$mahasiswa = $lokasiId ? q_all("
    SELECT
        pt.id AS pt_id,
        u.nama,
        m.nim,
        m.program_studi,
        pt.status,
        pt.status_kelulusan,
        pt.is_published,
        pt.nilai_akhir
    FROM penempatan pt
    JOIN mahasiswa m ON m.id = pt.mahasiswa_id
    JOIN users u ON u.id = m.user_id
    WHERE pt.lokasi_id = ?
      AND pt.status <> 'Dibatalkan'
    ORDER BY u.nama
", [$lokasiId]) : [];

$total = count($mahasiswa);

$aktif = count(array_filter(
    $mahasiswa,
    fn($m) => $m['status'] === 'Berlangsung'
));

$selesai = count(array_filter(
    $mahasiswa,
    fn($m) => $m['status'] === 'Selesai'
));

$terbit = count(array_filter(
    $mahasiswa,
    fn($m) => (int) $m['is_published'] === 1
));

$pamong = $lokasiId
    ? (int) q_val("
        SELECT COUNT(DISTINCT pt.pamong_id)
        FROM penempatan pt
        WHERE pt.lokasi_id = ?
          AND pt.pamong_id IS NOT NULL
          AND pt.status <> 'Dibatalkan'
    ", [$lokasiId])
    : 0;

$per = periode_aktif();

page_start([
    'title' => 'Dashboard Mitra',
    'h1' => 'Dashboard Mitra',
    'active' => 'index.php',
    'desc' => 'Ringkasan kegiatan PLP dan perkembangan peserta di sekolah Anda.',
    'badge' => $per
        ? '<span class="badge badge-warn">Periode aktif · ' . e($per['nama']) . '</span>'
        : ''
]);
?>

<div class="stats s4">
    <?= stat_card(
        'Mahasiswa PLP',
        (string) $total,
        'Peserta ditempatkan di sekolah ini',
        'users'
    ) ?>

    <?= stat_card(
        'Sedang berlangsung',
        (string) $aktif,
        'Mahasiswa aktif berkegiatan',
        'activity',
        'blue'
    ) ?>

    <?= stat_card(
        'Guru Pamong',
        (string) $pamong,
        'Pembimbing yang ditugaskan',
        'user'
    ) ?>

    <?= stat_card(
        'Hasil dipublikasikan',
        (string) $terbit,
        'Dari ' . $total . ' mahasiswa',
        'star',
        'gold'
    ) ?>
</div>

<div class="grid g2">
    <div class="card">
        <?= card_head(
            'Informasi sekolah',
            'Identitas lokasi PLP',
            'pin',
            '<a class="btn btn-outline btn-sm" href="profil.php">Profil sekolah</a>'
        ) ?>

        <dl class="kv">
            <dt>Nama sekolah</dt>
            <dd><?= e($sekolah['nama_lokasi'] ?? 'Belum ditautkan') ?></dd>

            <dt>Wilayah</dt>
            <dd><?= e($sekolah['wilayah'] ?? '-') ?></dd>

            <dt>Alamat</dt>
            <dd><?= e($sekolah['alamat'] ?? '-') ?></dd>
        </dl>
    </div>

    <div class="card">
        <?= card_head(
            'Ringkasan pelaksanaan',
            'Status penempatan dan monitoring',
            'checks'
        ) ?>

        <div class="queue">
            <div class="q">
                <b><?= $aktif ?></b>
                <span>Mahasiswa sedang melaksanakan PLP</span>
                <a class="badge badge-info" href="monitoring.php">
                    Monitor
                </a>
            </div>

            <div class="q">
                <b><?= $selesai ?></b>
                <span>Mahasiswa menyelesaikan penempatan</span>
                <a class="badge badge-info" href="mahasiswa.php">
                    Lihat
                </a>
            </div>

            <div class="q">
                <b><?= max(0, $total - $terbit) ?></b>
                <span>Hasil penilaian belum dipublikasikan</span>
                <a class="badge badge-info" href="nilai.php">
                    Status nilai
                </a>
            </div>
        </div>
    </div>
</div>

<div class="card" style="margin-top:18px">
    <?= card_head(
        'Mahasiswa ditempatkan',
        $total . ' mahasiswa',
        'users',
        '<a class="btn btn-outline btn-sm" href="mahasiswa.php">Lihat semua</a>'
    ) ?>

    <?php if (!$mahasiswa): ?>

        <div class="empty">
            <h3>Belum ada mahasiswa PLP</h3>
            <p>
                Data mahasiswa muncul setelah Administrator
                menempatkan peserta di sekolah ini.
            </p>
        </div>

    <?php else: ?>

        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Nama mahasiswa</th>
                        <th>NIM</th>
                        <th>Program studi</th>
                        <th>Status kegiatan</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach (array_slice($mahasiswa, 0, 6) as $m): ?>
                        <tr>
                            <td><strong><?= e($m['nama']) ?></strong></td>
                            <td><?= e($m['nim']) ?></td>
                            <td><?= e($m['program_studi']) ?></td>
                            <td><?= badge($m['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>

<?php page_end(); ?>