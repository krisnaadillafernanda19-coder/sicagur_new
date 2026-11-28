<?php
/**
 * Bimbingan Mahasiswa — Lihat jadwal DPL, booking slot waktu, dan pantau status bimbingan
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('bimbingan.php');
$pt = mhs_penempatan((int) $m['id']);

if (!$pt) {
  page_start(['title' => 'Bimbingan', 'active' => 'bimbingan.php', 'desc' => 'Lihat ketersediaan waktu Dosen Pembimbing Lapangan (DPL) dan ajukan jadwal bimbingan.']);
  ?>
  <div class="card">
    <div class="empty">
      <?= icon('message', 36) ?>
      <h3>Fitur Bimbingan Belum Tersedia</h3>
      <p>Menu bimbingan dapat diakses setelah Anda menyelesaikan pendaftaran, verifikasi berkas, dan ditetapkan
        penempatannya oleh Administrator.</p>
    </div>
  </div>
  <?php
  page_end();
  exit;
}

if (empty($pt['dpl_id'])) {
  page_start(['title' => 'Bimbingan', 'active' => 'bimbingan.php', 'desc' => 'Lihat ketersediaan waktu Dosen Pembimbing Lapangan (DPL) dan ajukan jadwal bimbingan.']);
  ?>
  <div class="card">
    <div class="empty">
      <?= icon('alert', 36) ?>
      <h3>DPL Belum Ditetapkan</h3>
      <p>Penempatan Anda di <b><?= e($pt['nama_lokasi']) ?></b> sudah terdaftar, namun Administrator belum menetapkan
        Dosen Pembimbing Lapangan (DPL). Silakan hubungi koordinator PLP/Magang.</p>
    </div>
  </div>
  <?php
  page_end();
  exit;
}

$ptId = (int) $pt['id'];
$dplId = (int) $pt['dpl_id'];
$dplInfo = q_one("SELECT d.*, u.nama, u.email, u.foto FROM dpl d JOIN users u ON u.id = d.user_id WHERE d.id = ?", [$dplId]);
$errors = [];

// Proses POST: Booking Slot & Batalkan Pengajuan
if (is_post()) {
  csrf_check();
  $act = post('action');

  if ($act === 'booking') {
    $slotId = post_int('slot_id');
    $topik = post('topik');
    $catatan = post('catatan');

    $errors = validate([
      'slot_id' => $slotId,
      'topik' => $topik,
      'catatan' => $catatan,
    ], [
      'slot_id' => ['label' => 'Slot jadwal bimbingan', 'rules' => 'required|int'],
      'topik' => ['label' => 'Topik bimbingan', 'rules' => 'required|min:5|max:500'],
      'catatan' => ['label' => 'Catatan / pertanyaan', 'rules' => 'max:1000'],
    ]);

    if (!$errors) {
      $pdo = db();
      try {
        $pdo->beginTransaction();

        // 1. Kunci dan validasi slot
        $slot = q_one("SELECT * FROM dpl_jadwal_slot WHERE id = ? AND dpl_id = ? FOR UPDATE", [$slotId, $dplId]);
        if (!$slot || $slot['status'] === 'Ditutup') {
          throw new RuntimeException('Slot waktu bimbingan tidak valid atau telah ditutup oleh DPL.');
        }
        if ($slot['tanggal'] < date('Y-m-d')) {
          throw new RuntimeException('Slot jadwal bimbingan sudah terlewat tanggalnya.');
        }

        // 2. Hitung jumlah booking aktif pada slot ini
        $terisi = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE slot_id = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$slotId]);
        if ($terisi >= (int) $slot['kuota']) {
          throw new RuntimeException('Slot waktu ini baru saja terisi penuh oleh mahasiswa lain. Silakan pilih slot lain yang tersedia.');
        }

        // 3. Cegah bentrokan & duplikasi: mahasiswa tidak boleh mendaftar 2x pada slot yang sama
        $sudah = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE penempatan_id = ? AND slot_id = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$ptId, $slotId]);
        if ($sudah > 0) {
          throw new RuntimeException('Anda sudah memiliki pengajuan bimbingan aktif pada slot waktu ini.');
        }

        // 4. Cegah bentrokan waktu mahasiswa pada tanggal dan jam yang sama
        $bentrok = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE penempatan_id = ? AND tanggal = ? AND waktu = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$ptId, $slot['tanggal'], $slot['jam_mulai']]);
        if ($bentrok > 0) {
          throw new RuntimeException('Anda sudah memiliki jadwal bimbingan lain pada tanggal dan jam yang bersamaan.');
        }

        // 5. Simpan pengajuan bimbingan
        q("INSERT INTO bimbingan (penempatan_id, pembimbing_id, jenis_pembimbing, tanggal, waktu, jam_selesai, slot_id, topik, catatan, status)
                   VALUES (?, ?, 'DPL', ?, ?, ?, ?, ?, ?, 'Menunggu Konfirmasi')",
          [$ptId, $dplInfo['user_id'], $slot['tanggal'], $slot['jam_mulai'], $slot['jam_selesai'], $slotId, $topik, $catatan ?: null]
        );

        // 6. Jika kuota telah penuh setelah penambahan ini, perbarui status slot
        if ($terisi + 1 >= (int) $slot['kuota']) {
          q("UPDATE dpl_jadwal_slot SET status = 'Penuh' WHERE id = ?", [$slotId]);
        }

        $pdo->commit();
        flash('success', 'Pengajuan jadwal bimbingan berhasil dikirim. Menunggu konfirmasi Dosen Pembimbing.');
        redirect('bimbingan.php');
      } catch (Throwable $e) {
        if ($pdo->inTransaction())
          $pdo->rollBack();
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal mengajukan jadwal bimbingan.');
        redirect('bimbingan.php');
      }
    }
  } elseif ($act === 'batal') {
    $bimbinganId = post_int('id');
    $b = q_one("SELECT * FROM bimbingan WHERE id = ? AND penempatan_id = ?", [$bimbinganId, $ptId]);
    if ($b && $b['status'] === 'Menunggu Konfirmasi') {
      $pdo = db();
      $pdo->beginTransaction();
      q("UPDATE bimbingan SET status = 'Dibatalkan' WHERE id = ?", [$bimbinganId]);
      if (!empty($b['slot_id'])) {
        // Perbarui status slot jika sebelumnya penuh
        $terisi = (int) q_val("SELECT COUNT(*) FROM bimbingan WHERE slot_id = ? AND status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')", [$b['slot_id']]);
        $kuota = (int) q_val("SELECT kuota FROM dpl_jadwal_slot WHERE id = ?", [$b['slot_id']]);
        if ($terisi < $kuota) {
          q("UPDATE dpl_jadwal_slot SET status = 'Tersedia' WHERE id = ?", [$b['slot_id']]);
        }
      }
      $pdo->commit();
      flash('success', 'Pengajuan jadwal bimbingan dibatalkan.');
    } else {
      flash('danger', 'Hanya pengajuan dengan status Menunggu Konfirmasi yang dapat dibatalkan.');
    }
    redirect('bimbingan.php');
  }
}

// Ambil daftar slot waktu yang dibuka DPL (Hanya slot aktif ke depan)
$slots = q_all("SELECT s.*,
                (SELECT COUNT(*) FROM bimbingan b WHERE b.slot_id = s.id AND b.status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')) AS terisi,
                (SELECT COUNT(*) FROM bimbingan b WHERE b.slot_id = s.id AND b.penempatan_id = ? AND b.status IN ('Menunggu Konfirmasi', 'Disetujui', 'Terjadwal')) AS my_booking
                FROM dpl_jadwal_slot s
                WHERE s.dpl_id = ? AND s.status <> 'Ditutup' AND s.tanggal >= CURDATE()
                ORDER BY s.tanggal ASC, s.jam_mulai ASC", [$ptId, $dplId]);

// Ambil riwayat bimbingan mahasiswa ini
$history = q_all("SELECT b.*, s.keterangan AS slot_ket
                  FROM bimbingan b
                  LEFT JOIN dpl_jadwal_slot s ON s.id = b.slot_id
                  WHERE b.penempatan_id = ? AND b.jenis_pembimbing = 'DPL'
                  ORDER BY b.tanggal DESC, b.waktu DESC", [$ptId]);

$pilihSlotId = get_int('slot');
page_start(['title' => 'Bimbingan', 'active' => 'bimbingan.php', 'desc' => 'Lihat ketersediaan waktu Dosen Pembimbing Lapangan (DPL) dan ajukan jadwal bimbingan.']);
?>

<!-- Info Dosen Pembimbing Lapangan -->
<div class="card" style="margin-bottom:18px">
  <?= card_head('Dosen Pembimbing Lapangan (DPL)', 'Informasi dosen pembimbing akademik Anda', 'user') ?>
  <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
    <?= user_avatar_html($dplInfo, 56) ?>
    <div style="flex:1;min-width:200px">
      <h3 style="margin:0 0 4px;font-size:16px"><?= e($dplInfo['nama']) ?></h3>
      <p style="margin:0;color:var(--muted);font-size:13px">
        NIDN: <b><?= e($dplInfo['nidn'] ?: '-') ?></b> · Prodi: <b><?= e($dplInfo['program_studi'] ?: '-') ?></b>
        <?php if (!empty($dplInfo['no_hp'])): ?> · WhatsApp: <b><?= e($dplInfo['no_hp']) ?></b><?php endif; ?>
      </p>
    </div>
    <div>
      <span class="badge badge-ok"><?= icon('check-circle', 13) ?> DPL Resmi</span>
    </div>
  </div>
</div>

<div class="grid g-main">
  <!-- Daftar Slot Waktu Tersedia -->
  <div class="card">
    <?= card_head('Jadwal & Slot Kosong DPL', 'Pilih slot tanggal dan jam yang tersedia untuk booking', 'calendar') ?>
    <p class="hint" style="margin-top:-6px;margin-bottom:14px">
      Berikut adalah jadwal dan slot waktu bimbingan yang dibuka oleh DPL Anda. Silakan pilih slot yang masih kosong.
    </p>

    <?php if (!$slots): ?>
      <div class="empty">
        <?= icon('calendar', 32) ?>
        <h3>Belum Ada Slot Waktu Bimbingan</h3>
        <p>DPL Anda belum membuka slot jadwal bimbingan untuk periode mendatang. Hubungi DPL Anda via pesan/WhatsApp untuk
          pembukaan jadwal.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Hari &amp; Tanggal</th>
              <th>Waktu</th>
              <th>Ruang / Catatan</th>
              <th>Ketersediaan</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($slots as $s):
              $sisa = max(0, (int) $s['kuota'] - (int) $s['terisi']);
              $isPenuh = $sisa <= 0;
              $isMy = (int) $s['my_booking'] > 0;
              ?>
              <tr style="<?= $pilihSlotId === (int) $s['id'] ? 'background:var(--ok-bg)' : '' ?>">
                <td>
                  <strong><?= e(hari_tgl($s['tanggal'])) ?></strong>
                </td>
                <td>
                  <span class="badge badge-info"><?= e(substr($s['jam_mulai'], 0, 5)) ?> –
                    <?= e(substr($s['jam_selesai'], 0, 5)) ?> WIB</span>
                </td>
                <td>
                  <span style="font-size:12.5px"><?= e($s['keterangan'] ?: 'Tatap Muka / Menyesuaikan') ?></span>
                </td>
                <td>
                  <?php if ($isMy): ?>
                    <span class="badge badge-info"><?= icon('check', 12) ?> Anda Mendaftar</span>
                  <?php elseif ($isPenuh): ?>
                    <span class="badge badge-bad">Penuh (0 slot)</span>
                  <?php else: ?>
                    <span class="badge badge-ok">Tersedia (<?= $sisa ?> slot)</span>
                  <?php endif; ?>
                </td>
                <td class="act">
                  <?php if ($isMy): ?>
                    <span class="sub">Sudah diajukan</span>
                  <?php elseif ($isPenuh): ?>
                    <span class="sub">Slot habis</span>
                  <?php else: ?>
                    <a class="btn btn-outline btn-sm" href="?slot=<?= (int) $s['id'] ?>#formBooking">
                      <?= icon('check', 14) ?> Booking
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Form Pengajuan / Booking Jadwal -->
  <div class="card" id="formBooking">
    <?= card_head('Formulir Pengajuan Bimbingan', 'Isi topik dan ajukan permohonan', 'edit') ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="booking">

      <div class="field">
        <label>Pilih Slot Waktu DPL *</label>
        <select class="select" name="slot_id" required>
          <option value="">— Pilih Slot Jadwal Kosong —</option>
          <?php foreach ($slots as $s):
            $sisa = max(0, (int) $s['kuota'] - (int) $s['terisi']);
            if ($sisa <= 0 && $pilihSlotId !== (int) $s['id'])
              continue;
            $sel = ($pilihSlotId === (int) $s['id']) ? 'selected' : '';
            ?>
            <option value="<?= (int) $s['id'] ?>" <?= $sel ?>>
              <?= e(hari_tgl($s['tanggal'])) ?> ·
              <?= e(substr($s['jam_mulai'], 0, 5)) ?>-<?= e(substr($s['jam_selesai'], 0, 5)) ?> WIB (Sisa: <?= $sisa ?>
              slot)
            </option>
          <?php endforeach; ?>
        </select>
        <?= field_err($errors, 'slot_id') ?>
      </div>

      <div class="field">
        <label>Topik / Materi Bimbingan *</label>
        <textarea class="textarea" name="topik"
          placeholder="Contoh: Konsultasi modul ajar / RPP minggu ke-2, kendala observasi di kelas..."
          required><?= e(post('topik')) ?></textarea>
        <?= field_err($errors, 'topik') ?>
        <span class="hint">Jelaskan topik materi atau kendala yang ingin dikonsultasikan dengan DPL.</span>
      </div>

      <div class="field">
        <label>Catatan Tambahan untuk DPL (Opsional)</label>
        <textarea class="textarea" style="min-height:65px" name="catatan"
          placeholder="Catatan tambahan, lampiran link draf perangkat ajar, atau preferensi ruang..."><?= e(post('catatan')) ?></textarea>
        <?= field_err($errors, 'catatan') ?>
      </div>

      <div class="form-actions">
        <button class="btn btn-primary" type="submit" style="width:100%">
          <?= icon('send', 16) ?> Ajukan Jadwal Bimbingan
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Riwayat & Status Pengajuan Bimbingan -->
<div class="card" style="margin-top:20px">
  <?= card_head('Riwayat & Status Bimbingan Saya', count($history) . ' sesi tercatat', 'message') ?>

  <?php if (!$history): ?>
    <div class="empty">
      <h3>Belum Ada Riwayat Bimbingan</h3>
      <p>Pilih salah satu slot waktu di atas untuk mengajukan sesi bimbingan pertama Anda dengan DPL.</p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Tanggal &amp; Waktu</th>
            <th>Topik Bimbingan</th>
            <th>Status Permintaan</th>
            <th>Hasil / Catatan DPL</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td>
                <strong><?= e(hari_tgl($h['tanggal'])) ?></strong>
                <span class="sub">
                  <?= e(substr($h['waktu'], 0, 5)) ?>    <?= !empty($h['jam_selesai']) ? ' – ' . e(substr($h['jam_selesai'], 0, 5)) : '' ?>
                  WIB
                </span>
                <?php if (!empty($h['slot_ket'])): ?>
                  <span class="hint"><?= e($h['slot_ket']) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <b><?= e($h['topik']) ?></b>
                <?php if (!empty($h['catatan'])): ?>
                  <span class="sub">Catatan Anda: <?= e($h['catatan']) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?= badge($h['status']) ?>
              </td>
              <td>
                <?php if (!empty($h['hasil_bimbingan'])): ?>
                  <span style="display:block;font-size:12.5px;color:var(--ok)">
                    <b>Hasil:</b> <?= e($h['hasil_bimbingan']) ?>
                  </span>
                <?php endif; ?>
                <?php if ($h['status'] === 'Ditolak' && !empty($h['catatan'])): ?>
                  <span style="display:block;font-size:12.5px;color:var(--bad)">
                    <b>Alasan Penolakan:</b> <?= e($h['catatan']) ?>
                  </span>
                <?php elseif ($h['status'] === 'Menunggu Konfirmasi'): ?>
                  <span class="hint">Menunggu respon DPL</span>
                <?php elseif ($h['status'] === 'Disetujui' || $h['status'] === 'Terjadwal'): ?>
                  <span class="hint" style="color:var(--ok)">Jadwal telah dikonfirmasi DPL</span>
                <?php elseif (empty($h['hasil_bimbingan'])): ?>
                  <span class="sub">—</span>
                <?php endif; ?>
              </td>
              <td class="act">
                <?php if ($h['status'] === 'Menunggu Konfirmasi'): ?>
                  <form method="post" class="inline" data-confirm="Batalkan pengajuan bimbingan ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="batal">
                    <input type="hidden" name="id" value="<?= (int) $h['id'] ?>">
                    <button class="lnk danger" type="submit">Batalkan</button>
                  </form>
                <?php else: ?>
                  <span class="sub"><?= e($h['status']) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php page_end();
