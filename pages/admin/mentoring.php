<?php
/**
 * Modul Monitoring Mentoring Pimpinan - SICAGUR+ FITK
 * Administrator menugaskan Mentor (pimpinan/pejabat fakultas) ke sekolah mitra (~5 sekolah/mentor)
 * dan memantau pemenuhan target 3x kunjungan mentoring per sekolah.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$per = periode_aktif();
$errors = [];
$action = post('action') ?: get('action');

// Ambil daftar mentor dan sekolah
$mentorList = q_all("SELECT m.id, m.nama, m.jabatan, m.nip, u.email FROM mentor m JOIN users u ON u.id = m.user_id WHERE u.is_active = 1 ORDER BY m.nama ASC");
$sekolahList = q_all("SELECT id, nama_lokasi, wilayah FROM lokasi WHERE status = 'Aktif' ORDER BY nama_lokasi ASC");

// Handle POST actions
if (is_post()) {
  csrf_check();
  $act = post('action');

  if ($act === 'tugaskan_mentor') {
    $mentorId = post_int('mentor_id');
    $lokasiId = post_int('lokasi_id');
    $periodeId = post_int('periode_id') ?: ($per['id'] ?? null);
    $targetRaw = trim((string) ($_POST['target_kunjungan'] ?? ''));
    $target = $targetRaw === '' ? 3 : (ctype_digit($targetRaw) ? (int) $targetRaw : 0);

    if ($mentorId <= 0)
      $errors['mentor_id'] = 'Pilih mentor pimpinan.';
    if ($lokasiId <= 0)
      $errors['lokasi_id'] = 'Pilih sekolah penugasan.';
    if ($target < 1 || $target > 3)
      $errors['target_kunjungan'] = 'Target kunjungan harus antara 1 sampai 3.';
    if ($mentorId > 0 && !q_val("SELECT m.id FROM mentor m JOIN users u ON u.id = m.user_id WHERE m.id = ? AND u.is_active = 1 LIMIT 1", [$mentorId]))
      $errors['mentor_id'] = 'Mentor tidak aktif atau tidak ditemukan.';
    if ($lokasiId > 0 && !q_val("SELECT id FROM lokasi WHERE id = ? AND status = 'Aktif' LIMIT 1", [$lokasiId]))
      $errors['lokasi_id'] = 'Sekolah tidak aktif atau tidak ditemukan.';
    if ($periodeId !== null && !q_val("SELECT id FROM periode WHERE id = ? LIMIT 1", [$periodeId]))
      $errors['periode_id'] = 'Periode penugasan tidak ditemukan.';

    if (empty($errors)) {
      $cek = q_val("SELECT id FROM penugasan_mentor WHERE mentor_id = ? AND lokasi_id = ? AND periode_id <=> ?", [$mentorId, $lokasiId, $periodeId]);
      if ($cek) {
        flash('danger', 'Penugasan mentor ke sekolah ini pada periode tersebut sudah ada.');
      } else {
        q(
          "INSERT INTO penugasan_mentor (mentor_id, lokasi_id, periode_id, target_kunjungan) VALUES (?,?,?,?)",
          [$mentorId, $lokasiId, $periodeId, $target]
        );
        flash('success', 'Penugasan mentor ke sekolah berhasil ditambahkan.');
      }
      redirect('mentoring.php');
    }
  } elseif ($act === 'hapus_penugasan') {
    $pid = post_int('id');
    $hasVisits = $pid > 0 ? (int) q_val("SELECT COUNT(*) FROM kunjungan_mentoring WHERE penugasan_id = ?", [$pid]) : 0;
    if ($pid <= 0) {
      flash('danger', 'Penugasan tidak valid.');
    } elseif ($hasVisits > 0) {
      flash('danger', 'Penugasan tidak dapat dihapus karena sudah memiliki riwayat kunjungan.');
    } else {
      q("DELETE FROM penugasan_mentor WHERE id = ?", [$pid]);
      flash('success', 'Penugasan mentor berhasil dihapus.');
    }
    redirect('mentoring.php');
  }
}

// Rekap Penugasan & Kunjungan Mentoring
$rekap = q_all("SELECT pm.*, m.nama AS mentor_nama, m.jabatan AS mentor_jabatan, l.nama_lokasi, l.wilayah,
                       (SELECT COUNT(*) FROM kunjungan_mentoring km WHERE km.penugasan_id = pm.id AND km.status = 'Selesai') AS realisasi_kunjungan,
                       (SELECT GROUP_CONCAT(CONCAT('Kunjungan ', km2.kunjungan_ke, ': ', km2.tanggal_kunjungan) SEPARATOR '<br>') FROM kunjungan_mentoring km2 WHERE km2.penugasan_id = pm.id) AS detail_kunjungan
                FROM penugasan_mentor pm
                JOIN mentor m ON m.id = pm.mentor_id
                JOIN lokasi l ON l.id = pm.lokasi_id
                ORDER BY m.nama ASC, l.nama_lokasi ASC");

// Riwayat Catatan Kunjungan Mentoring Terbaru
$riwayatKunjungan = q_all("SELECT km.*, m.nama AS mentor_nama, m.jabatan AS mentor_jabatan, l.nama_lokasi
                           FROM kunjungan_mentoring km
                           JOIN mentor m ON m.id = km.mentor_id
                           JOIN lokasi l ON l.id = km.lokasi_id
                           ORDER BY km.tanggal_kunjungan DESC, km.id DESC LIMIT 15");

page_start(['title' => 'Monitoring Mentoring Pimpinan', 'active' => 'mentoring.php', 'desc' => 'Kelola penugasan monitoring pimpinan ke sekolah mitra (target 3x kunjungan) untuk memantau kinerja DPL, mahasiswa, dan guru pamong.']);
?>

<!-- Form Penugasan Mentor ke Sekolah -->
<div class="card" style="margin-bottom: 24px;">
  <?= card_head('Penugasan Mentor ke Sekolah Mitra', 'Kelola akun Mentor dan penugasan monitoring ke sekolah mitra', 'plus', '<a href="master.php?tab=mentor" class="btn btn-primary btn-sm">' . icon('user-plus', 15) . ' Kelola Akun Mentor</a>') ?>
  <div style="padding: 16px 20px;">
    <form method="POST" action="mentoring.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="tugaskan_mentor">

      <div class="grid" style="grid-template-columns: 2fr 2fr 1fr; gap: 14px; margin-bottom: 14px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Pilih Mentor
            (Pimpinan/Pejabat Fakultas) *</label>
          <select name="mentor_id" required
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Pilih Mentor --</option>
            <?php foreach ($mentorList as $m): ?>
              <option value="<?= $m['id'] ?>"><?= e($m['nama']) ?> (<?= e($m['jabatan']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'mentor_id') ?>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Sekolah Mitra Penugasan
            *</label>
          <select name="lokasi_id" required
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Pilih Sekolah Mitra --</option>
            <?php foreach ($sekolahList as $s): ?>
              <option value="<?= $s['id'] ?>"><?= e($s['nama_lokasi']) ?> (<?= e($s['wilayah'] ?: 'Ciayumajakuning') ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'lokasi_id') ?>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Target Kunjungan</label>
          <input type="number" name="target_kunjungan" value="3" min="1" max="3" required
            style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
          <?= field_err($errors, 'target_kunjungan') ?>
        </div>
      </div>

      <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Tugaskan Mentor ke Sekolah</button>
    </form>
  </div>
</div>

<!-- Tabel Rekap Penugasan Mentor -->
<div class="card" style="margin-bottom: 24px;">
  <?= card_head('Rekap Penugasan Mentor & Pemenuhan Target 3x Kunjungan', 'Total ' . count($rekap) . ' penugasan aktif', 'activity') ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Nama Mentor & Jabatan</th>
          <th>Sekolah Mitra</th>
          <th>Wilayah</th>
          <th style="text-align:center;">Target</th>
          <th style="text-align:center;">Realisasi</th>
          <th>Status Kunjungan</th>
          <th style="text-align:right;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rekap)): ?>
          <tr>
            <td colspan="7" class="empty">Belum ada penugasan mentor yang dibuat.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($rekap as $r):
            $persen = (int) $r['target_kunjungan'] > 0 ? round(((int) $r['realisasi_kunjungan'] / (int) $r['target_kunjungan']) * 100) : 0;
            $isComplete = (int) $r['realisasi_kunjungan'] >= (int) $r['target_kunjungan'];
            ?>
            <tr>
              <td>
                <strong style="color:var(--primary);"><?= e($r['mentor_nama']) ?></strong>
                <span class="sub" style="display:block; font-size:0.82rem;"><?= e($r['mentor_jabatan']) ?></span>
              </td>
              <td><strong><?= e($r['nama_lokasi']) ?></strong></td>
              <td><?= e($r['wilayah'] ?: '-') ?></td>
              <td style="text-align:center;"><?= (int) $r['target_kunjungan'] ?>x</td>
              <td style="text-align:center;">
                <span
                  class="badge <?= $isComplete ? 'badge-ok' : ($r['realisasi_kunjungan'] > 0 ? 'badge-info' : 'badge-warn') ?>">
                  <?= (int) $r['realisasi_kunjungan'] ?> / <?= (int) $r['target_kunjungan'] ?>
                </span>
              </td>
              <td>
                <?php if (!empty($r['detail_kunjungan'])): ?>
                  <span style="font-size:0.83rem; line-height:1.4;"><?= $r['detail_kunjungan'] ?></span>
                <?php else: ?>
                  <span class="sub">Belum ada kunjungan</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;">
                <form method="POST" action="mentoring.php" onsubmit="return confirm('Hapus penugasan mentor ini?');"
                  style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="hapus_penugasan">
                  <input type="hidden" name="id" value="<?= $r['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Riwayat Catatan Kunjungan Mentoring Lapangan -->
<div class="card">
  <?= card_head('Catatan Hasil Kunjungan Mentoring Terbaru', 'Evaluasi pimpinan terhadap kinerja DPL, mahasiswa, dan guru pamong', 'clipboard') ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Tanggal & Kunjungan</th>
          <th>Mentor</th>
          <th>Sekolah</th>
          <th>Catatan Hasil Mentoring</th>
          <th>Bukti Dokumentasi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($riwayatKunjungan)): ?>
          <tr>
            <td colspan="5" class="empty">Belum ada catatan kunjungan mentoring yang dilaporkan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($riwayatKunjungan as $k): ?>
            <tr>
              <td>
                <strong><?= e(tgl($k['tanggal_kunjungan'], 'short')) ?></strong>
                <span class="badge badge-info" style="display:inline-block; margin-top:3px;">Kunjungan
                  ke-<?= (int) $k['kunjungan_ke'] ?></span>
              </td>
              <td>
                <strong><?= e($k['mentor_nama']) ?></strong>
                <span class="sub" style="display:block; font-size:0.82rem;"><?= e($k['mentor_jabatan']) ?></span>
              </td>
              <td><strong><?= e($k['nama_lokasi']) ?></strong></td>
              <td>
                <p style="margin:0; font-size:0.88rem; line-height:1.45;"><?= nl2br(e($k['catatan_mentoring'])) ?></p>
              </td>
              <td>
                <?php if (!empty($k['link_drive'])): ?>
                  <a href="<?= e($k['link_drive']) ?>" target="_blank" rel="noopener noreferrer"
                    class="btn btn-outline btn-sm"><?= icon('link', 13) ?> Buka Google Drive</a>
                <?php elseif (!empty($k['dokumentasi_file'])): ?>
                  <a href="../../<?= e($k['dokumentasi_file']) ?>" target="_blank" rel="noopener noreferrer"
                    class="badge badge-ok"><?= icon('image', 13) ?> Bukti Lama</a>
                <?php else: ?>
                  <span class="sub">Belum ada</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end(); ?>