<?php
/**
 * Jadwal Bimbingan Mahasiswa — DPL
 * Mengelola slot ketersediaan waktu, konfirmasi/tolak permintaan booking mahasiswa,
 * jadwal terkonfirmasi, dan pencatatan hasil bimbingan.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('bimbingan.php');
$dplId = (int) $d['id'];
$user = getCurrentUser();
$mhs = mahasiswa_bimbingan('dpl_id', $dplId);
$errors = [];

// Penanganan Form POST
if (is_post()) {
  csrf_check();
  $act = post('action');

  // 1. Tambah Slot Waktu Ketersediaan DPL
  if ($act === 'tambah_slot') {
    $tanggal = post('tanggal');
    $jamMulai = post('jam_mulai');
    $jamSelesai = post('jam_selesai');
    $kuota = post_int('kuota', 1);
    $keterangan = post('keterangan');

    $errors = validate([
      'tanggal' => $tanggal,
      'jam_mulai' => $jamMulai,
      'jam_selesai' => $jamSelesai,
      'kuota' => $kuota,
    ], [
      'tanggal' => ['label' => 'Tanggal bimbingan', 'rules' => 'required|date'],
      'jam_mulai' => ['label' => 'Jam mulai', 'rules' => 'required|time'],
      'jam_selesai' => ['label' => 'Jam selesai', 'rules' => 'required|time'],
      'kuota' => ['label' => 'Kuota mahasiswa', 'rules' => 'required|int|between:1,50'],
    ]);

    if (!$errors) {
      if ($tanggal < date('Y-m-d')) {
        $errors['tanggal'] = 'Tanggal slot tidak boleh di masa lampau.';
      } elseif ($jamSelesai <= $jamMulai) {
        $errors['jam_selesai'] = 'Jam selesai harus lebih akhir dari jam mulai.';
      } else {
        // Pencegahan bentrokan jadwal slot DPL
        $bentrok = q_val("SELECT id FROM dpl_jadwal_slot
                                  WHERE dpl_id = ? AND tanggal = ? AND status <> 'Ditutup'
                                  AND NOT (jam_selesai <= ? OR jam_mulai >= ?)",
          [$dplId, $tanggal, $jamMulai, $jamSelesai]
        );
        if ($bentrok) {
          $errors['jam_mulai'] = 'Sudah ada slot waktu lain yang bertabrakan pada rentang jam ini.';
        }
      }
    }

    if (!$errors) {
      q("INSERT INTO dpl_jadwal_slot (dpl_id, tanggal, jam_mulai, jam_selesai, kuota, keterangan, status)
               VALUES (?, ?, ?, ?, ?, ?, 'Tersedia')",
        [$dplId, $tanggal, $jamMulai, $jamSelesai, $kuota, $keterangan ?: null]
      );
      flash('success', 'Slot waktu bimbingan baru berhasil dibuka dan dapat dipesan oleh mahasiswa.');
      redirect('bimbingan.php?tab=slot');
    }
  }

  // 2. Tutup / Hapus Slot Waktu
  elseif ($act === 'tutup_slot') {
    $slotId = post_int('slot_id');
    q("UPDATE dpl_jadwal_slot SET status = 'Ditutup' WHERE id = ? AND dpl_id = ?", [$slotId, $dplId]);
    flash('success', 'Slot bimbingan ditutup untuk pemesanan baru.');
    redirect('bimbingan.php?tab=slot');
  } elseif ($act === 'buka_slot') {
    $slotId = post_int('slot_id');
    q("UPDATE dpl_jadwal_slot SET status = 'Tersedia' WHERE id = ? AND dpl_id = ?", [$slotId, $dplId]);
    flash('success', 'Slot bimbingan dibuka kembali.');
    redirect('bimbingan.php?tab=slot');
  } elseif ($act === 'hapus_slot') {
    $slotId = post_int('slot_id');
    $terisi = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE slot_id = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$slotId]);
    if ($terisi > 0) {
      flash('danger', 'Slot ini tidak dapat dihapus karena sudah memiliki mahasiswa terdaftar.');
    } else {
      q("DELETE FROM dpl_jadwal_slot WHERE id = ? AND dpl_id = ?", [$slotId, $dplId]);
      flash('success', 'Slot waktu berhasil dihapus.');
    }
    redirect('bimbingan.php?tab=slot');
  }

  // 3. Konfirmasi atau Tolak Permintaan Bimbingan Mahasiswa
  elseif ($act === 'respon_permintaan') {
    $bid = post_int('id');
    $keputusan = post('keputusan'); // 'Disetujui' | 'Ditolak'
    $catatanDpl = post('catatan_dpl');

    $b = q_one("SELECT b.*, pt.dpl_id FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE b.id = ? AND pt.dpl_id = ?", [$bid, $dplId]);
    if (!$b) {
      flash('danger', 'Permintaan bimbingan tidak ditemukan.');
      redirect('bimbingan.php');
    }

    if ($keputusan === 'Disetujui') {
      q(
        "UPDATE bimbingan SET status = 'Disetujui', catatan = ? WHERE id = ?",
        [$catatanDpl ?: $b['catatan'], $bid]
      );
      flash('success', 'Jadwal bimbingan mahasiswa berhasil dikonfirmasi.');
    } elseif ($keputusan === 'Ditolak') {
      if (empty($catatanDpl)) {
        flash('danger', 'Mohon sertakan alasan penolakan agar mahasiswa dapat menyesuaikan.');
        redirect('bimbingan.php');
      }
      $pdo = db();
      $pdo->beginTransaction();
      q("UPDATE bimbingan SET status = 'Ditolak', catatan = ? WHERE id = ?", [$catatanDpl, $bid]);
      if (!empty($b['slot_id'])) {
        // Perbarui status slot kembali ke Tersedia
        $terisi = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE slot_id = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$b['slot_id']]);
        $kuota = (int) q_val("SELECT kuota FROM dpl_jadwal_slot WHERE id = ?", [$b['slot_id']]);
        if ($terisi < $kuota) {
          q("UPDATE dpl_jadwal_slot SET status = 'Tersedia' WHERE id = ?", [$b['slot_id']]);
        }
      }
      $pdo->commit();
      flash('success', 'Permintaan bimbingan ditolak dengan catatan.');
    }
    redirect('bimbingan.php');
  }

  // 4. Selesaikan Sesi Bimbingan & Catat Hasil
  elseif ($act === 'selesai_bimbingan') {
    $bid = post_int('id');
    $hasil = post('hasil_bimbingan');
    $catatan = post('catatan');

    $b = q_one("SELECT b.*, pt.dpl_id FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE b.id = ? AND pt.dpl_id = ?", [$bid, $dplId]);
    if (!$b) {
      flash('danger', 'Data bimbingan tidak ditemukan.');
      redirect('bimbingan.php');
    }
    if (empty($hasil)) {
      flash('danger', 'Hasil / catatan bimbingan wajib diisi.');
      redirect('bimbingan.php?selesai=' . $bid);
    }

    q(
      "UPDATE bimbingan SET status = 'Selesai', hasil_bimbingan = ?, catatan = ? WHERE id = ?",
      [$hasil, $catatan ?: $b['catatan'], $bid]
    );
    flash('success', 'Sesi bimbingan telah ditandai Selesai dan catatan hasil berhasil disimpan.');
    redirect('bimbingan.php?tab=riwayat');
  }
}

// Data Tampilan
$activeTab = get('tab', 'permintaan');

// Query Permintaan Masuk (Menunggu Konfirmasi)
$permintaan = q_all("SELECT b.*, u.nama, m.nim, m.program_studi, l.nama_lokasi, s.keterangan AS slot_ket
                     FROM bimbingan b
                     JOIN penempatan pt ON pt.id = b.penempatan_id
                     JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                     JOIN users u ON u.id = m.user_id
                     JOIN lokasi l ON l.id = pt.lokasi_id
                     LEFT JOIN dpl_jadwal_slot s ON s.id = b.slot_id
                     WHERE pt.dpl_id = ? AND b.status = 'Menunggu Konfirmasi'
                     ORDER BY b.tanggal ASC, b.waktu ASC", [$dplId]);

// Query Jadwal Terkonfirmasi (Disetujui / Terjadwal)
$terkonfirmasi = q_all("SELECT b.*, u.nama, m.nim, m.program_studi, l.nama_lokasi, s.keterangan AS slot_ket
                        FROM bimbingan b
                        JOIN penempatan pt ON pt.id = b.penempatan_id
                        JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                        JOIN users u ON u.id = m.user_id
                        JOIN lokasi l ON l.id = pt.lokasi_id
                        LEFT JOIN dpl_jadwal_slot s ON s.id = b.slot_id
                        WHERE pt.dpl_id = ? AND b.status IN ('Disetujui', 'Terjadwal')
                        ORDER BY b.tanggal ASC, b.waktu ASC", [$dplId]);

// Query Slot Waktu DPL
$slots = q_all("SELECT s.*,
                (SELECT COUNT(*) FROM bimbingan b WHERE b.slot_id = s.id AND b.status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')) AS terisi
                FROM dpl_jadwal_slot s
                WHERE s.dpl_id = ?
                ORDER BY s.tanggal DESC, s.jam_mulai DESC", [$dplId]);

// Query Riwayat Bimbingan (Selesai / Ditolak / Dibatalkan)
$riwayat = q_all("SELECT b.*, u.nama, m.nim, m.program_studi, l.nama_lokasi
                  FROM bimbingan b
                  JOIN penempatan pt ON pt.id = b.penempatan_id
                  JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                  JOIN users u ON u.id = m.user_id
                  JOIN lokasi l ON l.id = pt.lokasi_id
                  WHERE pt.dpl_id = ? AND b.status IN ('Selesai', 'Ditolak', 'Dibatalkan')
                  ORDER BY b.tanggal DESC, b.waktu DESC LIMIT 50", [$dplId]);

$modalSelesaiId = get_int('selesai');
$modalSelesai = $modalSelesaiId ? q_one("SELECT b.*, u.nama, m.nim FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE b.id = ? AND pt.dpl_id = ?", [$modalSelesaiId, $dplId]) : null;

page_start([
  'title' => 'Jadwal Bimbingan Mahasiswa',
  'active' => 'bimbingan.php',
  'desc' => 'Kelola slot ketersediaan waktu bimbingan, konfirmasi jadwal mahasiswa, dan dokumentasikan hasil bimbingan.',
  'actions' => '<a class="btn btn-primary" href="?tab=slot#formSlot">' . icon('plus', 16) . ' Buka Slot Baru</a>'
]);
?>

<!-- Kartu Statistik -->
<div class="stats s4">
  <?= stat_card('Permintaan Masuk', (string) count($permintaan), 'Menunggu konfirmasi Anda', 'clock', count($permintaan) ? 'gold' : 'muted') ?>
  <?= stat_card('Jadwal Terkonfirmasi', (string) count($terkonfirmasi), 'Siap / akan dilaksanakan', 'calendar', 'blue') ?>
  <?= stat_card('Sesi Selesai', (string) q_val("SELECT COUNT(*) FROM bimbingan b JOIN penempatan pt ON pt.id = b.penempatan_id WHERE pt.dpl_id = ? AND b.status = 'Selesai'", [$dplId]), 'Bimbingan terdokumentasi', 'check-circle', 'green') ?>
  <?= stat_card('Slot Waktu Aktif', (string) count(array_filter($slots, fn($s) => $s['tanggal'] >= date('Y-m-d') && $s['status'] !== 'Ditutup')), 'Slot terbuka ke depan', 'activity', 'green') ?>
</div>

<!-- Modal / Form Penyelesaian Sesi -->
<?php if ($modalSelesai): ?>
  <div class="card" style="border:2px solid var(--primary);margin-bottom:20px;background:var(--soft)">
    <?= card_head('Catat Hasil Sesi Bimbingan: ' . $modalSelesai['nama'] . ' (' . $modalSelesai['nim'] . ')', 'Topik: ' . $modalSelesai['topik'], 'edit', '<a class="btn btn-outline btn-sm" href="bimbingan.php">Tutup</a>') ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="selesai_bimbingan">
      <input type="hidden" name="id" value="<?= (int) $modalSelesai['id'] ?>">

      <div class="field">
        <label>Hasil &amp; Arahan Pembimbing Lapangan *</label>
        <textarea class="textarea" name="hasil_bimbingan"
          placeholder="Catat hasil pembahasan, evaluasi modul ajar/kinerja lapangan, atau rekomendasi tindakan..."
          required><?= e($modalSelesai['hasil_bimbingan'] ?? '') ?></textarea>
        <span class="hint">Hasil bimbingan ini dapat dilihat langsung oleh mahasiswa pada portal akademiknya.</span>
      </div>

      <div class="field">
        <label>Catatan / Tindak Lanjut untuk Pertemuan Berikutnya</label>
        <textarea class="textarea" style="min-height:65px" name="catatan"
          placeholder="Catatan tugas revisi atau hal yang harus dipersiapkan mahasiswa..."><?= e($modalSelesai['catatan'] ?? '') ?></textarea>
      </div>

      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan &amp; Tandai Selesai</button>
        <a class="btn btn-outline" href="bimbingan.php">Batal</a>
      </div>
    </form>
  </div>
<?php endif; ?>

<!-- Tab Navigasi Fitur Jadwal Bimbingan -->
<div class="tabs" style="margin-bottom:20px">
  <a href="?tab=permintaan" class="<?= $activeTab === 'permintaan' ? 'active' : '' ?>">
    <?= icon('clock', 15) ?> Permintaan Masuk (<?= count($permintaan) ?>)
  </a>
  <a href="?tab=terkonfirmasi" class="<?= $activeTab === 'terkonfirmasi' ? 'active' : '' ?>">
    <?= icon('calendar', 15) ?> Jadwal Terkonfirmasi (<?= count($terkonfirmasi) ?>)
  </a>
  <a href="?tab=slot" class="<?= $activeTab === 'slot' ? 'active' : '' ?>">
    <?= icon('activity', 15) ?> Kelola Slot Waktu DPL (<?= count($slots) ?>)
  </a>
  <a href="?tab=riwayat" class="<?= $activeTab === 'riwayat' ? 'active' : '' ?>">
    <?= icon('message', 15) ?> Riwayat Selesai (<?= count($riwayat) ?>)
  </a>
</div>

<!-- KONTEN TAB 1: PERMINTAAN MASUK -->
<?php if ($activeTab === 'permintaan'): ?>
  <div class="card">
    <?= card_head('Permintaan Jadwal Bimbingan Mahasiswa', 'Tinjau dan konfirmasi permohonan bimbingan yang diajukan mahasiswa', 'clock') ?>
    <?php if (!$permintaan): ?>
      <div class="empty">
        <?= icon('check-circle', 36) ?>
        <h3>Tidak Ada Permintaan Menunggu</h3>
        <p>Semua permohonan jadwal bimbingan mahasiswa telah diproses atau belum ada pengajuan baru.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Jadwal Diajukan</th>
              <th>Topik &amp; Keterangan</th>
              <th>Aksi Keputusan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($permintaan as $p): ?>
              <tr>
                <td>
                  <strong><?= e($p['nama']) ?></strong>
                  <span class="sub"><?= e($p['nim']) ?> · <?= e($p['program_studi']) ?></span>
                  <span class="hint">Lokasi: <?= e($p['nama_lokasi']) ?></span>
                </td>
                <td>
                  <strong><?= e(hari_tgl($p['tanggal'])) ?></strong>
                  <span
                    class="sub"><?= e(substr($p['waktu'], 0, 5)) ?><?= !empty($p['jam_selesai']) ? ' – ' . e(substr($p['jam_selesai'], 0, 5)) : '' ?>
                    WIB</span>
                  <?php if (!empty($p['slot_ket'])): ?><span class="hint"><?= e($p['slot_ket']) ?></span><?php endif; ?>
                </td>
                <td>
                  <b><?= e($p['topik']) ?></b>
                  <?php if (!empty($p['catatan'])): ?>
                    <span class="sub">Catatan Mhs: <?= e($p['catatan']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="act">
                  <!-- Form Konfirmasi -->
                  <form method="post" class="inline" style="margin-right:6px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="respon_permintaan">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="keputusan" value="Disetujui">
                    <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 14) ?> Setujui</button>
                  </form>
                  <!-- Form Tolak -->
                  <button type="button" class="btn btn-danger btn-sm"
                    onclick="var el = document.getElementById('tolak_<?= (int) $p['id'] ?>'); el.style.display = (el.style.display==='none'?'block':'none');">
                    Tolak
                  </button>
                  <div id="tolak_<?= (int) $p['id'] ?>"
                    style="display:none;margin-top:8px;padding:10px;background:var(--bad-bg);border-radius:8px">
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="respon_permintaan">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="keputusan" value="Ditolak">
                      <label style="font-size:11.5px;color:var(--bad);display:block;margin-bottom:4px">Alasan
                        penolakan:</label>
                      <input class="input" name="catatan_dpl"
                        placeholder="Misal: Bentrok jadwal rapat prodi, mohon pilih slot lain..." required
                        style="margin-bottom:6px;font-size:12px">
                      <button class="btn btn-danger btn-sm" type="submit">Kirim Penolakan</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- KONTEN TAB 2: JADWAL TERKONFIRMASI -->
<?php elseif ($activeTab === 'terkonfirmasi'): ?>
  <div class="card">
    <?= card_head('Jadwal Bimbingan Terkonfirmasi', 'Daftar sesi bimbingan yang telah disetujui dan siap dilaksanakan', 'calendar') ?>
    <?php if (!$terkonfirmasi): ?>
      <div class="empty">
        <?= icon('calendar', 36) ?>
        <h3>Belum Ada Jadwal Terkonfirmasi</h3>
        <p>Jadwal bimbingan yang telah Anda setujui akan tampil di sini.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Hari &amp; Tanggal</th>
              <th>Waktu</th>
              <th>Mahasiswa</th>
              <th>Topik Bimbingan</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($terkonfirmasi as $t): ?>
              <tr>
                <td><strong><?= e(hari_tgl($t['tanggal'])) ?></strong></td>
                <td>
                  <span class="badge badge-info">
                    <?= e(substr($t['waktu'], 0, 5)) ?>
                    <?= !empty($t['jam_selesai']) ? ' – ' . e(substr($t['jam_selesai'], 0, 5)) : '' ?>
                    WIB
                  </span>
                </td>
                <td>
                  <strong><?= e($t['nama']) ?></strong>
                  <span class="sub"><?= e($t['nim']) ?> · <?= e($t['nama_lokasi']) ?></span>
                </td>
                <td>
                  <b><?= e($t['topik']) ?></b>
                  <?php if (!empty($t['slot_ket'])): ?><span class="hint"><?= e($t['slot_ket']) ?></span><?php endif; ?>
                </td>
                <td><?= badge($t['status']) ?></td>
                <td class="act">
                  <a class="btn btn-primary btn-sm" href="?selesai=<?= (int) $t['id'] ?>">
                    <?= icon('check', 14) ?> Catat Hasil &amp; Selesaikan
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- KONTEN TAB 3: KELOLA SLOT WAKTU DPL -->
<?php elseif ($activeTab === 'slot'): ?>
  <div class="grid g-main">
    <div class="card">
      <?= card_head('Daftar Slot Waktu Tersedia', count($slots) . ' slot terdaftar', 'activity') ?>
      <?php if (!$slots): ?>
        <div class="empty">
          <?= icon('calendar', 32) ?>
          <h3>Belum Ada Slot Waktu</h3>
          <p>Gunakan formulir di sebelah kanan untuk membuka slot waktu bimbingan yang dapat dipilih mahasiswa.</p>
        </div>
      <?php else: ?>
        <div class="tbl-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Waktu</th>
                <th>Kuota</th>
                <th>Ruang / Info</th>
                <th>Status</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($slots as $s):
                $sisa = max(0, (int) $s['kuota'] - (int) $s['terisi']);
                $kadaluarsa = $s['tanggal'] < date('Y-m-d');
                ?>
                <tr>
                  <td>
                    <strong><?= e(hari_tgl($s['tanggal'])) ?></strong>
                    <?php if ($kadaluarsa): ?><span class="sub" style="color:var(--muted)">Terlewat</span><?php endif; ?>
                  </td>
                  <td><?= e(substr($s['jam_mulai'], 0, 5)) ?> – <?= e(substr($s['jam_selesai'], 0, 5)) ?></td>
                  <td><?= (int) $s['terisi'] ?> / <?= (int) $s['kuota'] ?> mhs</td>
                  <td><?= e($s['keterangan'] ?: '-') ?></td>
                  <td>
                    <?php if ($s['status'] === 'Ditutup'): ?>
                      <span class="badge badge-muted">Ditutup</span>
                    <?php elseif ($sisa <= 0): ?>
                      <span class="badge badge-bad">Penuh</span>
                    <?php else: ?>
                      <span class="badge badge-ok">Tersedia</span>
                    <?php endif; ?>
                  </td>
                  <td class="act">
                    <?php if ($s['status'] === 'Tersedia'): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="tutup_slot">
                        <input type="hidden" name="slot_id" value="<?= (int) $s['id'] ?>">
                        <button class="lnk" type="submit">Tutup</button>
                      </form>
                    <?php elseif ($s['status'] === 'Ditutup'): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="buka_slot">
                        <input type="hidden" name="slot_id" value="<?= (int) $s['id'] ?>">
                        <button class="lnk" type="submit">Buka</button>
                      </form>
                    <?php endif; ?>

                    <?php if ((int) $s['terisi'] === 0): ?>
                      <form method="post" class="inline" data-confirm="Hapus slot jadwal ini?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="hapus_slot">
                        <input type="hidden" name="slot_id" value="<?= (int) $s['id'] ?>">
                        <button class="lnk danger" type="submit">Hapus</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card" id="formSlot">
      <?= card_head('Buka Slot Waktu Baru', 'Tentukan tanggal dan rentang jam bimbingan', 'plus') ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="tambah_slot">

        <div class="field">
          <label>Tanggal Bimbingan *</label>
          <input class="input" type="date" name="tanggal" min="<?= date('Y-m-d') ?>"
            value="<?= e(post('tanggal', date('Y-m-d'))) ?>" required>
          <?= field_err($errors, 'tanggal') ?>
        </div>

        <div class="row2">
          <div class="field">
            <label>Jam Mulai *</label>
            <input class="input" type="time" name="jam_mulai" value="<?= e(post('jam_mulai', '09:00')) ?>" required>
            <?= field_err($errors, 'jam_mulai') ?>
          </div>
          <div class="field">
            <label>Jam Selesai *</label>
            <input class="input" type="time" name="jam_selesai" value="<?= e(post('jam_selesai', '10:00')) ?>" required>
            <?= field_err($errors, 'jam_selesai') ?>
          </div>
        </div>

        <div class="field">
          <label>Kuota Mahasiswa per Slot *</label>
          <input class="input" type="number" name="kuota" min="1" max="50" value="<?= e(post('kuota', '1')) ?>" required>
          <span class="hint">Jumlah mahasiswa maksimal yang dapat memesan slot ini (default: 1 untuk bimbingan
            privat).</span>
          <?= field_err($errors, 'kuota') ?>
        </div>

        <div class="field">
          <label>Lokasi / Ruangan / Link Online</label>
          <input class="input" name="keterangan" placeholder="Contoh: Ruang Dosen FITK Lt. 2 / Google Meet"
            value="<?= e(post('keterangan')) ?>">
          <?= field_err($errors, 'keterangan') ?>
        </div>

        <div class="form-actions">
          <button class="btn btn-primary" type="submit" style="width:100%">
            <?= icon('check', 16) ?> Buka Slot Waktu
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- KONTEN TAB 4: RIWAYAT BIMBINGAN SELESAI -->
<?php elseif ($activeTab === 'riwayat'): ?>
  <div class="card">
    <?= card_head('Riwayat Sesi Bimbingan Selesai', count($riwayat) . ' arsip bimbingan', 'message') ?>
    <?php if (!$riwayat): ?>
      <div class="empty">
        <h3>Belum Ada Riwayat Bimbingan</h3>
        <p>Sesi bimbingan yang telah ditandai Selesai atau Ditolak akan diarsipkan di sini.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Mahasiswa</th>
              <th>Topik Bimbingan</th>
              <th>Hasil / Catatan DPL</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($riwayat as $r): ?>
              <tr>
                <td>
                  <strong><?= e(tgl($r['tanggal'], 'mid')) ?></strong>
                  <span class="sub"><?= e(substr($r['waktu'], 0, 5)) ?> WIB</span>
                </td>
                <td>
                  <strong><?= e($r['nama']) ?></strong>
                  <span class="sub"><?= e($r['nim']) ?> · <?= e($r['nama_lokasi']) ?></span>
                </td>
                <td><b><?= e($r['topik']) ?></b></td>
                <td>
                  <?php if (!empty($r['hasil_bimbingan'])): ?>
                    <span style="display:block;font-size:12.5px;color:var(--ok)">
                      <b>Hasil:</b> <?= e($r['hasil_bimbingan']) ?>
                    </span>
                  <?php endif; ?>
                  <?php if (!empty($r['catatan'])): ?>
                    <span class="sub">Catatan: <?= e($r['catatan']) ?></span>
                  <?php endif; ?>
                  <?php if (empty($r['hasil_bimbingan']) && empty($r['catatan'])): ?>
                    <span class="sub">—</span>
                  <?php endif; ?>
                </td>
                <td><?= badge($r['status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php page_end();
