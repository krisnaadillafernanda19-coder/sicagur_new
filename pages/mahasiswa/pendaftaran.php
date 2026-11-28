<?php
/** Pendaftaran PLP FITK — SICAGUR+ FITK
 * Registrasi peserta PLP FITK UIN Siber Syekh Nurjati Cirebon.
 * Validasi UKT: Mahasiswa yang belum lunas UKT tidak dapat mengirim pendaftaran.
 * Skema: PLP Reguler, PLP Rekognisi, PLP Internasional, PLP PJJ.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('pendaftaran.php');
$per = periode_aktif();
$pd = pendaftaran_aktif((int)$m['id']);
$pt = $pd ? q_one("SELECT id FROM penempatan WHERE pendaftaran_id = ? AND status <> 'Dibatalkan'", [$pd['id']]) : null;
$locked = $pd && $pd['status'] !== 'Draf';
$errors = [];

// Pengecekan Status UKT (Persyaratan Wajib FITK)
$isUktLunas = (($m['status_ukt'] ?? 'Menunggu Verifikasi') === 'Lunas');

if (is_post()) {
    csrf_check();
    $act = post('action');

    if ($act === 'batal') {
        if ($pd && !$pt && in_array($pd['status'], ['Draf', 'Menunggu', 'Diproses', 'Ditolak'], true)) {
            q("UPDATE pendaftaran SET status = 'Dibatalkan' WHERE id = ?", [$pd['id']]);
            q("UPDATE pengajuan_lokasi SET status = 'Dibatalkan' WHERE pendaftaran_id = ? AND status = 'Diajukan'", [$pd['id']]);
            flash('success', 'Pendaftaran dibatalkan. Anda dapat mendaftar kembali.');
        } else {
            flash('danger', 'Pendaftaran tidak dapat dibatalkan pada tahap ini.');
        }
        redirect('pendaftaran.php');
    }

    if (in_array($act, ['draf', 'kirim'], true)) {
        if (!$isUktLunas && $act === 'kirim') {
            flash('danger', 'Akses pendaftaran dibatasi. Anda belum dapat mengirim pendaftaran PLP karena status pembayaran UKT belum lunas. Silakan lakukan pembayaran UKT atau hubungi bagian keuangan akademik.');
            redirect('pendaftaran.php');
        }

        if (!$per) {
            flash('danger', 'Belum ada periode PLP aktif.');
            redirect('pendaftaran.php');
        }
        if ($locked) {
            flash('danger', 'Data pendaftaran yang sudah dikirim tidak dapat diubah.');
            redirect('pendaftaran.php');
        }

        $d = [
            'skema_plp'        => post('skema_plp', 'PLP Reguler'),
            'ipk'              => post('ipk'),
            'sks_lulus'        => post('sks_lulus'),
            'alamat_domisili'  => post('alamat_domisili'),
            'pernyataan'       => post('pernyataan'),
        ];

        $skemaValid = ['PLP Reguler', 'PLP Rekognisi', 'PLP Internasional', 'PLP PJJ'];
        if ($d['skema_plp'] === 'PLP PJJ' && empty($m['is_pjj'])) {
            $errors['skema_plp'] = 'Jalur PJJ hanya untuk mahasiswa yang status PJJ-nya telah diverifikasi oleh akademik.';
        }

        $rules = [
            'skema_plp'       => ['label' => 'Skema PLP yang dipilih', 'rules' => 'required|in:' . implode(',', $skemaValid)],
            'ipk'             => ['label' => 'IPK sementara', 'rules' => ($act === 'kirim' ? 'required|' : '') . 'num|between:0,4'],
            'sks_lulus'       => ['label' => 'Jumlah SKS lulus', 'rules' => ($act === 'kirim' ? 'required|' : '') . 'int|between:0,300'],
            'alamat_domisili' => ['label' => 'Alamat domisili rumah', 'rules' => ($act === 'kirim' ? 'required|min:5|' : '') . 'max:500'],
        ];

        if ($act === 'kirim') {
            $rules['pernyataan'] = ['label' => 'Pernyataan kesediaan', 'rules' => 'required'];
        }

        $errors = array_merge($errors, validate($d, $rules));

        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();

            $jenisProg = 'PLP'; // Seluruh sistem difokuskan pada PLP
            $vals = [
                $jenisProg,
                $d['skema_plp'],
                $d['ipk'] !== '' ? num_in($d['ipk']) : null,
                $d['sks_lulus'] !== '' ? (int)$d['sks_lulus'] : null,
                $d['alamat_domisili'] !== '' ? $d['alamat_domisili'] : null,
                $act === 'kirim' ? 'Menunggu' : 'Draf'
            ];

            if ($pd) {
                q("UPDATE pendaftaran SET jenis_program=?, skema_plp=?, ipk=?, sks_lulus=?, alamat_domisili=?, status=?, tanggal_daftar = CURDATE() WHERE id=?", 
                  array_merge($vals, [$pd['id']]));
                $pid = (int)$pd['id'];
            } else {
                q("INSERT INTO pendaftaran (mahasiswa_id, periode_id, jenis_program, skema_plp, ipk, sks_lulus, alamat_domisili, status, tanggal_daftar) 
                   VALUES (?,?,?,?,?,?,?,?, CURDATE())", 
                  array_merge([$m['id'], $per['id']], $vals));
                $pid = (int)$pdo->lastInsertId();
            }

            // Update status is_pjj pada mahasiswa jika skema PJJ
            // Status PJJ berasal dari data akademik terverifikasi, tidak ditetapkan dari pilihan formulir.

            $pdo->commit();

            if ($act === 'kirim') sync_status_pendaftaran($pid);

            flash('success', $act === 'kirim' ? 'Pendaftaran PLP berhasil dikirim. Silakan lanjutkan ke langkah berikutnya: Pemilihan Lokasi / Sekolah Mitra.' : 'Draf pendaftaran PLP berhasil disimpan.');
            redirect($act === 'kirim' ? 'lokasi.php' : 'pendaftaran.php');
        }
        old_set($d);
    }
}

$v = fn($k, $fb = '') => $_SESSION['_old'][$k] ?? $fb;
$m = profil_mahasiswa();

page_start([
    'title' => 'Pendaftaran PLP FITK', 
    'active' => 'pendaftaran.php', 
    'desc' => 'Lengkapi formulir registrasi akademik Pengenalan Lapangan Persekolahan (PLP).',
    'badge' => $pd ? badge($pd['status']) : ''
]);
?>

<?= pendaftaran_nav_tabs('pendaftaran.php') ?>

<?php if (!$isUktLunas): ?>
  <div class="alert alert-danger" style="display:flex;gap:12px;align-items:flex-start;padding:16px;border-radius:10px;margin-bottom:20px">
    <?= icon('alert-circle', 24) ?>
    <div>
      <b style="font-size:14px">Pemberitahuan Validasi UKT (Uang Kuliah Tunggal)</b>
      <p style="margin:4px 0 8px;font-size:13px">
        Status pembayaran UKT Anda pada portal akademik saat ini adalah: <b style="text-decoration:underline"><?= e($m['status_ukt'] ?? 'Belum Lunas') ?></b>. Sesuai aturan akademik FITK UIN Siber Syekh Nurjati Cirebon, pendaftaran PLP hanya dapat dilakukan oleh mahasiswa yang telah menyelesaikan pembayaran UKT.
      </p>
      <div style="font-size:12.5px">
        Anda tetap diperkenankan melihat <a href="informasi.php" style="font-weight:700;text-decoration:underline;color:inherit">Persyaratan Program Studi</a> dan <a href="informasi.php" style="font-weight:700;text-decoration:underline;color:inherit">Timeline Pembayaran UKT</a>.
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (!$per): ?>
  <div class="alert alert-warning"><?= icon('alert', 18) ?><div>Belum ada periode PLP yang aktif, pendaftaran belum dibuka.</div></div>
<?php endif; ?>

<div class="card">
  <?= card_head('Formulir Registrasi PLP FITK', $per ? $per['nama'] : '-', 'clipboard') ?>
  
  <?php if ($locked): ?>
    <div class="alert alert-info"><?= icon('lock', 18) ?><div>Pendaftaran sudah dikirim. Data pendaftaran tidak dapat diubah selama proses verifikasi oleh panitia PLP.</div></div>
  <?php else: ?>
    <div class="alert alert-info"><?= icon('info', 18) ?><div>Data identitas akademik mahasiswa disinkronkan langsung dengan akun Anda. Pastikan data profil sudah sesuai.</div></div>
  <?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    
    <!-- Profil Terkunci -->
    <div class="row3">
      <div class="field"><label>Nama Lengkap</label><input class="input" value="<?= e($m['nama']) ?>" disabled readonly><span class="hint">Sesuai profil mahasiswa</span></div>
      <div class="field"><label>NIM</label><input class="input" value="<?= e($m['nim']) ?>" disabled readonly><span class="hint">Nomor Induk Mahasiswa</span></div>
      <div class="field"><label>Fakultas</label><input class="input" value="<?= e($m['fakultas'] ?: 'Fakultas Ilmu Tarbiyah dan Keguruan (FITK)') ?>" disabled readonly><span class="hint">Fakultas</span></div>
    </div>
    
    <div class="row3">
      <div class="field"><label>Program Studi</label><input class="input" value="<?= e($m['program_studi']) ?>" disabled readonly><span class="hint">Program Studi FITK</span></div>
      <div class="field"><label>Status Akademik &amp; Angkatan</label><input class="input" value="<?= e($m['status_akademik'] ?? 'AKTIF') ?> · Angkatan <?= e($m['tahun_masuk'] ?: '-') ?>" disabled readonly><span class="hint">Sinkronisasi Bridge API v2</span></div>
      <div class="field"><label>Status UKT</label><input class="input" value="<?= e($m['status_ukt'] ?? 'Menunggu Verifikasi') ?>" disabled readonly style="font-weight:700;color:<?= $isUktLunas ? 'var(--primary)' : 'var(--danger)' ?>"><span class="hint">Verifikasi Administrasi FITK</span></div>
    </div>

    <!-- Data Isian PLP -->
    <div class="row3" style="margin-top:12px;padding-top:14px;border-top:1px dashed var(--line)">
      <div class="field">
        <label>Skema PLP yang Dipilih *</label>
        <select class="select" name="skema_plp" <?= $locked ? 'disabled' : '' ?>>
          <option value="PLP Reguler" <?= $v('skema_plp', $pd['skema_plp'] ?? 'PLP Reguler') === 'PLP Reguler' ? 'selected' : '' ?>>PLP Reguler (Sekolah Mitra Ciayumajakuning)</option>
          <option value="PLP Rekognisi" <?= $v('skema_plp', $pd['skema_plp'] ?? 'PLP Reguler') === 'PLP Rekognisi' ? 'selected' : '' ?>>PLP Rekognisi (Sudah Mengajar di Satuan Pendidikan)</option>
          <option value="PLP Internasional" <?= $v('skema_plp', $pd['skema_plp'] ?? 'PLP Reguler') === 'PLP Internasional' ? 'selected' : '' ?>>PLP Terintegrasi Internasional (SILN)</option>
          <option value="PLP PJJ" <?= ($v('skema_plp', $pd['skema_plp'] ?? 'PLP Reguler') === 'PLP PJJ' || !empty($m['is_pjj'])) ? 'selected' : '' ?>>PLP Jalur PJJ (Pendidikan Jarak Jauh / Mandiri)</option>
        </select>
        <?= field_err($errors, 'skema_plp') ?>
      </div>

      <div class="field">
        <label>IPK Sementara *</label>
        <input class="input" name="ipk" inputmode="decimal" placeholder="Contoh: 3.75" value="<?= e($v('ipk', $pd['ipk'] ?? '')) ?>" <?= $locked ? 'disabled' : '' ?>>
        <?= field_err($errors, 'ipk') ?>
      </div>

      <div class="field">
        <label>Jumlah SKS Lulus *</label>
        <input class="input" name="sks_lulus" inputmode="numeric" placeholder="Contoh: 110" value="<?= e($v('sks_lulus', $pd['sks_lulus'] ?? '')) ?>" <?= $locked ? 'disabled' : '' ?>>
        <?= field_err($errors, 'sks_lulus') ?>
      </div>
    </div>

    <div class="field">
      <label>Alamat Domisili Rumah / Tempat Tinggal *</label>
      <textarea class="textarea" style="min-height:75px" name="alamat_domisili" placeholder="Masukkan alamat lengkap domisili tempat tinggal Anda saat ini..." <?= $locked ? 'disabled' : '' ?>><?= e($v('alamat_domisili', $pd['alamat_domisili'] ?? '')) ?></textarea>
      <?= field_err($errors, 'alamat_domisili') ?>
      <span class="hint">Diperlukan untuk zonasi penempatan sekolah mitra dan koordinasi kelompok.</span>
    </div>

    <?php if (!$locked): ?>
      <div class="field" style="margin-top:14px">
        <label style="display:flex;gap:8px;align-items:flex-start;font-weight:400">
          <input type="checkbox" name="pernyataan" value="1" <?= $v('pernyataan') ? 'checked' : '' ?> <?= !$isUktLunas ? 'disabled' : '' ?>>
          <span>Saya menyatakan bahwa data yang diisikan adalah benar dan bersedia mengikuti seluruh ketentuan dan tata tertib PLP FITK UIN Siber Syekh Nurjati Cirebon.</span>
        </label>
        <?= field_err($errors, 'pernyataan') ?>
      </div>

      <div class="form-actions">
        <button class="btn btn-outline" name="action" value="draf" type="submit">Simpan Draf</button>
        <button class="btn btn-primary" name="action" value="kirim" type="submit" <?= ($per && $isUktLunas) ? '' : 'disabled' ?>>
          <?= icon('send', 16) ?> Kirim Pendaftaran
        </button>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($pd && !$pt && $pd['status'] !== 'Diterima'): ?>
    <form method="post" data-confirm="Batalkan pendaftaran ini?" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line)">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="batal">
      <button class="btn btn-danger btn-sm" type="submit">Batalkan Pendaftaran</button>
    </form>
  <?php endif; ?>
</div>

<?php old_clear(); page_end();
