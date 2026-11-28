<?php
/** Form penilaian Juknis PLP untuk DPL dan Guru Pamong. */
$user = getCurrentUser();
$errors = [];
$rows = mahasiswa_bimbingan($COL, $profId);
$selId = is_post() ? post_int('pt') : get_int('pt');
$sel = null;
foreach ($rows as $row) {
  if ((int) $row['pt_id'] === $selId) {
    $sel = $row;
    break;
  }
}
$pnMap = [];
foreach (q_all("SELECT pn.* FROM penilaian pn JOIN penempatan pt ON pt.id=pn.penempatan_id WHERE pt.{$COL}=? AND pn.jenis_penilai=?", [$profId, $JENIS]) as $pnRow) {
  $pnMap[(int) $pnRow['penempatan_id']] = $pnRow;
}
$pn = $sel ? ($pnMap[$selId] ?? null) : null;
$rubrik = null;
$struktur = [];
$indikatorIds = [];
$nilaiTersimpan = [];
$pesanRubrik = '';
if ($sel) {
  try {
    $rubrik = ambil_rubrik_aktif($sel['program_studi']);
    $struktur = ambil_struktur_rubrik((int) $rubrik['id']);
    foreach ($struktur as $aspek) {
      foreach ($aspek['komponen'] as $komponen) {
        foreach ($komponen['indikator'] as $indikator) {
          $indikatorIds[(int) $indikator['id']] = true;
        }
      }
    }
    if (!$indikatorIds)
      $pesanRubrik = 'Rubrik aktif belum mempunyai indikator. Hubungi Administrator.';
    if ($pn) {
      foreach (q_all('SELECT indikator_id, skor FROM penilaian_nilai_indikator WHERE penilaian_id=?', [(int) $pn['id']]) as $n) {
        $nilaiTersimpan[(int) $n['indikator_id']] = (float) $n['skor'] == (int) $n['skor'] ? (int) $n['skor'] : (float) $n['skor'];
      }
    }
  } catch (Throwable $ex) {
    error_log('[FORM_PENILAIAN] ' . $ex->getMessage());
    $pesanRubrik = 'Rubrik belum tersedia atau tabel penilaian belum siap. Periksa konfigurasi rubrik dan migrasi database.';
  }
}
$inputNilai = $nilaiTersimpan;
$catatan = $pn['catatan'] ?? '';
$final = $pn && $pn['status'] === 'Final';
if (is_post()) {
  csrf_check();
  if (!$sel) {
    $errors['_'] = 'Mahasiswa tidak termasuk daftar bimbingan Anda.';
  } elseif ($final) {
    $errors['_'] = 'Nilai sudah final dan tidak dapat diubah.';
  } elseif (!$rubrik || $pesanRubrik) {
    $errors['_'] = $pesanRubrik ?: 'Rubrik belum siap.';
  } else {
    $status = post('action') === 'final' ? 'Final' : 'Draf';
    $raw = $_POST['nilai'] ?? [];
    if (!is_array($raw))
      $raw = [];
    $inputNilai = [];
    foreach ($indikatorIds as $id => $_unused) {
      $v = trim((string) ($raw[$id] ?? ''));
      if ($v === '') {
        $inputNilai[$id] = '';
        continue;
      }
      $v = str_replace(',', '.', $v);
      if (!is_numeric($v) || (float) $v < 1 || (float) $v > 4) {
        $errors['_'] = 'Skor indikator harus antara 1 dan 4.';
      } else {
        $inputNilai[$id] = round((float) $v, 2);
      }
    }
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    if (mb_strlen($catatan) > 1000)
      $errors['_'] = 'Catatan maksimal 1000 karakter.';
    if ($status === 'Draf' && !count(array_filter($inputNilai, fn($v) => $v !== ''))) {
      $errors['_'] = 'Isi minimal satu indikator untuk menyimpan draf.';
    }
    if ($status === 'Final' && count(array_filter($inputNilai, fn($v) => $v !== '')) !== count($indikatorIds)) {
      $errors['_'] = 'Semua indikator harus diisi sebelum finalisasi.';
    }
    if (!$errors) {
      $result = simpan_penilaian_juknis($selId, (int) $user['id'], $JENIS, $inputNilai, $catatan, $status);
      if (!empty($result['ok'])) {
        flash('success', $status === 'Final' ? 'Nilai penilai berhasil difinalisasi. Nilai akhir PLP belum otomatis menjadi nilai resmi.' : 'Draf penilaian berhasil disimpan.');
        redirect($activeFile . '?pt=' . $selId);
      }
      $errors['_'] = $result['error'] ?? 'Gagal menyimpan penilaian.';
    }
  }
}
page_start([
  'title' => 'Penilaian ' . $JENIS,
  'active' => $activeFile,
  'desc' => 'Penilaian indikator sesuai struktur rubrik Juknis PLP FITK 2026.'
]);
?>
<div class="alert alert-info" style="margin-bottom:16px">
  Bobot rubrik di database masih memerlukan pengesahan fakultas. Nilai yang diisikan adalah nilai penilai; bukan
  otomatis nilai akhir PLP resmi.
</div>

<div class="grid g-main">
  <div class="card">
    <?= card_head('Mahasiswa Bimbingan', count($rows) . ' mahasiswa terdaftar', 'users') ?>

    <?php if (!$rows): ?>
      <div class="empty">
        <h3>Belum Ada Mahasiswa Bimbingan</h3>
        <p>Mahasiswa akan tampil setelah Administrator menetapkan penugasan pembimbing.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Lokasi PLP</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
              $rid = (int) $r['pt_id'];
              $statusNilai = $pnMap[$rid]['status'] ?? 'Belum Dinilai';
              ?>
              <tr>
                <td>
                  <strong>
                    <?= e($r['nama']) ?>
                  </strong>
                  <span class="sub">
                    <?= e($r['nim']) ?> ·
                    <?= e($r['program_studi']) ?>
                  </span>
                </td>
                <td>
                  <?= e($r['nama_lokasi'] ?? '-') ?>
                </td>
                <td>
                  <?= badge($statusNilai) ?>
                </td>
                <td>
                  <a class="btn btn-outline btn-sm" href="<?= e($activeFile) ?>?pt=<?= $rid ?>">
                    <?= $rid === $selId ? 'Dipilih' : 'Beri Nilai' ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <?php if (!$sel): ?>
      <?= card_head('Formulir Penilaian', 'Pilih mahasiswa terlebih dahulu', 'star') ?>
      <div class="empty">
        <h3>Pilih Mahasiswa</h3>
        <p>Pilih tombol Beri Nilai pada daftar mahasiswa untuk membuka rubrik penilaian.</p>
      </div>
    <?php else: ?>
      <?= card_head('Formulir Penilaian ' . $JENIS, $sel['nama'] . ' · ' . $sel['nim'], 'star') ?>

      <p class="hint" style="margin-bottom:16px">
        Status:
        <?= badge($pn['status'] ?? 'Belum Dinilai') ?>
      </p>

      <?php if ($errors): ?>
        <div class="alert alert-danger" style="margin-bottom:16px">
          <?= e(implode(' ', array_values($errors))) ?>
        </div>
      <?php endif; ?>

      <?php if ($pesanRubrik): ?>
        <div class="alert alert-info">
          <?= e($pesanRubrik) ?>
        </div>
      <?php elseif (!$rubrik): ?>
        <div class="alert alert-info">
          Rubrik penilaian belum tersedia.
        </div>
      <?php else: ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="pt" value="<?= (int) $selId ?>">

          <?php foreach ($struktur as $aspek): ?>
            <div style="margin-bottom:24px">
              <h3 style="margin-bottom:12px">
                <?= e($aspek['nama_aspek']) ?>
              </h3>

              <?php foreach ($aspek['komponen'] as $komponen): ?>
                <div style="margin-bottom:18px">
                  <h4 style="margin-bottom:10px">
                    <?= e($komponen['nama_komponen']) ?>
                  </h4>

                  <?php foreach ($komponen['indikator'] as $indikator): ?>
                    <?php
                    $iid = (int) $indikator['id'];
                    $skor = $inputNilai[$iid] ?? '';
                    ?>

                    <div class="field" style="margin-bottom:12px">
                      <label for="nilai_<?= $iid ?>">
                        <?= e($indikator['nama_indikator']) ?>
                      </label>

                      <select class="select" id="nilai_<?= $iid ?>" name="nilai[<?= $iid ?>]" <?= $final ? 'disabled' : '' ?>
                        >
                        <option value="">Pilih skor</option>

                        <?php for ($n = 1; $n <= 4; $n++): ?>
                          <option value="<?= $n ?>" <?= ($skor !== '' && (float) $skor == (float) $n) ? 'selected' : '' ?>>
                            <?= $n ?>
                          </option>
                        <?php endfor; ?>

                        <?php if ($skor !== '' && is_numeric($skor) && (float) $skor >= 1 && (float) $skor <= 4 && (float) $skor != (int) $skor): ?>
                          <option value="<?= e((string) (float) $skor) ?>" selected>
                            <?= e((string) (float) $skor) ?>
                          </option>
                        <?php endif; ?>
                      </select>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>

          <div class="field" style="margin-bottom:16px">
            <label for="catatan">Catatan Pembimbing</label>
            <textarea class="textarea" id="catatan" name="catatan" maxlength="1000" rows="4"
              placeholder="Tuliskan catatan penilaian mahasiswa..." <?= $final ? 'disabled' : '' ?>
                ><?= e($catatan) ?></textarea>
          </div>

          <?php if ($final): ?>
            <div class="alert alert-info">
              Penilaian sudah final dan tidak dapat diubah.
            </div>
          <?php else: ?>
            <div class="form-actions" style="display:flex;gap:12px;flex-wrap:wrap">
              <button class="btn btn-outline" type="submit" name="action" value="draft">
                <?= icon('save', 16) ?> Simpan Draf
              </button>

              <button class="btn btn-primary" type="submit" name="action" value="final"
                onclick="return confirm('Finalisasi penilaian? Nilai yang sudah final tidak dapat diubah.')">
                <?= icon('check', 16) ?> Finalisasi Penilaian
              </button>
            </div>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php page_end(); ?>