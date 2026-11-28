<?php
/**
 * Rekapitulasi & Publikasi Nilai Akhir PLP FITK - SICAGUR+ FITK
 * Sesuai BAB III Penilaian Juknis PLP FITK 2026.
 * Mengelola nilai DPL, Guru Pamong, nilai akhir, predikat resmi, ambang batas kelulusan (>=76), dan publikasi ke mahasiswa.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/rekap_query.php';
guard(ROLE_ADMIN);

$adminId = (int) getCurrentUser()['id'];

// Handle POST actions (Publikasi Nilai)
if (is_post()) {
  csrf_check();
  $act = post('action');
  $ptId = post_int('penempatan_id');

  if ($act === 'toggle_publish') {
    try {
      $pt = q_one("SELECT is_published FROM penempatan WHERE id = ? AND status <> 'Dibatalkan'", [$ptId]);
      if (!$pt)
        throw new RuntimeException('Penempatan tidak ditemukan.');
      $baru = (int) ($pt['is_published'] ?? 0) !== 1;
      if (publikasi_nilai_plp($ptId, $adminId, $baru)) {
        flash('success', $baru ? 'Nilai berhasil dipublikasikan.' : 'Publikasi nilai berhasil dibatalkan.');
      } else {
        flash('warning', 'Status publikasi tidak berubah.');
      }
    } catch (Throwable $e) {
      flash('danger', 'Publikasi tidak dapat diproses: ' . $e->getMessage());
    }
    redirect('rekap.php');
  } elseif ($act === 'publish_all_final') {
    flash('warning', 'Publikasi massal ditunda untuk pemeriksaan rubrik, skala nilai, dan data lama. Gunakan publikasi per mahasiswa setelah validasi.');
    redirect('rekap.php');
  }

}

$q = get('q');
$fs = get('status');
$fl = get_int('lokasi');
$fp = get('prodi');
$fpub = get('pub');

$where = '';
$params = [];
if ($q !== '') {
  $where .= ' AND (u.nama LIKE ? OR m.nim LIKE ?)';
  array_push($params, "%{$q}%", "%{$q}%");
}
if (in_array($fs, ['Lulus', 'Tidak Lulus', 'Belum Final'], true)) {
  $where .= ' AND pt.status_kelulusan = ?';
  $params[] = $fs;
}
if ($fl) {
  $where .= ' AND pt.lokasi_id = ?';
  $params[] = $fl;
}
if ($fp) {
  $where .= ' AND m.program_studi = ?';
  $params[] = $fp;
}
if ($fpub === '1') {
  $where .= ' AND pt.is_published = 1';
} elseif ($fpub === '0') {
  $where .= ' AND pt.is_published = 0';
}

$sql = rekap_base_sql() . $where . ' ORDER BY u.nama';

// Ekspor CSV
if (get('export') === 'csv') {
  $all = q_all($sql, $params);
  while (ob_get_level() > 0) {
    ob_end_clean();
  }
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="rekap-nilai-plp-fitk-' . date('Ymd') . '.csv"');
  $o = fopen('php://output', 'w');
  fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['NIM', 'Nama Mahasiswa', 'Program Studi', 'Sekolah Mitra', 'DPL', 'Guru Pamong', 'Nilai DPL', 'Nilai Pamong', 'Nilai Akhir', 'Predikat', 'Status Kelulusan', 'Status Publikasi', 'Nomor Sertifikat'], ',', '"', "\\");

  foreach ($all as $r) {
    $pred = $r['nilai_akhir'] !== null ? predikat_juknis_2026((float) $r['nilai_akhir'])[0] : '-';
    $cell = fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v;
    fputcsv($o, array_map($cell, [
      $r['nim'],
      $r['nama'],
      $r['program_studi'],
      $r['nama_lokasi'],
      $r['dpl_nama'] ?: '-',
      $r['pamong_nama'] ?: '-',
      $r['nilai_dpl'] !== null ? $r['nilai_dpl'] : '-',
      $r['nilai_pamong'] !== null ? $r['nilai_pamong'] : '-',
      $r['nilai_akhir'] !== null ? $r['nilai_akhir'] : '-',
      $pred,
      $r['status_kelulusan'],
      $r['is_published'] ? 'Dipublikasikan' : 'Belum Dipublikasikan',
      $r['nomor_sertifikat'] ?: '-'
    ]), ',', '"', "\\");
  }
  fclose($o);
  exit;
}

$total = (int) q_val("SELECT COUNT(*) FROM ({$sql}) x", $params);
$pg = paginate($total, 12);
$rows = q_all($sql . " LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

$c = q_one("SELECT SUM(pt.status_kelulusan <> 'Belum Final') lengkap,
                   SUM(pt.status_kelulusan = 'Belum Final') belum,
                   SUM(pt.status_kelulusan = 'Lulus') lulus,
                   SUM(pt.is_published = 1) terbit
            FROM penempatan pt
            JOIN mahasiswa m ON m.id = pt.mahasiswa_id
            WHERE pt.status <> 'Dibatalkan' AND (m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')");

$lokList = q_all("SELECT id, nama_lokasi FROM lokasi WHERE status = 'Aktif' ORDER BY nama_lokasi");
$prodiList = q_all("SELECT DISTINCT nama AS program_studi FROM program_studi WHERE fakultas LIKE '%Tarbiyah%' OR fakultas LIKE '%FITK%' ORDER BY nama ASC");

page_start([
  'title' => 'Rekap & Publikasi Nilai PLP',
  'active' => 'rekap.php',
  'desc' => 'Rekap nilai akhir berdasarkan rubrik aktif, finalisasi penilai, dan status publikasi.',
  'actions' => '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">'
    . '<span class="badge badge-warn">Publikasi massal ditangguhkan untuk audit nilai</span>'
    . '<a class="btn btn-sm btn-outline" href="?' . e(http_build_query(array_filter(['export' => 'csv', 'q' => $q, 'status' => $fs, 'lokasi' => $fl, 'prodi' => $fp, 'pub' => $fpub], fn($v) => $v !== null && $v !== ''))) . '">' . icon('download', 14) . ' Unduh CSV</a>'
    . '</div>'

]);
?>

<div class="alert alert-warning" style="margin-bottom:18px">
  Nilai lama yang sudah dipublikasikan tidak dihitung ulang secara otomatis. Periksa rubrik aktif dan skala nilai
  penilai sebelum publikasi baru. Jika terdapat nilai yang tidak sesuai, batalkan publikasi terlebih dahulu dan lakukan
  pemeriksaan penilaian melalui proses resmi.
</div>

<div class="stats s4">
  <?= stat_card('Nilai Lengkap & Final', (string) (int) ($c['lengkap'] ?? 0), ((int) ($c['lulus'] ?? 0)) . ' memenuhi ambang lulus (≥ 76)', 'chart') ?>
  <?= stat_card('Menunggu Penilaian', (string) (int) ($c['belum'] ?? 0), 'DPL atau Pamong belum finalisasi', 'clock', 'gold') ?>
  <?= stat_card('Sudah Dipublikasikan', (string) (int) ($c['terbit'] ?? 0), 'Dapat dilihat oleh mahasiswa', 'checks', 'blue') ?>
  <?= stat_card('Ambang Referensi', '≥ 76.0 (B)', 'Ambang sebenarnya mengikuti rubrik aktif', 'award') ?>
</div>

<form class="toolbar" method="get">
  <div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>"
      placeholder="Cari NIM atau nama mahasiswa"></div>
  <select class="select" name="prodi">
    <option value="">Semua Program Studi</option>
    <?php foreach ($prodiList as $p): ?>
      <option value="<?= e($p['program_studi']) ?>" <?= $fp === $p['program_studi'] ? 'selected' : '' ?>>
        <?= e($p['program_studi']) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <select class="select" name="status">
    <option value="">Semua status kelulusan</option>
    <option value="Lulus" <?= $fs === 'Lulus' ? 'selected' : '' ?>>Lulus (≥ 76)</option>
    <option value="Tidak Lulus" <?= $fs === 'Tidak Lulus' ? 'selected' : '' ?>>Tidak Lulus (< 76)</option>
    <option value="Belum Final" <?= $fs === 'Belum Final' ? 'selected' : '' ?>>Belum Final</option>
  </select>
  <select class="select" name="pub">
    <option value="">Semua publikasi</option>
    <option value="1" <?= $fpub === '1' ? 'selected' : '' ?>>Sudah Dipublikasikan</option>
    <option value="0" <?= $fpub === '0' ? 'selected' : '' ?>>Belum Dipublikasikan</option>
  </select>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button>
  <?php if ($q || $fs || $fl || $fp || $fpub !== null): ?>
    <a href="rekap.php" class="btn btn-outline">Reset</a>
  <?php endif; ?>
</form>

<div class="card">
  <?= card_head('Rekapitulasi Nilai Akhir PLP Mahasiswa', 'Berdasarkan Juknis FITK 2026: Nilai DPL + Nilai Pamong', 'award') ?>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('chart', 30) ?>
      <h3>Belum ada data nilai</h3>
      <p>Data rekapitulasi akan muncul setelah mahasiswa ditempatkan dan dinilai oleh pembimbing.</p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Mahasiswa & Prodi</th>
            <th>Sekolah Mitra</th>
            <th style="text-align:center;">Nilai DPL</th>
            <th style="text-align:center;">Nilai Pamong</th>
            <th style="text-align:center;">Nilai Akhir</th>
            <th style="text-align:center;">Predikat</th>
            <th style="text-align:center;">Status</th>
            <th style="text-align:center;">Publikasi</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $hasFinal = $r['nilai_akhir'] !== null;
            $pred = $hasFinal ? predikat_juknis_2026((float) $r['nilai_akhir']) : null;
            ?>
            <tr>
              <td>
                <strong style="color:var(--primary);"><?= e($r['nama']) ?></strong>
                <span class="sub" style="display:block; font-size:0.8rem;"><?= e($r['nim']) ?> ·
                  <?= e($r['program_studi']) ?></span>
              </td>
              <td>
                <span><?= e($r['nama_lokasi']) ?></span>
                <span class="sub" style="display:block; font-size:0.8rem;">DPL: <?= e($r['dpl_nama'] ?: '-') ?></span>
              </td>
              <td style="text-align:center;">
                <?= $r['nilai_dpl'] !== null ? '<strong>' . number_format((float) $r['nilai_dpl'], 1) . '</strong>' : '<span class="sub">Draf/Belum</span>' ?>
              </td>
              <td style="text-align:center;">
                <?= $r['nilai_pamong'] !== null ? '<strong>' . number_format((float) $r['nilai_pamong'], 1) . '</strong>' : '<span class="sub">Draf/Belum</span>' ?>
              </td>
              <td style="text-align:center;">
                <?php if ($hasFinal): ?>
                  <strong
                    style="font-size:1.05rem; color:var(--primary);"><?= number_format((float) $r['nilai_akhir'], 1) ?></strong>
                <?php else: ?>
                  <span class="sub">Menunggu</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center;">
                <?php if ($pred): ?>
                  <span class="badge badge-info" style="font-weight:700;"><?= $pred[0] ?></span>
                <?php else: ?>
                  <span class="sub">-</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center;">
                <?= badge($r['status_kelulusan']) ?>
              </td>
              <td style="text-align:center;">
                <form method="POST" action="rekap.php" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_publish">
                  <input type="hidden" name="penempatan_id" value="<?= $r['pt_id'] ?>">
                  <?php if ($hasFinal || $r['is_published']): ?>
                    <button type="submit" class="badge <?= $r['is_published'] ? 'badge-ok' : 'badge-warn' ?>"
                      style="cursor:pointer; border:none;" title="Periksa rubrik sebelum publikasi atau batalkan publikasi">
                      <?= $r['is_published'] ? '✓ Dipublikasikan' : 'Publikasikan' ?>
                    </button>
                  <?php else: ?>
                    <span class="badge" title="Nilai belum final lengkap">Belum Lengkap</span>
                  <?php endif; ?>
                </form>
              </td>
              <td style="text-align:right;">
                <a href="rekap_detail.php?id=<?= $r['pt_id'] ?>" class="btn btn-sm btn-outline">Rincian</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="tbl-foot">
      <span>Menampilkan <?= count($rows) ?> dari <?= $total ?> mahasiswa · Nilai akhir hanya dihitung setelah DPL & Guru
        Pamong melakukan finalisasi</span>
      <?= pager_html($pg) ?>
    </div>
  <?php endif; ?>
</div>

<?php page_end(); ?>