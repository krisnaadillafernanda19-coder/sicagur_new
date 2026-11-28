<?php
/**
 * Pemeriksaan Laporan Akhir PLP — Portal DPL
 * DPL memeriksa, menyetujui, atau meminta revisi laporan individu & kelompok mahasiswa bimbingannya.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('laporan.php');
$dplId   = (int)$d['id'];
$user    = getCurrentUser();
$errors  = [];

// ─── Handle POST ────────────────────────────────────────────────
if (is_post()) {
    csrf_check();
    $act = post('action');
    $lapId = post_int('laporan_id');

    // Verifikasi kepemilikan: laporan ini milik mahasiswa yang dibimbing DPL ini?
    $lap = q_one(
        "SELECT lp.*, m.program_studi, u.nama AS mhs_nama, m.nim,
                (SELECT pt.dpl_id FROM penempatan pt WHERE pt.mahasiswa_id = lp.mahasiswa_id AND pt.status <> 'Dibatalkan' ORDER BY pt.id DESC LIMIT 1) AS mhs_dpl_id
         FROM laporan_plp lp
         JOIN mahasiswa m ON m.id = lp.mahasiswa_id
         JOIN users u ON u.id = m.user_id
         WHERE lp.id = ?",
        [$lapId]
    );

    if (!$lap || (int)$lap['mhs_dpl_id'] !== $dplId) {
        flash('danger', 'Laporan tidak ditemukan atau bukan bagian dari mahasiswa bimbingan Anda.');
        redirect('laporan.php');
    }
    if ($lap['status_pemeriksaan'] === 'Disetujui') {
        flash('danger', 'Laporan ini sudah disetujui dan tidak dapat diubah.');
        redirect('laporan.php');
    }

    $catatan = trim(post('catatan_revisi'));

    if ($act === 'setujui') {
        q("UPDATE laporan_plp SET status_pemeriksaan = 'Disetujui', diperiksa_oleh = ?, tanggal_pemeriksaan = CURDATE(), catatan_revisi = ? WHERE id = ?",
          [$user['id'], $catatan !== '' ? $catatan : null, $lapId]);
        flash('success', 'Laporan ' . ($lap['jenis_laporan'] === 'Kelompok' ? 'kelompok' : 'individu') . ' ' . $lap['mhs_nama'] . ' berhasil disetujui.');
        redirect('laporan.php');
    } elseif ($act === 'revisi') {
        if (empty($catatan)) {
            $errors['catatan_revisi'] = 'Catatan revisi wajib diisi saat meminta perbaikan laporan.';
        } else {
            q("UPDATE laporan_plp SET status_pemeriksaan = 'Perlu Revisi', diperiksa_oleh = ?, tanggal_pemeriksaan = CURDATE(), catatan_revisi = ? WHERE id = ?",
              [$user['id'], $catatan, $lapId]);
            flash('success', 'Permintaan revisi laporan berhasil dikirim ke mahasiswa.');
            redirect('laporan.php');
        }
        $_GET['id'] = (string)$lapId;
    }
}

// ─── Data ────────────────────────────────────────────────────────
$tab = get('tab', 'individu');
if (!in_array($tab, ['individu', 'kelompok'], true)) $tab = 'individu';

$reviewId = get_int('id');

// Subquery: hanya laporan milik mahasiswa yang dibimbing DPL ini (penempatan aktif)
$mhsBimbinganIds = array_column(
    q_all("SELECT pt.mahasiswa_id FROM penempatan pt WHERE pt.dpl_id = ? AND pt.status <> 'Dibatalkan'", [$dplId]),
    'mahasiswa_id'
);

$daftarLaporan = [];
$reviewRow     = null;

if (!empty($mhsBimbinganIds)) {
    $inSql = implode(',', array_fill(0, count($mhsBimbinganIds), '?'));

    if ($tab === 'individu') {
        $daftarLaporan = q_all(
            "SELECT lp.*, u.nama AS mhs_nama, m.nim, m.program_studi, l.nama_lokasi
             FROM laporan_plp lp
             JOIN mahasiswa m ON m.id = lp.mahasiswa_id
             JOIN users u ON u.id = m.user_id
             LEFT JOIN penempatan pt ON pt.mahasiswa_id = lp.mahasiswa_id AND pt.dpl_id = ? AND pt.status <> 'Dibatalkan'
             LEFT JOIN lokasi l ON l.id = pt.lokasi_id
             WHERE lp.jenis_laporan = 'Individu' AND lp.mahasiswa_id IN ({$inSql})
             ORDER BY lp.mahasiswa_id, lp.id DESC",
            array_merge([$dplId], $mhsBimbinganIds)
        );

        // Ambil terbaru per mahasiswa
        $seenMhs = [];
        $terbaru = [];
        foreach ($daftarLaporan as $lp) {
            if (!in_array($lp['mahasiswa_id'], $seenMhs, true)) {
                $seenMhs[] = $lp['mahasiswa_id'];
                $terbaru[] = $lp;
            }
        }
        $daftarLaporan = $terbaru;
    } else {
        // Laporan kelompok — cari kelompok yang dipegang DPL ini
        $kelompokIds = array_column(
            q_all("SELECT id FROM kelompok_plp WHERE dpl_id = ?", [$dplId]),
            'id'
        );
        if (!empty($kelompokIds)) {
            $inKel = implode(',', array_fill(0, count($kelompokIds), '?'));
            $daftarLaporan = q_all(
                "SELECT lp.*, u.nama AS mhs_nama, m.nim AS uploader_nim, kp.nama_kelompok, kp.nomor_kelompok, l.nama_lokasi
                 FROM laporan_plp lp
                 JOIN mahasiswa m ON m.id = lp.mahasiswa_id
                 JOIN users u ON u.id = m.user_id
                 JOIN kelompok_plp kp ON kp.id = lp.kelompok_id
                 LEFT JOIN lokasi l ON l.id = kp.lokasi_id
                 WHERE lp.jenis_laporan = 'Kelompok' AND lp.kelompok_id IN ({$inKel})
                 ORDER BY lp.kelompok_id, lp.id DESC",
                $kelompokIds
            );
            // Terbaru per kelompok
            $seenKel = [];
            $terbaru = [];
            foreach ($daftarLaporan as $lp) {
                if (!in_array($lp['kelompok_id'], $seenKel, true)) {
                    $seenKel[] = $lp['kelompok_id'];
                    $terbaru[] = $lp;
                }
            }
            $daftarLaporan = $terbaru;
        }
    }

    // Review detail jika ada ?id=
    if ($reviewId > 0) {
        $reviewRow = q_one(
            "SELECT lp.*, u.nama AS mhs_nama, m.nim, m.program_studi,
                    kp.nama_kelompok, kp.nomor_kelompok, l.nama_lokasi
             FROM laporan_plp lp
             JOIN mahasiswa m ON m.id = lp.mahasiswa_id
             JOIN users u ON u.id = m.user_id
             LEFT JOIN kelompok_plp kp ON kp.id = lp.kelompok_id
             LEFT JOIN penempatan pt ON pt.mahasiswa_id = lp.mahasiswa_id AND pt.dpl_id = ? AND pt.status <> 'Dibatalkan'
             LEFT JOIN lokasi l ON l.id = pt.lokasi_id
             WHERE lp.id = ? AND lp.mahasiswa_id IN ({$inSql})",
            array_merge([$dplId, $reviewId], $mhsBimbinganIds)
        );
    }
}

$jumlahMenunggu = array_reduce($daftarLaporan, fn($c, $r) => $c + ($r['status_pemeriksaan'] === 'Menunggu' ? 1 : 0), 0);

page_start([
    'title'  => 'Pemeriksaan Laporan Akhir PLP',
    'active' => 'laporan.php',
    'desc'   => 'Periksa, setujui, atau minta revisi laporan akhir individu dan laporan kelompok mahasiswa bimbingan Anda.',
]);
?>

<?php if ($jumlahMenunggu > 0): ?>
<div class="alert alert-info">
  <?= icon('alert', 18) ?>
  <div>Ada <strong><?= $jumlahMenunggu ?> laporan</strong> yang menunggu pemeriksaan Anda.</div>
</div>
<?php endif; ?>

<div class="tabs" style="margin-bottom:20px">
  <a class="<?= $tab === 'individu' ? 'active' : '' ?>" href="laporan.php?tab=individu"><?= icon('user', 16) ?> Laporan Individu</a>
  <a class="<?= $tab === 'kelompok' ? 'active' : '' ?>" href="laporan.php?tab=kelompok"><?= icon('users', 16) ?> Laporan Kelompok</a>
</div>

<?php if ($reviewRow): ?>
<!-- ─── Panel Pemeriksaan Laporan ─────────────────────────────── -->
<div class="card" style="margin-bottom:24px; border-left: 4px solid var(--primary);">
  <?= card_head(
      ($reviewRow['jenis_laporan'] === 'Kelompok' ? 'Laporan Kelompok: ' . $reviewRow['nama_kelompok'] : 'Laporan Individu: ' . $reviewRow['mhs_nama']),
      ($reviewRow['jenis_laporan'] === 'Kelompok' ? $reviewRow['nomor_kelompok'] . ' · ' . ($reviewRow['nama_lokasi'] ?? '-') : $reviewRow['nim'] . ' · ' . $reviewRow['program_studi']),
      'file',
      '<a href="laporan.php?tab=' . e($tab) . '" class="btn btn-sm btn-outline">Tutup</a>'
  ) ?>
  <div style="padding:16px 20px;">
    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px,1fr)); gap:12px; margin-bottom:16px;">
      <div><small style="color:var(--muted)">Judul Laporan</small><br><strong><?= e($reviewRow['judul']) ?></strong></div>
      <div><small style="color:var(--muted)">Tanggal Pengumpulan</small><br><strong><?= e(tgl($reviewRow['tanggal_pengumpulan'], 'mid')) ?></strong></div>
      <div><small style="color:var(--muted)">Ukuran Berkas</small><br><strong><?= ukuran_fmt((int)$reviewRow['ukuran_file']) ?></strong></div>
      <div><small style="color:var(--muted)">Status Pemeriksaan</small><br><?= badge($reviewRow['status_pemeriksaan']) ?></div>
    </div>

    <?php if (!empty($reviewRow['catatan_revisi'])): ?>
    <div class="callout" style="margin-bottom:16px; border-left-color: <?= $reviewRow['status_pemeriksaan'] === 'Perlu Revisi' ? 'var(--danger)' : 'var(--primary)' ?>;">
      <?= icon('alert', 18) ?>
      <div><b>Catatan Revisi / Komentar Sebelumnya:</b><br><?= nl2br(e($reviewRow['catatan_revisi'])) ?></div>
    </div>
    <?php endif; ?>

    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px;">
      <a href="../file.php?t=laporan&id=<?= (int)$reviewRow['id'] ?>&dl=1"
         class="btn btn-primary" target="_blank" rel="noopener">
        <?= icon('download', 16) ?> Unduh Berkas Laporan (<?= strtoupper(pathinfo($reviewRow['file_laporan'], PATHINFO_EXTENSION)) ?>)
      </a>
      <a href="../file.php?t=laporan&id=<?= (int)$reviewRow['id'] ?>"
         class="btn btn-outline" target="_blank" rel="noopener">
        <?= icon('eye', 16) ?> Pratinjau Online
      </a>
    </div>

    <?php if ($reviewRow['status_pemeriksaan'] !== 'Disetujui'): ?>
    <form method="POST" action="laporan.php?tab=<?= e($tab) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="laporan_id" value="<?= (int)$reviewRow['id'] ?>">
      <div style="margin-bottom:14px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">
          Catatan Evaluasi / Permintaan Revisi
          <span style="font-weight:400; color:var(--muted);">(wajib diisi jika meminta revisi)</span>
        </label>
        <textarea name="catatan_revisi" rows="3"
                  placeholder="Tuliskan catatan khusus, bagian yang perlu diperbaiki, atau komentar penilaian Anda..."
                  style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;"><?= e(post('catatan_revisi', $reviewRow['catatan_revisi'] ?? '')) ?></textarea>
        <?= field_err($errors, 'catatan_revisi') ?>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" name="action" value="setujui" class="btn btn-primary"
                onclick="return confirm('Setujui laporan ini? Mahasiswa tidak perlu mengunggah ulang.')">
          <?= icon('check-circle', 16) ?> Setujui Laporan
        </button>
        <button type="submit" name="action" value="revisi" class="btn btn-outline"
                style="border-color: var(--danger); color: var(--danger);">
          <?= icon('edit', 16) ?> Minta Perbaikan
        </button>
      </div>
    </form>
    <?php else: ?>
    <div class="alert alert-success">
      <?= icon('check-circle', 18) ?>
      <div>Laporan ini telah <strong>disetujui</strong> dan tidak dapat diubah lagi.</div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- ─── Daftar Laporan ─────────────────────────────────────────── -->
<div class="card">
  <?= card_head(
      $tab === 'individu' ? 'Laporan Individu Mahasiswa Bimbingan' : 'Laporan Kelompok PLP',
      'Total ' . count($daftarLaporan) . ' laporan',
      'file'
  ) ?>

  <?php if (empty($mhsBimbinganIds)): ?>
    <div class="empty">
      <?= icon('users', 30) ?>
      <h3>Belum ada mahasiswa bimbingan</h3>
      <p>Anda belum memiliki mahasiswa yang ditempatkan. Data akan muncul setelah Administrator melakukan plotting.</p>
    </div>
  <?php elseif (empty($daftarLaporan)): ?>
    <div class="empty">
      <?= icon('file', 30) ?>
      <h3>Belum ada laporan <?= $tab === 'individu' ? 'individu' : 'kelompok' ?></h3>
      <p>Mahasiswa bimbingan Anda belum mengunggah laporan <?= $tab === 'individu' ? 'individu' : 'kelompok' ?> PLP.</p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <?php if ($tab === 'kelompok'): ?>
              <th>Kelompok</th>
            <?php else: ?>
              <th>Mahasiswa</th>
            <?php endif; ?>
            <th>Judul Laporan</th>
            <th>Dikumpulkan</th>
            <th>Ukuran</th>
            <th style="text-align:center;">Status</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftarLaporan as $lp): ?>
          <tr<?= (int)$lp['id'] === $reviewId ? ' style="background:var(--soft)"' : '' ?>>
            <td>
              <?php if ($tab === 'kelompok'): ?>
                <strong><?= e($lp['nomor_kelompok']) ?> · <?= e($lp['nama_kelompok']) ?></strong>
                <span class="sub"><?= e($lp['nama_lokasi'] ?? '-') ?></span>
              <?php else: ?>
                <strong style="color:var(--primary);"><?= e($lp['mhs_nama']) ?></strong>
                <span class="sub"><?= e($lp['nim']) ?> · <?= e($lp['program_studi']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e(mb_strimwidth($lp['judul'], 0, 80, '…')) ?></td>
            <td><?= e(tgl($lp['tanggal_pengumpulan'], 'mid')) ?></td>
            <td><?= ukuran_fmt((int)$lp['ukuran_file']) ?></td>
            <td style="text-align:center;">
              <?php
                $st = $lp['status_pemeriksaan'];
                $variant = $st === 'Disetujui' ? 'ok' : ($st === 'Perlu Revisi' ? 'bad' : 'warn');
              ?>
              <?= badge($st, $variant) ?>
            </td>
            <td style="text-align:right;">
              <div style="display:inline-flex; gap:6px;">
                <a href="laporan.php?tab=<?= e($tab) ?>&id=<?= (int)$lp['id'] ?>" class="btn btn-sm btn-outline">
                  <?= $lp['status_pemeriksaan'] === 'Menunggu' ? 'Periksa' : 'Lihat' ?>
                </a>
                <a href="../file.php?t=laporan&id=<?= (int)$lp['id'] ?>&dl=1"
                   class="btn btn-sm btn-outline" target="_blank" rel="noopener"
                   title="Unduh berkas laporan">
                  <?= icon('download', 14) ?>
                </a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php page_end();
