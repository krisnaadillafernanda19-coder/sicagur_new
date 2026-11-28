<?php
/** Laporan Akhir PLP Mahasiswa — SICAGUR+ FITK
 * Mendukung 2 kategori: Laporan Individu & Laporan Kelompok
 * Sesuai Juknis FITK 2026: Format Laporan Individu & Kelompok dan alur pemeriksaan oleh DPL.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('laporan.php');
$mhsId = (int)$m['id'];
$pt = mhs_penempatan($mhsId);
$kel = kelompok_mahasiswa($mhsId);
$kelId = $kel ? (int)$kel['id'] : null;

$tab = get('tab', 'individu');
if (!in_array($tab, ['individu', 'kelompok'], true)) $tab = 'individu';

$errors = [];

if (is_post()) {
    csrf_check();
    $jenis = post('jenis_laporan'); // 'Individu' atau 'Kelompok'

    if ($jenis === 'Kelompok' && !$kelId) {
        flash('danger', 'Anda belum terdaftar dalam kelompok PLP. Laporan kelompok hanya dapat diunggah setelah memiliki kelompok.');
        redirect('laporan.php?tab=kelompok');
    }

    $judul = trim(post('judul') ?? '');
    if (empty($judul)) {
        $errors['judul'] = 'Judul laporan wajib diisi.';
    }

    if (empty($_FILES['file_laporan']['name']) || $_FILES['file_laporan']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['file_laporan'] = 'File laporan wajib dipilih.';
    }

    if (!$errors) {
        // Validasi upload (PDF, DOC, DOCX, maks 15MB)
        $rule = [
            'ext' => ['pdf', 'doc', 'docx'],
            'max' => 15 * 1024 * 1024,
            'hint' => 'Format PDF atau Word (DOC/DOCX), maksimal 15 MB'
        ];
        $prefix = ($jenis === 'Kelompok') ? ('kel_' . $kelId) : ('ind_' . $mhsId);
        $res = save_upload($_FILES['file_laporan'], 'laporan', $rule, $prefix);

        if (!$res['ok']) {
            $errors['file_laporan'] = $res['error'];
        } else {
            if ($jenis === 'Individu') {
                // Cek apakah sudah ada laporan individu sebelumnya
                $ex = q_one("SELECT * FROM laporan_plp WHERE mahasiswa_id = ? AND jenis_laporan = 'Individu' ORDER BY id DESC LIMIT 1", [$mhsId]);
                if ($ex && $ex['status_pemeriksaan'] === 'Disetujui') {
                    flash('danger', 'Laporan individu Anda sudah disetujui DPL dan tidak dapat diubah lagi.');
                    redirect('laporan.php?tab=individu');
                }
                
                // Simpan atau update
                q("INSERT INTO laporan_plp (mahasiswa_id, jenis_laporan, judul, file_laporan, ukuran_file, status_pemeriksaan, tanggal_pengumpulan) 
                   VALUES (?, 'Individu', ?, ?, ?, 'Menunggu', CURDATE())",
                  [$mhsId, $judul, $res['path_file'], $res['ukuran']]);

                flash('success', 'Laporan individu berhasil diunggah dan siap diperiksa oleh Dosen Pembimbing Lapangan (DPL).');
                redirect('laporan.php?tab=individu');
            } else {
                // Laporan kelompok — terkait ke $kelId
                $exKel = q_one("SELECT * FROM laporan_plp WHERE kelompok_id = ? AND jenis_laporan = 'Kelompok' ORDER BY id DESC LIMIT 1", [$kelId]);
                if ($exKel && $exKel['status_pemeriksaan'] === 'Disetujui') {
                    flash('danger', 'Laporan kelompok sudah disetujui DPL dan tidak dapat diunggah ulang.');
                    redirect('laporan.php?tab=kelompok');
                }

                q("INSERT INTO laporan_plp (mahasiswa_id, kelompok_id, jenis_laporan, judul, file_laporan, ukuran_file, status_pemeriksaan, tanggal_pengumpulan) 
                   VALUES (?, ?, 'Kelompok', ?, ?, ?, 'Menunggu', CURDATE())",
                  [$mhsId, $kelId, $judul, $res['path_file'], $res['ukuran']]);

                flash('success', 'Laporan kelompok berhasil diunggah atas nama kelompok dan dapat dilihat oleh seluruh anggota kelompok.');
                redirect('laporan.php?tab=kelompok');
            }
        }
    }
}

// Data Laporan Individu Saya
$laporanIndividu = q_all("SELECT lp.*, u.nama AS pemeriksa_nama 
                         FROM laporan_plp lp 
                         LEFT JOIN users u ON u.id = lp.diperiksa_oleh 
                         WHERE lp.mahasiswa_id = ? AND lp.jenis_laporan = 'Individu' 
                         ORDER BY lp.id DESC", [$mhsId]);
$terbaruInd = $laporanIndividu[0] ?? null;

// Data Laporan Kelompok
$laporanKelompok = [];
$terbaruKel = null;
if ($kelId) {
    $laporanKelompok = q_all("SELECT lp.*, u.nama AS uploader_nama, m.nim AS uploader_nim, up.nama AS pemeriksa_nama 
                             FROM laporan_plp lp 
                             JOIN mahasiswa m ON m.id = lp.mahasiswa_id 
                             JOIN users u ON u.id = m.user_id 
                             LEFT JOIN users up ON up.id = lp.diperiksa_oleh 
                             WHERE lp.kelompok_id = ? AND lp.jenis_laporan = 'Kelompok' 
                             ORDER BY lp.id DESC", [$kelId]);
    $terbaruKel = $laporanKelompok[0] ?? null;
}

page_start([
    'title' => 'Laporan Akhir PLP', 
    'active' => 'laporan.php', 
    'desc' => 'Pengumpulan dan monitoring telaah Laporan Individu & Laporan Kelompok PLP FITK 2026.'
]);
?>

<div class="tabs" style="margin-bottom:20px">
  <a class="tab <?= $tab === 'individu' ? 'active' : '' ?>" href="laporan.php?tab=individu">
    <?= icon('user', 16) ?> Laporan Individu
  </a>
  <a class="tab <?= $tab === 'kelompok' ? 'active' : '' ?>" href="laporan.php?tab=kelompok">
    <?= icon('users', 16) ?> Laporan Kelompok
    <?php if ($kel): ?>
      <span class="badge badge-info" style="margin-left:6px;font-size:10px">Kel. <?= e($kel['nomor_kelompok']) ?></span>
    <?php endif; ?>
  </a>
</div>

<?php if ($tab === 'individu'): ?>
  <!-- TAB 1: LAPORAN INDIVIDU -->
  <div class="grid g-main">
    <div class="card">
      <?= card_head('Status Laporan Individu', 'Pemeriksaan laporan mandiri oleh DPL', 'file-text') ?>
      <?php if (!$terbaruInd): ?>
        <div class="empty">
          <?= icon('upload-cloud', 32) ?>
          <h3>Belum Mengunggah Laporan Individu</h3>
          <p>Silakan susun laporan akhir individu sesuai dengan sistematika buku panduan Juknis PLP 2026 dan unggah melalui formulir di sebelah kanan.</p>
        </div>
      <?php else: ?>
        <div style="background:var(--soft);border:1px solid var(--line);border-radius:10px;padding:16px;margin-bottom:16px">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px">
            <div>
              <span class="badge badge-info" style="font-size:11px">Laporan Terkini</span>
              <h3 style="margin:4px 0"><?= e($terbaruInd['judul']) ?></h3>
              <p style="margin:0;font-size:12px;color:var(--text-muted)">
                <?= icon('calendar', 13) ?> Dikumpulkan: <b><?= e(tgl($terbaruInd['tanggal_pengumpulan'], 'mid')) ?></b> &bull; 
                Ukuran: <b><?= e(ukuran_fmt((int)$terbaruInd['ukuran_file'])) ?></b>
              </p>
            </div>
            <div>
              <?= badge($terbaruInd['status_pemeriksaan']) ?>
            </div>
          </div>

          <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <a href="../file.php?t=laporan&id=<?= (int)$terbaruInd['id'] ?>" class="btn btn-primary" style="font-size:12px;padding:6px 12px">
              <?= icon('download', 14) ?> Unduh Berkas Laporan (<?= e(pathinfo($terbaruInd['file_laporan'], PATHINFO_EXTENSION)) ?>)
            </a>
          </div>

          <?php if (!empty($terbaruInd['catatan_revisi'])): ?>
            <div class="callout" style="margin-top:14px;border-left-color:<?= $terbaruInd['status_pemeriksaan'] === 'Perlu Revisi' ? 'var(--danger)' : 'var(--info)' ?>">
              <?= icon('alert-circle', 18) ?>
              <div>
                <b>Catatan Evaluasi / Revisi DPL:</b>
                <div style="margin-top:4px"><?= nl2br(e($terbaruInd['catatan_revisi'])) ?></div>
                <?php if (!empty($terbaruInd['pemeriksa_nama'])): ?>
                  <small class="sub">Oleh DPL: <?= e($terbaruInd['pemeriksa_nama']) ?><?= !empty($terbaruInd['tanggal_pemeriksaan']) ? ' (' . tgl($terbaruInd['tanggal_pemeriksaan'], 'short') . ')' : '' ?></small>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <?php if (count($laporanIndividu) > 1): ?>
          <h4 style="font-size:13px;margin:16px 0 8px;color:var(--text-muted)">Riwayat Unggahan Laporan Individu:</h4>
          <div class="tbl-wrap">
            <table class="tbl">
              <thead><tr><th>Versi</th><th>Judul</th><th>Tanggal</th><th>Status</th><th>Berkas</th></tr></thead>
              <tbody>
                <?php foreach ($laporanIndividu as $idx => $li): ?>
                  <tr>
                    <td>#<?= count($laporanIndividu) - $idx ?></td>
                    <td><?= e($li['judul']) ?></td>
                    <td><?= e(tgl($li['tanggal_pengumpulan'], 'short')) ?></td>
                    <td><?= badge($li['status_pemeriksaan']) ?></td>
                    <td><a class="lnk" href="../file.php?t=laporan&id=<?= (int)$li['id'] ?>">Unduh</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="card">
      <?= card_head(($terbaruInd && $terbaruInd['status_pemeriksaan'] === 'Perlu Revisi') ? 'Unggah Revisi Laporan Individu' : 'Unggah Laporan Individu', 'Format PDF/Word, Maks. 15 MB', 'upload') ?>
      <?php if ($terbaruInd && $terbaruInd['status_pemeriksaan'] === 'Disetujui'): ?>
        <div class="alert alert-success">
          <?= icon('check-circle', 18) ?>
          <div><b>Laporan Individu Telah Disetujui!</b> DPL telah menyetujui laporan mandiri Anda. Anda tidak perlu mengunggah berkas lagi.</div>
        </div>
      <?php else: ?>
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="jenis_laporan" value="Individu">

          <div class="field">
            <label>Judul Laporan Individu *</label>
            <input class="input" name="judul" placeholder="Contoh: Laporan Pengenalan Lapangan Persekolahan di MAN 1 Cirebon" value="<?= e(post('judul') ?? ($terbaruInd ? $terbaruInd['judul'] : '')) ?>" required>
            <?= field_err($errors, 'judul') ?>
          </div>

          <div class="field">
            <label>Pilih File Laporan (PDF / DOCX) *</label>
            <input type="file" name="file_laporan" accept=".pdf,.doc,.docx" required>
            <?= field_err($errors, 'file_laporan') ?>
            <span class="hint">Ukuran maksimum file 15 MB. Pastikan naskah telah menyertakan lembar pengesahan DPL & Guru Pamong.</span>
          </div>

          <div class="callout" style="margin-bottom:12px">
            <?= icon('info', 16) ?>
            <div><b>Sistematika Laporan PLP 2026:</b> Meliputi Cover, Pengesahan, Bab I Pendahuluan, Bab II Tinjauan Sekolah, Bab III Pelaksanaan PLP, Bab IV Temuan Masalah & Solusi, Bab V Penutup, dan Lampiran.</div>
          </div>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit">
              <?= icon('upload', 16) ?> <?= ($terbaruInd && $terbaruInd['status_pemeriksaan'] === 'Perlu Revisi') ? 'Kirim Revisi Laporan' : 'Kirim Laporan Individu' ?>
            </button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

<?php else: ?>
  <!-- TAB 2: LAPORAN KELOMPOK -->
  <?php if (!$kel): ?>
    <div class="card">
      <div class="empty">
        <?= icon('alert-circle', 32) ?>
        <h3>Belum Masuk Kelompok PLP</h3>
        <p>Anda belum dimasukkan ke dalam kelompok PLP oleh Administrator. Halaman ini hanya untuk mengunggah dan melihat laporan kelompok bersama rekan satu regu.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="grid g-main">
      <div class="card">
        <?= card_head('Status Laporan Kelompok (' . e($kel['nama_kelompok']) . ')', 'Laporan bersama regu kelompok di ' . e($kel['nama_lokasi']), 'users') ?>
        <?php if (!$terbaruKel): ?>
          <div class="empty">
            <?= icon('file-text', 32) ?>
            <h3>Laporan Kelompok Belum Diunggah</h3>
            <p>Salah satu anggota kelompok (Ketua atau perwakilan) dapat mengunggah laporan akhir kelompok PLP melalui formulir di sebelah kanan. Semua anggota dapat memantau statusnya.</p>
          </div>
        <?php else: ?>
          <div style="background:var(--soft);border:1px solid var(--line);border-radius:10px;padding:16px;margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px">
              <div>
                <span class="badge badge-info" style="font-size:11px">Laporan Kelompok Terkini</span>
                <h3 style="margin:4px 0"><?= e($terbaruKel['judul']) ?></h3>
                <p style="margin:0;font-size:12px;color:var(--text-muted)">
                  Diunggah oleh: <b><?= e($terbaruKel['uploader_nama']) ?></b> (NIM: <?= e($terbaruKel['uploader_nim']) ?>)<br>
                  Tanggal Pengumpulan: <b><?= e(tgl($terbaruKel['tanggal_pengumpulan'], 'mid')) ?></b> &bull; Ukuran: <b><?= e(ukuran_fmt((int)$terbaruKel['ukuran_file'])) ?></b>
                </p>
              </div>
              <div>
                <?= badge($terbaruKel['status_pemeriksaan']) ?>
              </div>
            </div>

            <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
              <a href="../file.php?t=laporan&id=<?= (int)$terbaruKel['id'] ?>" class="btn btn-primary" style="font-size:12px;padding:6px 12px">
                <?= icon('download', 14) ?> Unduh Berkas Laporan Kelompok
              </a>
            </div>

            <?php if (!empty($terbaruKel['catatan_revisi'])): ?>
              <div class="callout" style="margin-top:14px;border-left-color:<?= $terbaruKel['status_pemeriksaan'] === 'Perlu Revisi' ? 'var(--danger)' : 'var(--info)' ?>">
                <?= icon('alert-circle', 18) ?>
                <div>
                  <b>Catatan Evaluasi / Revisi DPL:</b>
                  <div style="margin-top:4px"><?= nl2br(e($terbaruKel['catatan_revisi'])) ?></div>
                  <?php if (!empty($terbaruKel['pemeriksa_nama'])): ?>
                    <small class="sub">Oleh DPL: <?= e($terbaruKel['pemeriksa_nama']) ?><?= !empty($terbaruKel['tanggal_pemeriksaan']) ? ' (' . tgl($terbaruKel['tanggal_pemeriksaan'], 'short') . ')' : '' ?></small>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <?php if (count($laporanKelompok) > 1): ?>
            <h4 style="font-size:13px;margin:16px 0 8px;color:var(--text-muted)">Riwayat Versi Laporan Kelompok:</h4>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead><tr><th>Versi</th><th>Pengunggah</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                  <?php foreach ($laporanKelompok as $idx => $lk): ?>
                    <tr>
                      <td>#<?= count($laporanKelompok) - $idx ?></td>
                      <td><?= e($lk['uploader_nama']) ?></td>
                      <td><?= e(tgl($lk['tanggal_pengumpulan'], 'short')) ?></td>
                      <td><?= badge($lk['status_pemeriksaan']) ?></td>
                      <td><a class="lnk" href="../file.php?t=laporan&id=<?= (int)$lk['id'] ?>">Unduh</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="card">
        <?= card_head('Unggah / Perbarui Laporan Kelompok', 'Satu unggahan terhubung ke seluruh anggota kelompok', 'upload') ?>
        <?php if ($terbaruKel && $terbaruKel['status_pemeriksaan'] === 'Disetujui'): ?>
          <div class="alert alert-success">
            <?= icon('check-circle', 18) ?>
            <div><b>Laporan Kelompok Telah Disetujui DPL!</b> Seluruh anggota kelompok telah menyelesaikan kewajiban laporan kelompok.</div>
          </div>
        <?php else: ?>
          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="jenis_laporan" value="Kelompok">

            <div class="field">
              <label>Judul Laporan Kelompok *</label>
              <input class="input" name="judul" placeholder="Contoh: Laporan Akhir Kelompok <?= e($kel['nomor_kelompok']) ?> di <?= e($kel['nama_lokasi']) ?>" value="<?= e(post('judul') ?? ($terbaruKel ? $terbaruKel['judul'] : '')) ?>" required>
              <?= field_err($errors, 'judul') ?>
            </div>

            <div class="field">
              <label>Pilih File Laporan Kelompok (PDF / Word) *</label>
              <input type="file" name="file_laporan" accept=".pdf,.doc,.docx" required>
              <?= field_err($errors, 'file_laporan') ?>
              <span class="hint">Format PDF atau DOCX, maks 15 MB. Pastikan mencantumkan susunan seluruh anggota kelompok pada lembar pengesahan.</span>
            </div>

            <div class="callout" style="margin-bottom:12px">
              <?= icon('users', 16) ?>
              <div>
                <b>Kerja Sama Tim:</b> Cukup satu perwakilan yang mengunggah laporan kelompok. File otomatis terintegrasi ke seluruh anggota di regu Anda.
              </div>
            </div>

            <div class="form-actions">
              <button class="btn btn-primary" type="submit">
                <?= icon('upload', 16) ?> <?= ($terbaruKel && $terbaruKel['status_pemeriksaan'] === 'Perlu Revisi') ? 'Kirim Revisi Laporan Kelompok' : 'Kirim Laporan Kelompok' ?>
              </button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php page_end();
