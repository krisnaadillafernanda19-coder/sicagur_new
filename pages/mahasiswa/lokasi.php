<?php
/** Pengajuan Lokasi & Usulan Sekolah Mandiri (PJJ) — SICAGUR+ FITK
 * Mendukung pemilihan sekolah mitra (~114 sekolah) untuk Reguler
 * Serta form Usulan Sekolah Mandiri & Dokumen MoU Kemitraan untuk Mahasiswa Jalur PJJ.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('lokasi.php');
$pd = pendaftaran_aktif((int)$m['id']);
$pt = mhs_penempatan((int)$m['id']);
$boleh = $pd && !$pt && in_array($pd['status'], ['Draf', 'Menunggu', 'Diproses', 'Diterima'], true);
$pid = $pd ? (int)$pd['id'] : 0;
$isPjj = !empty($m['is_pjj']);

function renumber_pilihan(int $pid): void
{
    $rows = q_all("SELECT id FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND jalur = 'Reguler' ORDER BY prioritas, id", [$pid]);
    q("UPDATE pengajuan_lokasi SET prioritas = prioritas + 100 WHERE pendaftaran_id = ? AND jalur = 'Reguler'", [$pid]);
    foreach ($rows as $i => $r) {
        q("UPDATE pengajuan_lokasi SET prioritas = ? WHERE id = ?", [$i + 1, $r['id']]);
    }
    $first = q_val("SELECT lokasi_id FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND jalur = 'Reguler' ORDER BY prioritas LIMIT 1", [$pid]);
    q("UPDATE pendaftaran SET lokasi_id = ? WHERE id = ?", [$first ?: null, $pid]);
}

$errors = [];

if (is_post()) {
    csrf_check();
    if (!$boleh) {
        flash('danger', $pt ? 'Penempatan sudah ditetapkan oleh Administrator, pengajuan tidak dapat diubah.' : 'Lakukan pendaftaran terlebih dahulu.');
        redirect('lokasi.php');
    }

    $act = post('action');

    // 1. Aksi Jalur Reguler: Pilih Lokasi Sekolah Mitra
    if ($act === 'pilih') {
        $lid = post_int('lokasi_id');
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lok = q_one("SELECT l.*, " . SQL_TERISI . " AS terisi FROM lokasi l WHERE l.id = ? FOR UPDATE", [$lid]);
            if (!$lok || $lok['status'] !== 'Aktif') throw new RuntimeException('Sekolah tidak aktif atau tidak tersedia.');
            if ((int)$lok['terisi'] >= (int)$lok['kuota']) throw new RuntimeException('Kuota sekolah mitra ini sudah penuh.');
            if (q_val("SELECT id FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND lokasi_id = ?", [$pid, $lid])) {
                throw new RuntimeException('Sekolah ini sudah ada dalam daftar pilihan Anda.');
            }
            $n = (int)q_val("SELECT COUNT(*) FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND jalur = 'Reguler'", [$pid]);
            if ($n >= MAX_PILIHAN_LOKASI) throw new RuntimeException('Maksimal ' . MAX_PILIHAN_LOKASI . ' pilihan sekolah. Hapus salah satu pilihan terlebih dahulu.');

            q("INSERT INTO pengajuan_lokasi (pendaftaran_id, lokasi_id, prioritas, status, jalur) VALUES (?,?,?, 'Diajukan', 'Reguler')", 
              [$pid, $lid, $n + 1]);
            renumber_pilihan($pid);
            $pdo->commit();
            flash('success', 'Sekolah berhasil ditambahkan sebagai pilihan ke-' . ($n + 1) . '.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan pilihan lokasi sekolah.');
        }
        redirect('lokasi.php');
    }

    // 2. Aksi Jalur PJJ: Ajukan Sekolah Mandiri & MoU
    if ($act === 'usul_pjj') {
        if (!$isPjj) {
            flash('danger', 'Usulan sekolah mandiri hanya tersedia bagi mahasiswa PJJ yang telah terverifikasi.');
            redirect('lokasi.php');
        }
        if (q_val("SELECT COUNT(*) FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND jalur = 'PJJ'", [$pid]) > 0) {
            flash('danger', 'Usulan sekolah mandiri sudah pernah diajukan.');
            redirect('lokasi.php');
        }
        $namaSekolah = trim(post('nama_sekolah_usulan') ?? '');
        $alamat = trim(post('alamat_sekolah') ?? '');
        $kontak = trim(post('kontak_person') ?? '');

        if (empty($namaSekolah)) $errors['nama_sekolah_usulan'] = 'Nama sekolah usulan wajib diisi.';
        if (empty($alamat)) $errors['alamat_sekolah'] = 'Alamat sekolah tujuan wajib diisi.';

        $fileMoU = null;
        if (!empty($_FILES['dokumen_mou']['name']) && $_FILES['dokumen_mou']['error'] !== UPLOAD_ERR_NO_FILE) {
            $rule = ['ext' => ['pdf'], 'max' => 10 * 1024 * 1024, 'hint' => 'Format PDF, maks 10 MB'];
            $upRes = save_upload($_FILES['dokumen_mou'], 'berkas', $rule, 'mou_' . $pid);
            if ($upRes['ok']) {
                $fileMoU = $upRes['nama_file'];
            } else {
                $errors['dokumen_mou'] = $upRes['error'];
            }
        } else {
            $errors['dokumen_mou'] = 'Dokumen draft MoU / Surat Kemitraan wajib diunggah (Format PDF).';
        }

        if (!$errors) {
            q("INSERT INTO pengajuan_lokasi (pendaftaran_id, nama_sekolah_usulan, jalur, status_mou, dokumen_mou, status, alasan) 
               VALUES (?, ?, 'PJJ', 'Diajukan', ?, 'Diajukan', ?)",
              [$pid, $namaSekolah, $fileMoU, "Alamat: {$alamat} | Kontak: {$kontak}"]);

            flash('success', 'Pengajuan lokasi sekolah mandiri dan dokumen MoU jalur PJJ berhasil dikirim untuk diverifikasi Administrator.');
            redirect('lokasi.php');
        }
    }

    // Hapus Pilihan
    if ($act === 'hapus') {
        $id = post_int('id');
        q("DELETE FROM pengajuan_lokasi WHERE pendaftaran_id = ? AND id = ? AND status = 'Diajukan'", [$pid, $id]);
        renumber_pilihan($pid);
        flash('success', 'Pilihan pengajuan lokasi dihapus.');
        redirect('lokasi.php');
    }
}

// Data Pengajuan Terdaftar
$pilihanReguler = $pd ? q_all("SELECT pl.*, l.nama_lokasi, l.wilayah, l.alamat, l.npsn 
                              FROM pengajuan_lokasi pl 
                              JOIN lokasi l ON l.id = pl.lokasi_id 
                              WHERE pl.pendaftaran_id = ? AND pl.jalur = 'Reguler' 
                              ORDER BY pl.prioritas", [$pd['id']]) : [];
$dipilih = array_column($pilihanReguler, 'lokasi_id');

$pengajuanPjj = $pd ? q_all("SELECT * FROM pengajuan_lokasi 
                            WHERE pendaftaran_id = ? AND jalur = 'PJJ' 
                            ORDER BY id DESC", [$pd['id']]) : [];

// Daftar Sekolah Mitra Aktif
$q = get('q');
$params = [];
$W = "l.status = 'Aktif'";
if ($q !== '') {
    $W .= ' AND (l.nama_lokasi LIKE ? OR l.wilayah LIKE ? OR l.alamat LIKE ? OR l.npsn LIKE ?)';
    $params = array_fill(0, 4, "%{$q}%");
}
$lokasi = q_all("SELECT l.*, " . SQL_TERISI . " AS terisi FROM lokasi l WHERE {$W} ORDER BY l.nama_lokasi ASC", $params);

page_start([
    'title' => 'Pengajuan Lokasi PLP', 
    'active' => 'lokasi.php', 
    'desc' => 'Pilih sekolah mitra FITK atau ajukan lokasi mandiri untuk mahasiswa jalur PJJ.'
]);
?>

<?= pendaftaran_nav_tabs('lokasi.php') ?>

<?php if (!$pd): ?>
  <div class="alert alert-warning"><?= icon('alert', 18) ?><div>Anda belum mendaftar. <a href="pendaftaran.php"><b>Buka formulir Pendaftaran</b></a> terlebih dahulu.</div></div>
<?php endif; ?>

<?php if ($pt): ?>
  <div class="alert alert-success" style="display:flex;gap:12px;align-items:center;padding:16px;border-radius:10px;margin-bottom:20px">
    <?= icon('check-circle', 24) ?>
    <div>
      <b style="font-size:14px">Penempatan PLP Telah Ditetapkan!</b>
      <div style="font-size:13px;margin-top:2px">
        Lokasi: <b><?= e($pt['nama_lokasi']) ?></b> &bull; Periode: <b><?= e(tgl($pt['tanggal_mulai'], 'mid')) ?> – <?= e(tgl($pt['tanggal_selesai'], 'mid')) ?></b>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- PANEL JALUR PJJ JIKA MAHASISWA PJJ ATAU MENGAJUKAN PJJ -->
<div class="card" style="margin-bottom:20px;border-left:4px solid #6366f1">
  <?= card_head('Alur Khusus Mahasiswa Jalur PJJ (Pendidikan Jarak Jauh)', 'Pengajuan Sekolah Mandiri & Dokumen Kerja Sama (MoU)', 'globe') ?>
  <p style="font-size:13px;color:var(--text);margin:0 0 12px">
    Bagi mahasiswa program PJJ yang bertempat tinggal di luar wilayah Ciayumajakuning, Anda dapat mengusulkan sekolah/madrasah sendiri dengan melampirkan draf dokumen <b>MoU / Nota Kesepahaman Kemitraan</b> untuk diverifikasi oleh fakultas.
  </p>

  <?php if (!empty($pengajuanPjj)): ?>
    <div class="tbl-wrap" style="margin-bottom:14px">
      <table class="tbl">
        <thead>
          <tr>
            <th>Sekolah Usulan</th>
            <th>Keterangan / Alamat</th>
            <th>Dokumen MoU</th>
            <th>Status Verifikasi</th>
            <th>Catatan Admin</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pengajuanPjj as $pj): ?>
            <tr>
              <td><b><?= e($pj['nama_sekolah_usulan']) ?></b></td>
              <td><span style="font-size:12px"><?= e($pj['alasan'] ?? '-') ?></span></td>
              <td>
                <?php if (!empty($pj['dokumen_mou'])): ?>
                  <a href="../file.php?t=berkas&name=<?= urlencode($pj['dokumen_mou']) ?>" target="_blank" class="lnk">
                    <?= icon('file-text', 13) ?> Unduh MoU
                  </a>
                <?php else: ?><span class="sub">-</span><?php endif; ?>
              </td>
              <td><?= badge($pj['status']) ?></td>
              <td><span style="font-size:12px"><?= e($pj['catatan_admin'] ?? 'Menunggu verifikasi admin') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($boleh && $isPjj && empty($pengajuanPjj)): ?>
    <details style="background:var(--soft);padding:14px;border-radius:8px;border:1px solid var(--line)">
      <summary style="font-weight:600;cursor:pointer;color:var(--primary)">+ Formulir Usulan Sekolah Mandiri (Khusus Mahasiswa PJJ)</summary>
      <form method="post" enctype="multipart/form-data" style="margin-top:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="usul_pjj">
        
        <div class="row2">
          <div class="field">
            <label>Nama Sekolah / Madrasah Tujuan *</label>
            <input class="input" name="nama_sekolah_usulan" placeholder="Contoh: SMA Negeri 1 Majalengka" required>
            <?= field_err($errors, 'nama_sekolah_usulan') ?>
          </div>
          <div class="field">
            <label>Kontak Sekolah / Kepala Sekolah</label>
            <input class="input" name="kontak_person" placeholder="Nomor telepon sekolah / email">
          </div>
        </div>

        <div class="field">
          <label>Alamat Lengkap Sekolah Tujuan *</label>
          <textarea class="textarea" name="alamat_sekolah" style="min-height:60px" placeholder="Alamat lengkap, kota/kabupaten, provinsi..." required></textarea>
          <?= field_err($errors, 'alamat_sekolah') ?>
        </div>

        <div class="field">
          <label>Unggah Dokumen Draft MoU / Kerjasama Kemitraan (PDF) *</label>
          <input type="file" name="dokumen_mou" accept=".pdf" required>
          <?= field_err($errors, 'dokumen_mou') ?>
          <span class="hint">Format PDF, maksimal 10 MB.</span>
        </div>

        <div class="form-actions">
          <button class="btn btn-primary" type="submit"><?= icon('send', 16) ?> Kirim Usulan PJJ & MoU</button>
        </div>
      </form>
    </details>
  <?php endif; ?>
</div>

<div class="grid g-main">
  <!-- Pilihan Terpilih -->
  <div class="card">
    <?= card_head('Pilihan Sekolah Mitra Anda', count($pilihanReguler) . ' dari ' . MAX_PILIHAN_LOKASI . ' pilihan', 'check-square') ?>
    <?php if (!$pilihanReguler): ?>
      <div class="empty">
        <h3>Belum Ada Sekolah yang Dipilih</h3>
        <p>Pilih hingga <?= MAX_PILIHAN_LOKASI ?> sekolah mitra dari daftar di sebelah kanan sesuai ketersediaan kuota.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Prioritas</th><th>Sekolah Mitra</th><th>Wilayah</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($pilihanReguler as $pr): ?>
              <tr>
                <td><span class="badge badge-info">Pilihan <?= (int)$pr['prioritas'] ?></span></td>
                <td>
                  <b><?= e($pr['nama_lokasi']) ?></b>
                  <?php if (!empty($pr['npsn'])): ?><span class="sub">NPSN: <?= e($pr['npsn']) ?></span><?php endif; ?>
                </td>
                <td><?= e($pr['wilayah'] ?? '-') ?></td>
                <td class="act">
                  <?php if ($boleh): ?>
                    <form method="post" class="inline" data-confirm="Hapus sekolah ini dari pilihan Anda?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="hapus">
                      <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                      <button class="lnk" type="submit" style="color:var(--danger)">Hapus</button>
                    </form>
                  <?php else: ?><span class="sub">-</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Daftar Sekolah Mitra (114 Sekolah) -->
  <div class="card">
    <?= card_head('Daftar Sekolah Mitra PLP FITK', 'Total sekolah mitra aktif beserta kuota', 'pin') ?>
    <form method="get" class="toolbar" style="box-shadow:none;border:0;padding:0 0 12px">
      <div class="search">
        <?= icon('search', 16) ?>
        <input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari nama sekolah, wilayah, atau NPSN...">
      </div>
      <button class="btn btn-outline" type="submit">Cari</button>
    </form>

    <?php if (!$lokasi): ?>
      <div class="empty"><h3>Tidak ada sekolah</h3><p>Sekolah yang dicari tidak ditemukan.</p></div>
    <?php else: ?>
      <div class="tbl-wrap" style="max-height:450px;overflow-y:auto">
        <table class="tbl">
          <thead><tr><th>Nama Sekolah</th><th>Kuota</th><th>Status</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($lokasi as $l): 
              $sk = lokasi_status_kuota($l); 
              $sudah = in_array($l['id'], $dipilih); 
            ?>
              <tr>
                <td>
                  <b><?= e($l['nama_lokasi']) ?></b>
                  <span class="sub"><?= e($l['wilayah'] ?? '') ?><?= !empty($l['npsn']) ? ' &bull; NPSN: ' . e($l['npsn']) : '' ?></span>
                </td>
                <td><b><?= (int)$l['terisi'] ?></b> / <?= (int)$l['kuota'] ?></td>
                <td><?= badge($sk) ?></td>
                <td class="act">
                  <?php if ($boleh && !$sudah && $sk === 'Tersedia' && count($pilihanReguler) < MAX_PILIHAN_LOKASI): ?>
                    <form method="post" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="pilih">
                      <input type="hidden" name="lokasi_id" value="<?= (int)$l['id'] ?>">
                      <button class="btn btn-primary btn-sm" type="submit">Pilih</button>
                    </form>
                  <?php elseif ($sudah): ?>
                    <span class="badge badge-info">Dipilih</span>
                  <?php else: ?>
                    <span class="sub">-</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php page_end();
