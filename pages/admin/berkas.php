<?php
/**
 * Verifikasi Berkas — Mode Terpusat (Per Mahasiswa) & Detail Dokumen
 * Memungkinkan admin memeriksa seluruh berkas mahasiswa dalam satu tampilan form terpadu.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$admin = guard(ROLE_ADMIN);

const STATUS_VERIF = ['Valid', 'Perlu Revisi', 'Ditolak'];
$errors = [];

// Penanganan Form POST
if (is_post()) {
  csrf_check();
  $act = post('action');

  if (in_array($act, ['verifikasi_bundle', 'validasi_semua', 'verifikasi_single'], true)) {
    $pendaftaranId = $act === 'verifikasi_single'
      ? (int) q_val("SELECT pendaftaran_id FROM berkas WHERE id = ?", [post_int('id')])
      : post_int('pendaftaran_id');

    if (!$pendaftaranId) {
      flash('danger', 'Pendaftaran atau berkas tidak ditemukan.');
      redirect('berkas.php');
    }

    $pdo = db();
    try {
      $pdo->beginTransaction();
      $pd = q_one("SELECT id, status FROM pendaftaran WHERE id = ? FOR UPDATE", [$pendaftaranId]);
      if (!$pd || in_array($pd['status'], ['Draf', 'Dibatalkan'], true)) {
        throw new RuntimeException('Pendaftaran tidak dapat diverifikasi pada status ini.');
      }

      $ditempatkan = (int) q_val("SELECT COUNT(*) FROM penempatan WHERE pendaftaran_id = ? AND status <> 'Dibatalkan'", [$pendaftaranId]) > 0;
      $berkas = q_all("SELECT id, jenis_berkas, status_verifikasi FROM berkas WHERE pendaftaran_id = ? FOR UPDATE", [$pendaftaranId]);
      $berkasById = [];
      foreach ($berkas as $item) {
        $berkasById[(int) $item['id']] = $item;
      }

      $perubahan = [];
      if ($act === 'verifikasi_bundle') {
        $statusArray = $_POST['status_verifikasi'] ?? null;
        $catatanArray = $_POST['catatan_verifikasi'] ?? [];
        if (!is_array($statusArray) || !is_array($catatanArray)) {
          throw new RuntimeException('Data verifikasi tidak valid.');
        }
        foreach ($statusArray as $berkasId => $status) {
          $berkasId = filter_var($berkasId, FILTER_VALIDATE_INT);
          if (!$berkasId || !isset($berkasById[$berkasId])) {
            throw new RuntimeException('Ada berkas yang tidak sesuai dengan pendaftaran ini.');
          }
          $perubahan[$berkasId] = [
            'status' => $status,
            'catatan' => trim((string) ($catatanArray[$berkasId] ?? ''))
          ];
        }
      } elseif ($act === 'validasi_semua') {
        if (count($berkasById) === 0) {
          throw new RuntimeException('Mahasiswa belum mengunggah berkas.');
        }
        foreach ($berkasById as $berkasId => $item) {
          if (array_key_exists($item['jenis_berkas'], BERKAS_WAJIB)) {
            $perubahan[$berkasId] = ['status' => 'Valid', 'catatan' => ''];
          }
        }
      } else {
        $berkasId = post_int('id');
        if (!isset($berkasById[$berkasId])) {
          throw new RuntimeException('Berkas tidak ditemukan pada pendaftaran ini.');
        }
        $perubahan[$berkasId] = [
          'status' => post('status'),
          'catatan' => trim((string) post('catatan'))
        ];
      }

      foreach ($perubahan as $berkasId => $data) {
        $status = $data['status'];
        $catatan = $data['catatan'];
        if (!in_array($status, ['Menunggu', 'Valid', 'Perlu Revisi', 'Ditolak'], true)) {
          throw new RuntimeException('Ada status verifikasi yang tidak valid.');
        }
        if (mb_strlen($catatan) > 1000) {
          throw new RuntimeException('Catatan verifikasi maksimal 1000 karakter.');
        }
        if (in_array($status, ['Perlu Revisi', 'Ditolak'], true) && $catatan === '') {
          throw new RuntimeException('Catatan wajib diisi untuk berkas yang Perlu Revisi atau Ditolak.');
        }
      }

      if (!$perubahan) {
        throw new RuntimeException('Tidak ada berkas yang dapat diverifikasi.');
      }

      if ($ditempatkan) {
        foreach ($perubahan as $berkasId => $data) {
          if ($data['status'] !== 'Valid' && $berkasById[$berkasId]['status_verifikasi'] !== $data['status']) {
            throw new RuntimeException('Mahasiswa sudah ditempatkan. Perubahan status berkas menjadi tidak valid harus ditangani bersama perubahan/pembatalan penempatan oleh Administrator.');
          }
        }
      }

      foreach ($perubahan as $berkasId => $data) {
        $status = $data['status'];
        q("UPDATE berkas SET status_verifikasi = ?, catatan_verifikasi = ?, diverifikasi_oleh = ?, tanggal_verifikasi = ? WHERE id = ? AND pendaftaran_id = ?", [
          $status,
          $data['catatan'] !== '' ? $data['catatan'] : null,
          $status === 'Menunggu' ? null : $admin['id'],
          $status === 'Menunggu' ? null : date('Y-m-d H:i:s'),
          $berkasId,
          $pendaftaranId
        ]);
      }

      sync_status_pendaftaran($pendaftaranId);
      $pdo->commit();
      flash('success', 'Hasil pemeriksaan ' . count($perubahan) . ' berkas berhasil disimpan dan status pendaftaran diperiksa kembali.');
      redirect('berkas.php?mhs=' . $pendaftaranId);
    } catch (Throwable $e) {
      if ($pdo->inTransaction())
        $pdo->rollBack();
      error_log('[VERIFIKASI_BERKAS] ' . $e->getMessage());
      flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan hasil verifikasi.');
      redirect('berkas.php?mhs=' . $pendaftaranId);
    }
  }
}

// Statistik Keseluruhan
$cnt = ['Menunggu' => 0, 'Valid' => 0, 'Perlu Revisi' => 0, 'Ditolak' => 0];
foreach (q_all("SELECT status_verifikasi s, COUNT(*) n FROM berkas GROUP BY status_verifikasi") as $c) {
  $cnt[$c['s']] = (int) $c['n'];
}

// Parameter Tampilan
$viewMode = get('view', 'mhs'); // 'mhs' (terpusat) atau 'dokumen' (itemized)
$q = get('q');
$fs = get('status');
$mhsReviewId = get_int('mhs');

// Data Mahasiswa Terpilih untuk Formulir Pemeriksaan Terpusat
$bundleMhs = null;
$bundleBerkas = [];
if ($mhsReviewId > 0) {
  $bundleMhs = q_one("SELECT pd.*, u.nama, u.email, u.foto, m.nim, m.program_studi, m.fakultas, m.semester, m.no_hp, p.nama AS periode_nama
                        FROM pendaftaran pd
                        JOIN mahasiswa m ON m.id = pd.mahasiswa_id
                        JOIN users u ON u.id = m.user_id
                        LEFT JOIN periode p ON p.id = pd.periode_id
                        WHERE pd.id = ? AND (m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')", [$mhsReviewId]);
  if ($bundleMhs) {
    $bundleBerkas = q_all("SELECT * FROM berkas WHERE pendaftaran_id = ? ORDER BY id", [$mhsReviewId]);
  }
}

// Query untuk Tampilan Utama: Per Mahasiswa / Pendaftaran
$whereMhs = [
  "pd.status <> 'Dibatalkan'",
  "(m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')"
];
$paramsMhs = [];
if ($q !== '') {
  $whereMhs[] = '(u.nama LIKE ? OR m.nim LIKE ? OR m.program_studi LIKE ? OR m.fakultas LIKE ?)';
  array_push($paramsMhs, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
}
if ($fs !== '') {
  $whereMhs[] = 'pd.status = ?';
  $paramsMhs[] = $fs;
}
$WMhs = implode(' AND ', $whereMhs);

$totalMhs = (int) q_val("SELECT COUNT(*) FROM pendaftaran pd JOIN mahasiswa m ON m.id = pd.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE {$WMhs}", $paramsMhs);
$pgMhs = paginate($totalMhs, 10);
$listMhs = q_all("SELECT pd.*, u.nama, u.email, m.nim, m.program_studi, m.fakultas, m.no_hp,
                  (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = pd.id) AS jml_upload,
                  (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = pd.id AND b.status_verifikasi = 'Valid') AS jml_valid,
                  (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = pd.id AND b.status_verifikasi = 'Menunggu') AS jml_menunggu,
                  (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = pd.id AND b.status_verifikasi IN ('Perlu Revisi', 'Ditolak')) AS jml_revisi
                  FROM pendaftaran pd
                  JOIN mahasiswa m ON m.id = pd.mahasiswa_id
                  JOIN users u ON u.id = m.user_id
                  WHERE {$WMhs}
                  ORDER BY FIELD(pd.status, 'Menunggu', 'Diproses', 'Diterima', 'Draf'), pd.tanggal_daftar DESC
                  LIMIT {$pgMhs['per']} OFFSET {$pgMhs['offset']}", $paramsMhs);

page_start([
  'title' => 'Verifikasi Berkas',
  'active' => 'berkas.php',
  'desc' => 'Pemeriksaan berkas pendaftaran mahasiswa secara terpusat, cepat, dan terintegrasi.'
]);
?>

<!-- Kartu Statistik -->
<div class="stats s4">
  <?= stat_card('Menunggu Verifikasi', (string) $cnt['Menunggu'], 'Berkas perlu ditinjau', 'clock', $cnt['Menunggu'] ? 'gold' : 'muted') ?>
  <?= stat_card('Berkas Valid', (string) $cnt['Valid'], 'Dinyatakan memenuhi syarat', 'check-circle', 'green') ?>
  <?= stat_card('Perlu Revisi', (string) $cnt['Perlu Revisi'], 'Menunggu unggah ulang mhs', 'alert', 'blue') ?>
  <?= stat_card('Berkas Ditolak', (string) $cnt['Ditolak'], 'Tidak memenuhi syarat', 'x', 'red') ?>
</div>

<!-- FORMULIR PEMERIKSAAN TERPUSAT PER MAHASISWA (GFORM-STYLE BUNDLE) -->
<?php if ($bundleMhs): ?>
  <div class="card" style="border:2px solid var(--primary);margin-bottom:24px;background:#fff">
    <?= card_head(
      'Pemeriksaan Berkas: ' . $bundleMhs['nama'] . ' (' . $bundleMhs['nim'] . ')',
      'Program: ' . $bundleMhs['jenis_program'] . ' · Periode: ' . ($bundleMhs['periode_nama'] ?: '-'),
      'clipboard',
      '<a class="btn btn-outline btn-sm" href="berkas.php">Tutup Pemeriksaan</a>'
    ) ?>

    <!-- Identitas Ringkas Mahasiswa -->
    <div
      style="background:var(--soft);border-radius:10px;padding:14px;margin-bottom:18px;display:flex;align-items:center;gap:18px;flex-wrap:wrap">
      <?= user_avatar_html($bundleMhs, 52) ?>
      <div style="flex:1;min-width:240px">
        <h3 style="margin:0 0 4px;font-size:15px"><?= e($bundleMhs['nama']) ?> <small style="color:var(--muted)">(NIM:
            <?= e($bundleMhs['nim']) ?>)</small></h3>
        <p style="margin:0;font-size:12.5px;color:var(--muted)">
          Fakultas: <b><?= e($bundleMhs['fakultas'] ?: (fakultas_dari_prodi($bundleMhs['program_studi']) ?: '-')) ?></b> ·
          Prodi: <b><?= e($bundleMhs['program_studi']) ?></b> · Semester: <b><?= e($bundleMhs['semester'] ?? '-') ?></b> ·
          WhatsApp: <b><?= e($bundleMhs['no_hp'] ?: '-') ?></b>
        </p>
        <p style="margin:4px 0 0;font-size:12px;color:var(--muted)">
          IPK: <b><?= e($bundleMhs['ipk'] ?: '-') ?></b> · SKS Lulus: <b><?= e($bundleMhs['sks_lulus'] ?: '-') ?></b> ·
          Domisili: <b><?= e($bundleMhs['alamat_domisili'] ?: '-') ?></b>
        </p>
      </div>
      <div>
        <div style="text-align:right">
          <small style="display:block;font-size:11px;color:var(--muted)">Status Pendaftaran:</small>
          <?= badge($bundleMhs['status']) ?>
          <?php if ($bundleMhs['status'] === 'Diterima' && !berkas_ringkasan((int) $bundleMhs['id'])['lengkap']): ?>
            <span class="hint" style="display:block;color:var(--bad);margin-top:5px">Status diterima belum sesuai dengan
              verifikasi berkas. Periksa status penempatan.</span>
          <?php endif; ?>
        </div>
        <!-- Tombol Kilat Setujui Semua -->
        <form method="post" style="margin-top:8px"
          data-confirm="Setujui seluruh berkas mahasiswa ini menjadi Valid sekaligus?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="validasi_semua">
          <input type="hidden" name="pendaftaran_id" value="<?= (int) $bundleMhs['id'] ?>">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('check-circle', 14) ?> Setujui Semua
            Valid</button>
        </form>
      </div>
    </div>

    <!-- Form Pemeriksaan Seluruh Dokumen Sekaligus -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="verifikasi_bundle">
      <input type="hidden" name="pendaftaran_id" value="<?= (int) $bundleMhs['id'] ?>">

      <div style="display:flex;flex-direction:column;gap:14px">
        <?php foreach (BERKAS_WAJIB as $jenis => $spec):
          $b = null;
          foreach ($bundleBerkas as $item) {
            if ($item['jenis_berkas'] === $jenis) {
              $b = $item;
              break;
            }
          }
          $bId = $b ? (int) $b['id'] : 0;
          $st = $b['status_verifikasi'] ?? 'Belum Diunggah';
          ?>
          <div
            style="border:1px solid var(--line);border-radius:10px;padding:14px;background:#fff;display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
            <div style="flex:1;min-width:240px">
              <div style="display:flex;align-items:center;gap:8px">
                <strong style="font-size:13.5px"><?= e($jenis) ?></strong>
                <?= badge($st) ?>
              </div>
              <small style="display:block;color:var(--muted);margin-top:3px">
                <?= e($spec['hint']) ?>
              </small>

              <?php if ($b): ?>
                <div style="margin-top:8px;font-size:12px;display:flex;align-items:center;gap:10px">
                  <span class="sub" style="margin:0">File: <b><?= e($b['nama_file']) ?></b>
                    (<?= e(bytes_fmt($b['ukuran_file'] ? (int) $b['ukuran_file'] : null)) ?>)</span>
                  <a class="btn btn-outline btn-sm" style="padding:4px 10px;font-size:11.5px" target="_blank" rel="noopener"
                    href="../file.php?t=berkas&id=<?= (int) $b['id'] ?>">
                    <?= icon('eye', 13) ?> Pratinjau Berkas
                  </a>
                </div>
              <?php else: ?>
                <div style="margin-top:6px;font-size:12px;color:var(--bad)">
                  <?= icon('alert', 12) ?> Mahasiswa belum mengunggah dokumen ini.
                </div>
              <?php endif; ?>
            </div>

            <?php if ($b): ?>
              <!-- Kontrol Status & Catatan per Dokumen -->
              <div style="width:280px;display:flex;flex-direction:column;gap:6px">
                <div>
                  <label style="font-size:11.5px;font-weight:600;display:block;margin-bottom:3px">Keputusan Status:</label>
                  <select class="select" name="status_verifikasi[<?= $bId ?>]" style="padding:6px 10px;font-size:12.5px">
                    <?php foreach (['Valid', 'Menunggu', 'Perlu Revisi', 'Ditolak'] as $opt): ?>
                      <option value="<?= $opt ?>" <?= $st === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <input class="input" name="catatan_verifikasi[<?= $bId ?>]" value="<?= e($b['catatan_verifikasi'] ?? '') ?>"
                    placeholder="Catatan perbaikan / catatan verifikasi..." style="padding:6px 10px;font-size:12px">
                </div>
              </div>
            <?php else: ?>
              <div style="width:280px;color:var(--muted);font-size:12px;padding-top:10px">
                Menunggu unggahan dari mahasiswa
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="form-actions"
        style="margin-top:20px;padding-top:16px;border-top:1px solid var(--line);justify-content:space-between">
        <a class="btn btn-outline" href="berkas.php">Kembali ke Daftar</a>
        <button class="btn btn-primary" type="submit" style="padding:10px 24px">
          <?= icon('check', 16) ?> Simpan Seluruh Hasil Verifikasi Mahasiswa Ini
        </button>
      </div>
    </form>
  </div>
<?php endif; ?>

<!-- Filter & Toolbar Pencarian -->
<form class="toolbar" method="get">
  <div class="search">
    <?= icon('search', 16) ?>
    <input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari nama mahasiswa, NIM, atau program studi...">
  </div>
  <select class="select" name="status">
    <option value="">Semua status pendaftaran</option>
    <?php foreach (['Menunggu', 'Diproses', 'Diterima', 'Draf'] as $s): ?>
      <option value="<?= $s ?>" <?= $fs === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan Filter</button>
</form>

<!-- TABEL UTAMA: DAFTAR PENGAJUAN PER MAHASISWA -->
<div class="card">
  <?= card_head('Daftar Pemeriksaan Berkas Mahasiswa', 'Verifikasi terpusat tanpa membuka banyak halaman terpisah', 'users') ?>

  <?php if (!$listMhs): ?>
    <div class="empty">
      <?= icon('file', 32) ?>
      <h3>Tidak Ada Data Pengajuan</h3>
      <p>
        <?= $q || $fs ? 'Tidak ditemukan data yang cocok dengan kriteria pencarian.' : 'Belum ada mahasiswa yang mengirim berkas pendaftaran.' ?>
      </p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Mahasiswa</th>
            <th>Program</th>
            <th>Kelengkapan Berkas</th>
            <th>Ringkasan Verifikasi</th>
            <th>Status Pendaftaran</th>
            <th>Aksi Pemeriksaan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($listMhs as $m):
            $isComplete = (int) $m['jml_upload'] >= count(BERKAS_WAJIB);
            $isValidAll = (int) $m['jml_valid'] >= count(BERKAS_WAJIB);
            $statusTidakSesuai = $m['status'] === 'Diterima' && !$isValidAll;
            ?>
            <tr style="<?= $mhsReviewId === (int) $m['id'] ? 'background:var(--ok-bg)' : '' ?>">
              <td>
                <strong><?= e($m['nama']) ?></strong>
                <span class="sub"><?= e($m['nim']) ?> ·
                  <?= e($m['program_studi']) ?>    <?= !empty($m['fakultas']) ? ' (' . e($m['fakultas']) . ')' : '' ?></span>
                <?php if (!empty($m['no_hp'])): ?>
                  <span class="hint">WA: <?= e($m['no_hp']) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-info"><?= e($m['jenis_program']) ?></span>
                <span class="sub"><?= e(tgl($m['tanggal_daftar'], 'short')) ?></span>
              </td>
              <td>
                <b><?= (int) $m['jml_upload'] ?> / <?= count(BERKAS_WAJIB) ?></b> Dokumen
                <?php if ($isComplete): ?>
                  <span class="sub" style="color:var(--ok)">Lengkap</span>
                <?php else: ?>
                  <span class="sub" style="color:var(--warn)">Kurang <?= count(BERKAS_WAJIB) - (int) $m['jml_upload'] ?>
                    berkas</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($isValidAll): ?>
                  <span class="badge badge-ok"><?= icon('check', 12) ?> Seluruh Berkas Valid</span>
                <?php else: ?>
                  <div style="font-size:12px;line-height:1.4">
                    <span style="color:var(--ok)"><b><?= (int) $m['jml_valid'] ?></b> Valid</span> ·
                    <span style="color:var(--warn)"><b><?= (int) $m['jml_menunggu'] ?></b> Menunggu</span>
                    <?php if ((int) $m['jml_revisi'] > 0): ?>
                      · <span style="color:var(--bad)"><b><?= (int) $m['jml_revisi'] ?></b> Revisi/Ditolak</span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <?= badge($m['status']) ?>
                <?php if ($statusTidakSesuai): ?>
                  <span class="sub" style="color:var(--bad);margin-top:4px">Perlu pemeriksaan status dan penempatan</span>
                <?php endif; ?>
              </td>
              <td class="act">
                <a class="btn btn-primary btn-sm"
                  href="?mhs=<?= (int) $m['id'] ?>&q=<?= urlencode($q) ?>&status=<?= urlencode($fs) ?>">
                  <?= icon('clipboard', 14) ?> Periksa Berkas (G-Form)
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="tbl-foot">
      <span>Menampilkan <?= count($listMhs) ?> dari <?= $totalMhs ?> mahasiswa</span>
      <?= pager_html($pgMhs) ?>
    </div>
  <?php endif; ?>
</div>

<?php page_end();
