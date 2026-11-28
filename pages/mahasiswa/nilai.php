<?php
/**
 * Nilai & Rekap Nilai Mahasiswa — SICAGUR+ FITK
 * Terintegrasi dengan Rubrik Penilaian Resmi Juknis PLP FITK 2026.
 * Mengambil data aspek, indikator, nilai DPL, Guru Pamong, dan publikasi resmi dari database.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';

$m = mhs_guard('nilai.php');
$pt = mhs_penempatan((int) $m['id']);

page_start([
  'title' => 'Nilai & Rekap Nilai',
  'active' => 'nilai.php',
  'desc' => 'Rincian evaluasi setiap aspek penilaian dan nilai akhir PLP Anda.',
  'actions' => $pt ? '<button class="btn btn-outline no-print" onclick="window.print()">' . icon('download', 16) . ' Unduh Rekap</button>' : ''
]);

if (!$pt) {
  echo '<div class="card"><div class="empty">' . icon('chart', 32) . '<h3>Belum ada penempatan</h3><p>Nilai evaluasi akan tersedia setelah Anda resmi ditempatkan pada sekolah mitra dan penilaian dilakukan oleh DPL dan Guru Pamong.</p></div></div>';
  page_end();
  exit;
}

$ptId = (int) $pt['id'];
$isPublished = !empty($pt['is_published']);
$statusKelulusan = $pt['status_kelulusan'] ?? 'Belum Final';
$isFinal = ($statusKelulusan !== 'Belum Final');
$isResmi = ($isPublished && $isFinal);

// Ambil struktur rubrik aktif dari database (berdasarkan program studi mahasiswa)
$rubrik = null;
$struktur = [];
try {
  $rubrik = ambil_rubrik_aktif($m['program_studi'] ?? null);
  if ($rubrik) {
    $struktur = ambil_struktur_rubrik((int) $rubrik['id']);
  }
} catch (\Throwable $e) {
  error_log('[NILAI_MHS_RUBRIK] ' . $e->getMessage());
  $rubrik = null;
  $struktur = [];
}

$ambangLulus = $rubrik ? (float) $rubrik['ambang_lulus'] : (defined('NILAI_LULUS') ? NILAI_LULUS : 76.0);
$bobotDplGlobal = $rubrik ? (float) $rubrik['bobot_dpl'] : (defined('BOBOT_NILAI') ? (BOBOT_NILAI['DPL'] * 100) : 50.0);
$bobotPamongGlobal = $rubrik ? (float) $rubrik['bobot_pamong'] : (defined('BOBOT_NILAI') ? (BOBOT_NILAI['Guru Pamong'] * 100) : 50.0);

// Ambil data evaluasi penilaian dari database
$penilaianRows = q_all("SELECT * FROM penilaian WHERE penempatan_id = ? ORDER BY jenis_penilai ASC", [$ptId]);
$penilaianMap = [];
foreach ($penilaianRows as $pn) {
  $penilaianMap[$pn['jenis_penilai']] = $pn;
}

$pnDpl = $penilaianMap['DPL'] ?? null;
$pnPamong = $penilaianMap['Guru Pamong'] ?? null;

$dplFinal = ($pnDpl && $pnDpl['status'] === 'Final');
$pamongFinal = ($pnPamong && $pnPamong['status'] === 'Final');

// Nilai resmi yang ditampilkan (hanya jika sudah dipublikasikan)
$nilaiTampil = [
  'DPL' => ($isPublished && $dplFinal) ? (float) $pnDpl['nilai'] : null,
  'Guru Pamong' => ($isPublished && $pamongFinal) ? (float) $pnPamong['nilai'] : null,
];

// Cek Sertifikat (hanya berlaku jika status kelulusan final dan telah dipublikasikan)
$sert = $isPublished
  ? q_one("SELECT * FROM sertifikat WHERE penempatan_id = ? AND status = 'Terbit' LIMIT 1", [$ptId])
  : null;

// Susun rincian baris evaluasi per penilai dan per aspek/komponen
$rows = [];
$penilaiConfig = [
  'Guru Pamong' => [
    'label' => 'Guru Pamong',
    'pn' => $pnPamong,
    'bobot_global' => $bobotPamongGlobal
  ],
  'DPL' => [
    'label' => 'Dosen Pembimbing',
    'pn' => $pnDpl,
    'bobot_global' => $bobotDplGlobal
  ]
];

foreach ($penilaiConfig as $jenisKey => $pCfg) {
  $pnItem = $pCfg['pn'];
  $bobotPenilai = $pCfg['bobot_global'];
  $penilaiLabel = $pCfg['label'];
  $itemFinal = ($pnItem && $pnItem['status'] === 'Final');

  $detailFound = false;

  if ($pnItem) {
    // 1. Cek rincian skor indikator Juknis 2026 (penilaian_nilai_indikator)
    $aspekScores = q_all("
      SELECT ra.id AS aspek_id, ra.nama_aspek, ra.bobot_persen,
             AVG(pni.skor) AS rata_skor,
             COUNT(pni.id) AS jml_indikator
      FROM rubrik_aspek ra
      JOIN rubrik_indikator ri ON ri.aspek_id = ra.id
      JOIN penilaian_nilai_indikator pni ON pni.indikator_id = ri.id
      WHERE pni.penilaian_id = ?
      GROUP BY ra.id, ra.nama_aspek, ra.bobot_persen, ra.urutan
      ORDER BY ra.urutan ASC
    ", [$pnItem['id']]);

    if (!empty($aspekScores)) {
      $detailFound = true;
      foreach ($aspekScores as $aspRow) {
        $bobotAsp = (float) $aspRow['bobot_persen'];
        $rata4 = (float) $aspRow['rata_skor'];
        $skor100 = round(($rata4 / 4.0) * 100.0, 2);
        $kontribusi = round($skor100 * ($bobotAsp / 100.0) * ($bobotPenilai / 100.0), 2);

        $rows[] = [
          'komp' => $aspRow['nama_aspek'],
          'penilai' => $penilaiLabel,
          'bobot' => $bobotAsp,
          'nilai' => $isResmi ? $skor100 : null,
          'kontribusi' => $isResmi ? $kontribusi : null,
          'status_badge' => $isResmi
            ? badge('Tersedia', 'ok')
            : ($itemFinal ? badge('Menunggu Publikasi', 'blue') : badge('Draf', 'warn'))
        ];
      }
    }

    // 2. Fallback: Cek penilaian_detail jika data tersimpan dalam format komponen
    if (!$detailFound) {
      $detRows = q_all("SELECT komponen, bobot, nilai FROM penilaian_detail WHERE penilaian_id = ? ORDER BY id ASC", [$pnItem['id']]);
      if (!empty($detRows)) {
        $detailFound = true;
        foreach ($detRows as $det) {
          $bobotKomp = (float) $det['bobot'];
          $nilaiKomp = (float) $det['nilai'];
          $kontribusi = round($nilaiKomp * ($bobotKomp / 100.0) * ($bobotPenilai / 100.0), 2);

          $rows[] = [
            'komp' => $det['komponen'],
            'penilai' => $penilaiLabel,
            'bobot' => $bobotKomp,
            'nilai' => $isResmi ? $nilaiKomp : null,
            'kontribusi' => $isResmi ? $kontribusi : null,
            'status_badge' => $isResmi
              ? badge('Tersedia', 'ok')
              : ($itemFinal ? badge('Menunggu Publikasi', 'blue') : badge('Draf', 'warn'))
          ];
        }
      }
    }
  }

  // 3. Fallback: Jika belum ada data nilai rinci dari penilai ini, tampilkan template aspek rubrik
  if (!$detailFound) {
    if (!empty($struktur)) {
      foreach ($struktur as $asp) {
        $rows[] = [
          'komp' => $asp['nama_aspek'],
          'penilai' => $penilaiLabel,
          'bobot' => (float) $asp['bobot_persen'],
          'nilai' => null,
          'kontribusi' => null,
          'status_badge' => badge('Belum dinilai', 'muted')
        ];
      }
    } else {
      $rows[] = [
        'komp' => 'Evaluasi ' . $penilaiLabel,
        'penilai' => $penilaiLabel,
        'bobot' => $bobotPenilai,
        'nilai' => null,
        'kontribusi' => null,
        'status_badge' => badge('Belum dinilai', 'muted')
      ];
    }
  }
}

// Format teks status kelulusan
$statusTeks = $isResmi ? $statusKelulusan : ($isPublished ? 'Menunggu Penilaian' : 'Belum Final');
$statusSubteks = 'Batas lulus ≥ ' . $ambangLulus;
if ($isResmi) {
  $statusSubteks = ($statusKelulusan === 'Lulus') ? 'Dinyatakan Lulus PLP' : 'Belum memenuhi batas lulus';
} elseif ($dplFinal && $pamongFinal && !$isPublished) {
  $statusTeks = 'Menunggu Publikasi';
  $statusSubteks = 'Penilaian final menunggu pengesahan Admin';
}
?>

<div class="stats s4">
  <?= stat_card(
    'Nilai DPL',
    $nilaiTampil['DPL'] !== null ? e(nilai_fmt($nilaiTampil['DPL'])) : ($dplFinal && !$isPublished ? 'Menunggu' : ($pnDpl && $pnDpl['status'] === 'Draf' ? 'Draf' : 'Belum dinilai')),
    $nilaiTampil['DPL'] !== null ? 'Predikat ' . predikat_juknis_2026($nilaiTampil['DPL'])[0] : ($dplFinal && !$isPublished ? 'Menunggu publikasi' : 'Dosen Pembimbing'),
    'star'
  ) ?>

  <?= stat_card(
    'Nilai Guru Pamong',
    $nilaiTampil['Guru Pamong'] !== null ? e(nilai_fmt($nilaiTampil['Guru Pamong'])) : ($pamongFinal && !$isPublished ? 'Menunggu' : ($pnPamong && $pnPamong['status'] === 'Draf' ? 'Draf' : 'Belum dinilai')),
    $nilaiTampil['Guru Pamong'] !== null ? 'Predikat ' . predikat_juknis_2026($nilaiTampil['Guru Pamong'])[0] : ($pamongFinal && !$isPublished ? 'Menunggu publikasi' : 'Guru Pamong Sekolah'),
    'star',
    'blue'
  ) ?>

  <?= stat_card(
    'Nilai Akhir',
    $isResmi && $pt['nilai_akhir'] !== null ? e(nilai_fmt($pt['nilai_akhir'])) : ($dplFinal && $pamongFinal && !$isPublished ? 'Menunggu' : 'Belum final'),
    $isResmi && $pt['nilai_akhir'] !== null ? 'Predikat ' . predikat_juknis_2026((float) $pt['nilai_akhir'])[0] : ($dplFinal && $pamongFinal && !$isPublished ? 'Menunggu publikasi resmi' : 'Menunggu kedua penilai'),
    'award',
    'gold'
  ) ?>

  <?= stat_card(
    'Status Kelulusan',
    e($statusTeks),
    e($statusSubteks),
    $statusTeks === 'Lulus' ? 'check-circle' : 'award',
    $statusTeks === 'Lulus' ? 'green' : 'gold'
  ) ?>
</div>

<div class="card">
  <?= card_head(
    'Rekap Nilai PLP',
    $rubrik ? 'Berdasarkan ' . e($rubrik['nama_rubrik']) . ' (Standar Juknis FITK 2026)' : 'Rincian aspek evaluasi PLP',
    'chart'
  ) ?>

  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Aspek / Komponen</th>
          <th>Penilai</th>
          <th style="text-align:center;">Bobot Aspek</th>
          <th style="text-align:right;">Nilai</th>
          <th style="text-align:right;">Kontribusi</th>
          <th style="text-align:center;">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><strong><?= e($r['komp']) ?></strong></td>
            <td><?= e($r['penilai']) ?></td>
            <td style="text-align:center;"><?= (float) $r['bobot'] ?>%</td>
            <td style="text-align:right; font-weight:600;"><?= $r['nilai'] !== null ? e(nilai_fmt($r['nilai'])) : '-' ?></td>
            <td style="text-align:right;"><?= $r['kontribusi'] !== null ? e(nilai_fmt($r['kontribusi'])) : '-' ?></td>
            <td style="text-align:center;"><?= $r['status_badge'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="callout" style="margin-top:16px; background:var(--info-bg); color:#174d94;">
    <?= icon('help', 18) ?>
    <div>
      <b>Informasi & Kebijakan Penilaian:</b><br>
      <?php if ($isResmi): ?>
        Nilai akhir telah disahkan dan dipublikasikan resmi oleh Administrator FITK. Bobot penilaian: DPL <?= (float) $bobotDplGlobal ?>% dan Guru Pamong <?= (float) $bobotPamongGlobal ?>%.
      <?php elseif ($dplFinal && $pamongFinal && !$isPublished): ?>
        DPL dan Guru Pamong telah menyelesaikan penilaian final. Nilai resmi akan tampil setelah diverifikasi dan dipublikasikan oleh Administrator.
      <?php else: ?>
        Nilai akhir PLP akan dihitung dan dipublikasikan setelah DPL dan Guru Pamong sama-sama menyimpan penilaian berstatus Final serta disahkan oleh Administrator.
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <?= card_head('Sertifikat PLP', $sert ? 'Nomor ' . e($sert['nomor_sertifikat']) : 'Belum diterbitkan', 'award') ?>
  <?php if ($sert): ?>
    <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
      <div>
        <p style="margin:0 0 4px; font-weight:600; color:var(--text);">Sertifikat Kelulusan PLP Resmi Telah Terbit</p>
        <span class="hint" style="margin:0;">Tanggal Terbit: <?= tgl($sert['tanggal_terbit'], 'long') ?> · Nomor: <b><?= e($sert['nomor_sertifikat']) ?></b></span>
      </div>
      <a class="btn btn-primary" target="_blank" rel="noopener" href="../sertifikat_cetak.php?id=<?= $ptId ?>">
        <?= icon('printer', 16) ?> Unduh / Cetak Sertifikat
      </a>
    </div>
  <?php else: ?>
    <p class="hint" style="margin:0">
      <?php if ($isResmi && $statusKelulusan === 'Lulus'): ?>
        Anda dinyatakan lulus PLP. Sertifikat sedang dalam proses penerbitan dan penandatanganan oleh Pimpinan Fakultas / Administrator.
      <?php elseif ($isResmi && $statusKelulusan === 'Tidak Lulus'): ?>
        Nilai akhir belum memenuhi ambang batas kelulusan (minimal <?= $ambangLulus ?>).
      <?php else: ?>
        Sertifikat kelulusan PLP akan diterbitkan setelah seluruh penilaian final dipublikasikan resmi oleh Administrator dan dinyatakan Lulus.
      <?php endif; ?>
    </p>
  <?php endif; ?>
</div>

<?php page_end();
