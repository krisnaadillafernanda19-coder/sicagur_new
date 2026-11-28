<?php
/**
 * Konfigurasi Rubrik & Bobot Penilaian PLP FITK - SICAGUR+ FITK
 * Berdasarkan BAB III Juknis PLP FITK 2026.
 * Mengatur bobot DPL, Guru Pamong, bobot 5 aspek kompetensi, ambang kelulusan, dan rubrik khusus prodi.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$errors = [];
$action = post('action') ?: get('action');
$rubrikId = get_int('id', 1);

// Handle POST actions
if (is_post()) {
    csrf_check();
    $act = post('action');

    if ($act === 'save_bobot_global') {
        $rid = post_int('rubrik_id');
        $bobotDPL = (float)post('bobot_dpl');
        $bobotPamong = (float)post('bobot_pamong');
        $ambangLulus = (float)post('ambang_lulus', 76.0);
        $skalaMaks = (float)post('skala_maks', 4.0);

        // Validasi total bobot penilai harus 100%
        if (abs(($bobotDPL + $bobotPamong) - 100.0) > 0.01) {
            flash('danger', "Total pembobotan DPL ({$bobotDPL}%) dan Guru Pamong ({$bobotPamong}%) harus tepat berjumlah 100%.");
        } else {
            q("UPDATE rubrik_penilaian SET bobot_dpl = ?, bobot_pamong = ?, ambang_lulus = ?, skala_maks = ? WHERE id = ?",
              [$bobotDPL, $bobotPamong, $ambangLulus, $skalaMaks, $rid]);
            flash('success', 'Konfigurasi bobot penilai dan ambang kelulusan berhasil diperbarui.');
        }
        redirect('rubrik.php?id=' . $rid);
    } elseif ($act === 'save_bobot_aspek') {
        $rid = post_int('rubrik_id');
        $aspekBobot = post('aspek_bobot'); // array of [aspek_id => bobot]
        $totalAspek = 0.0;

        if (is_array($aspekBobot)) {
            foreach ($aspekBobot as $aspId => $b) {
                $totalAspek += (float)$b;
            }

            if (abs($totalAspek - 100.0) > 0.01) {
                flash('danger', "Total bobot seluruh aspek harus tepat 100% (saat ini total: {$totalAspek}%). Periksa kembali angka yang dimasukkan.");
            } else {
                foreach ($aspekBobot as $aspId => $b) {
                    q("UPDATE rubrik_aspek SET bobot_persen = ? WHERE id = ? AND rubrik_id = ?", [(float)$b, (int)$aspId, $rid]);
                }
                flash('success', 'Bobot aspek penilaian berhasil disimpan dan disahkan.');
            }
        }
        redirect('rubrik.php?id=' . $rid);
    } elseif ($act === 'tambah_indikator') {
        $rid = post_int('rubrik_id');
        $aspekId = post_int('aspek_id');
        $kompId = post_int('komponen_id') ?: null;
        $nomor = trim(post('nomor', '1'));
        $namaInd = trim(post('nama_indikator'));

        if (!empty($namaInd) && $aspekId > 0) {
            q("INSERT INTO rubrik_indikator (aspek_id, komponen_id, nomor, nama_indikator) VALUES (?, ?, ?, ?)",
              [$aspekId, $kompId, $nomor, $namaInd]);
            flash('success', 'Indikator penilaian baru berhasil ditambahkan.');
        }
        redirect('rubrik.php?id=' . $rid);
    } elseif ($act === 'hapus_indikator') {
        $rid = post_int('rubrik_id');
        $iid = post_int('indikator_id');
        q("DELETE FROM rubrik_indikator WHERE id = ?", [$iid]);
        flash('success', 'Indikator berhasil dihapus.');
        redirect('rubrik.php?id=' . $rid);
    }
}

// Ambil Semua Master Rubrik
$allRubrik = q_all("SELECT * FROM rubrik_penilaian ORDER BY id ASC");
$activeRubrik = q_one("SELECT * FROM rubrik_penilaian WHERE id = ?", [$rubrikId]) ?: ($allRubrik[0] ?? null);

$struktur = $activeRubrik ? ambil_struktur_rubrik((int)$activeRubrik['id']) : [];

page_start(['title' => 'Konfigurasi Rubrik Penilaian', 'active' => 'rubrik.php', 'desc' => 'Pengaturan bobot DPL, bobot Guru Pamong, 5 aspek kompetensi Juknis 2026, dan indikator penilaian dinamis.']);
?>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
  <div class="tabs" style="margin-bottom:0;">
    <?php foreach ($allRubrik as $rb): ?>
      <a href="?id=<?= $rb['id'] ?>" class="<?= $rb['id'] == $activeRubrik['id'] ? 'active' : '' ?>">
        <?= e($rb['nama_rubrik']) ?> <?= $rb['program_studi'] ? '(' . e($rb['program_studi']) . ')' : '(Umum)' ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($activeRubrik): ?>
<div class="grid g-main2" style="margin-bottom: 24px;">
  <!-- Panel 1: Konfigurasi Bobot Penilai & Ambang Kelulusan -->
  <div class="card">
    <?= card_head('Bobot Penilai & Ambang Kelulusan', 'Bobot penilai perlu pengesahan resmi fakultas', 'award') ?>
    <div style="padding: 16px 20px;">
      <form method="POST" action="rubrik.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_bobot_global">
        <input type="hidden" name="rubrik_id" value="<?= $activeRubrik['id'] ?>">

        <div class="grid" style="grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
          <div>
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Bobot DPL (%) *</label>
            <input type="number" step="0.1" name="bobot_dpl" value="<?= (float)$activeRubrik['bobot_dpl'] ?>" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <small style="color:var(--muted);">Nilai contoh; bobot resmi perlu disahkan fakultas</small>
          </div>
          <div>
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Bobot Guru Pamong (%) *</label>
            <input type="number" step="0.1" name="bobot_pamong" value="<?= (float)$activeRubrik['bobot_pamong'] ?>" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <small style="color:var(--muted);">Nilai contoh; bobot resmi perlu disahkan fakultas</small>
          </div>
        </div>

        <div class="grid" style="grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 16px;">
          <div>
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Ambang Batas Nilai Kelulusan *</label>
            <input type="number" step="0.1" name="ambang_lulus" value="<?= (float)$activeRubrik['ambang_lulus'] ?>" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <small style="color:var(--muted);">Juknis hal. 19 & 50: Minimal Nilai B (76.0 - 80.0)</small>
          </div>
          <div>
            <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Skala Skor Indikator</label>
            <input type="number" step="0.1" name="skala_maks" value="<?= (float)$activeRubrik['skala_maks'] ?>" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <small style="color:var(--muted);">Skala contoh sistem; pastikan sesuai Jurnal PLP resmi</small>
          </div>
        </div>

        <div style="padding: 10px 14px; background: #f0fdf4; border-radius: 6px; margin-bottom: 14px; font-size:0.85rem; color:#166534;">
          <strong>Rumus Nilai Akhir PLP:</strong><br>
          <code>NA = (Nilai DPL × <?= (float)$activeRubrik['bobot_dpl'] ?>%) + (Nilai Guru Pamong × <?= (float)$activeRubrik['bobot_pamong'] ?>%)</code>
        </div>

        <button type="submit" class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Simpan Bobot Penilai</button>
      </form>
    </div>
  </div>

  <!-- Panel 2: Pembobotan Aspek Penilaian -->
  <div class="card">
    <?= card_head('Bobot Aspek Penilaian (Wajib 100%)', 'Tentukan proporsi kontribusi nilai tiap aspek', 'star') ?>
    <div style="padding: 16px 20px;">
      <form method="POST" action="rubrik.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_bobot_aspek">
        <input type="hidden" name="rubrik_id" value="<?= $activeRubrik['id'] ?>">

        <div style="display:flex; flex-direction:column; gap:12px; margin-bottom: 16px;">
          <?php $curTotal = 0; foreach ($struktur as $asp): $curTotal += (float)$asp['bobot_persen']; ?>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; background:#f9fafb; border-radius:6px;">
              <span style="font-size:0.9rem; font-weight:600;"><?= e($asp['nama_aspek']) ?></span>
              <div style="display:flex; align-items:center; gap:6px;">
                <input type="number" step="0.1" min="0" max="100" name="aspek_bobot[<?= $asp['id'] ?>]" value="<?= (float)$asp['bobot_persen'] ?>" style="width:75px; padding:6px 8px; border:1px solid var(--line); border-radius:4px; text-align:right; font-weight:700;">
                <span style="font-weight:700;">%</span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-top:1px solid var(--line); margin-bottom:14px;">
          <strong>Total Persentase Aspek:</strong>
          <span class="badge <?= abs($curTotal - 100.0) < 0.01 ? 'badge-ok' : 'badge-danger' ?>" style="font-size:0.92rem;">
            <?= $curTotal ?>% <?= abs($curTotal - 100.0) < 0.01 ? '✓ Valid' : '✗ Tidak 100%' ?>
          </span>
        </div>

        <button type="submit" class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Simpan Bobot Aspek</button>
      </form>
    </div>
  </div>
</div>

<!-- Daftar Rinci Komponen & Indikator (Accordion / Collapsible View) -->
<div class="card">
  <?= card_head('Rincian Komponen & Indikator Penilaian', 'Sesuai Juknis 2026. Indikator tersimpan dinamis di database.', 'database') ?>
  <div style="padding: 16px 20px;">
    <?php foreach ($struktur as $asp): ?>
      <div style="margin-bottom: 20px; border: 1px solid var(--line); border-radius: 8px; overflow:hidden;">
        <div style="background:#eaf1ed; padding:12px 16px; display:flex; justify-content:space-between; align-items:center;">
          <strong style="color:var(--primary); font-size:0.98rem;"><?= e($asp['nomor']) ?>. <?= e($asp['nama_aspek']) ?> (Bobot: <?= (float)$asp['bobot_persen'] ?>%)</strong>
          <span class="badge badge-info"><?= count($asp['komponen']) ?> Komponen</span>
        </div>

        <div style="padding: 12px 16px;">
          <?php foreach ($asp['komponen'] as $komp): ?>
            <div style="margin-bottom: 12px;">
              <strong style="display:block; margin-bottom:6px; font-size:0.9rem; color:#1e293b;">
                <?= $komp['nama_komponen'] !== $asp['nama_aspek'] ? '• ' . e($komp['nama_komponen']) : '• Indikator Kompetensi:' ?>
              </strong>
              <div class="tbl-wrap">
                <table class="tbl" style="font-size:0.86rem;">
                  <thead><tr><th style="width:40px;">No</th><th>Indikator Penilaian</th><th style="width:70px; text-align:right;">Aksi</th></tr></thead>
                  <tbody>
                    <?php foreach ($komp['indikator'] as $ind): ?>
                      <tr>
                        <td><code><?= e($ind['nomor']) ?></code></td>
                        <td><?= e($ind['nama_indikator']) ?></td>
                        <td style="text-align:right;">
                          <form method="POST" action="rubrik.php" onsubmit="return confirm('Hapus indikator ini?');" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="hapus_indikator">
                            <input type="hidden" name="rubrik_id" value="<?= $activeRubrik['id'] ?>">
                            <input type="hidden" name="indikator_id" value="<?= $ind['id'] ?>">
                            <button type="submit" class="lnk" style="color:var(--danger); border:none; background:none; cursor:pointer;">Hapus</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php page_end(); ?>
