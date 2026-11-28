<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$admin = guard(ROLE_ADMIN);
$per = periode_aktif();
$errors = [];
$kategoriList = [
  'Surat Keputusan (SK)',
  'Petunjuk Teknis & Pedoman',
  'Nota Kesepahaman (MoU)',
  'Format & Template Resmi',
  'Laporan & Rekapitulasi',
  'Surat Pengantar & Izin',
  'Lainnya'
];
$kategoriKegiatan = ['Semua', 'Berkas Pendaftaran', 'Logbook', 'Dokumentasi Google Drive', 'Kunjungan Mentor', 'Rekap Nilai'];
$tab = get('tab') === 'kegiatan' ? 'kegiatan' : 'administrasi';

function arsip_drive_url(?string $value): ?string
{
  $url = trim((string) $value);
  if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL))
    return null;
  if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https')
    return null;
  $host = strtolower((string) parse_url($url, PHP_URL_HOST));
  return in_array($host, ['drive.google.com', 'docs.google.com', 'sheets.google.com', 'photos.google.com'], true) ? $url : null;
}

if (is_post()) {
  csrf_check();
  $act = post('action');
  if ($act === 'upload') {
    $judul = trim(post('judul'));
    $kategori = post('kategori');
    $deskripsi = trim(post('deskripsi'));
    $periodeId = post_int('periode_id');
    $periodeId = $periodeId > 0 ? $periodeId : null;
    $file = $_FILES['file'] ?? null;

    if ($judul === '' || mb_strlen($judul) > 200)
      $errors['judul'] = 'Judul wajib diisi (maksimal 200 karakter).';
    if (!in_array($kategori, $kategoriList, true))
      $errors['kategori'] = 'Pilih kategori yang tersedia.';
    if (mb_strlen($deskripsi) > 2000)
      $errors['deskripsi'] = 'Deskripsi maksimal 2000 karakter.';
    if ($periodeId !== null && !q_val('SELECT id FROM periode WHERE id = ?', [$periodeId]))
      $errors['periode_id'] = 'Periode tidak valid.';
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
      $errors['file'] = 'Pilih dokumen yang berhasil diunggah.';

    $ext = $file ? strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) : '';
    $mimeAllowed = [
      'pdf' => ['application/pdf'],
      'doc' => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
      'docx' => ['application/zip', 'application/x-zip-compressed', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
      'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream'],
      'xlsx' => ['application/zip', 'application/x-zip-compressed', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
      'zip' => ['application/zip', 'application/x-zip-compressed']
    ];
    if (!isset($errors['file'])) {
      if (!isset($mimeAllowed[$ext])) {
        $errors['file'] = 'Format harus PDF, DOC, DOCX, XLS, XLSX, atau ZIP.';
      } elseif ((int) $file['size'] <= 0 || (int) $file['size'] > 15 * 1024 * 1024) {
        $errors['file'] = 'Ukuran dokumen harus antara 1 byte dan 15 MB.';
      } elseif (!is_uploaded_file($file['tmp_name'])) {
        $errors['file'] = 'Unggahan tidak valid.';
      } else {
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, $mimeAllowed[$ext], true))
          $errors['file'] = 'Jenis isi dokumen tidak sesuai dengan ekstensi.';
        if (!$errors && in_array($ext, ['zip', 'docx', 'xlsx'], true) && class_exists('ZipArchive')) {
          $zip = new ZipArchive();
          if ($zip->open($file['tmp_name']) !== true) {
            $errors['file'] = 'Arsip ZIP/Office tidak valid.';
          } else {
            $zip->close();
          }
        }
      }
    }

    if (!$errors) {
      $dir = UPLOAD_ROOT . '/arsip';
      if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        $errors['file'] = 'Folder penyimpanan arsip tidak dapat dibuat.';
      } else {
        $name = 'arsip_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $path = $dir . '/' . $name;
        if (!move_uploaded_file($file['tmp_name'], $path)) {
          $errors['file'] = 'Berkas gagal disimpan.';
        } else {
          try {
            q('INSERT INTO arsip_berkas (kategori, judul, deskripsi, periode_id, nama_file, path_file, ukuran_file, tipe_file, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)', [
              $kategori,
              $judul,
              $deskripsi !== '' ? $deskripsi : null,
              $periodeId,
              safe_display_name((string) $file['name']),
              'uploads/arsip/' . $name,
              (int) $file['size'],
              $ext,
              (int) $admin['id']
            ]);
            flash('success', 'Arsip administrasi berhasil disimpan.');
            redirect('arsip.php?tab=administrasi');
          } catch (Throwable $e) {
            @unlink($path);
            $errors['file'] = 'Gagal mencatat arsip ke database.';
          }
        }
      }
    }
    $tab = 'administrasi';
  } elseif ($act === 'delete') {
    $id = post_int('id');
    $row = q_one('SELECT path_file FROM arsip_berkas WHERE id = ?', [$id]);
    if ($row) {
      q('DELETE FROM arsip_berkas WHERE id = ?', [$id]);
      delete_upload($row['path_file']);
      flash('success', 'Arsip administrasi berhasil dihapus.');
    }
    redirect('arsip.php?tab=administrasi');
  }
}

$allPeriode = q_all('SELECT id, nama FROM periode ORDER BY id DESC');
$q = trim(get('q'));
$periodeFilter = get_int('periode_id');
$katFilter = get('kategori');
$kegiatan = get('jenis_kegiatan', 'Semua');
if (!in_array($kegiatan, $kategoriKegiatan, true))
  $kegiatan = 'Semua';
$where = ['1=1'];
$params = [];
if ($q !== '') {
  $where[] = '(a.judul LIKE ? OR a.deskripsi LIKE ? OR a.nama_file LIKE ?)';
  array_push($params, "%{$q}%", "%{$q}%", "%{$q}%");
}
if ($tab === 'administrasi' && in_array($katFilter, $kategoriList, true)) {
  $where[] = 'a.kategori = ?';
  $params[] = $katFilter;
}
if ($tab === 'administrasi' && $periodeFilter > 0) {
  $where[] = 'a.periode_id = ?';
  $params[] = $periodeFilter;
}
$listArsip = q_all('SELECT a.*, p.nama AS periode_nama, u.nama AS uploader_nama FROM arsip_berkas a LEFT JOIN periode p ON p.id=a.periode_id LEFT JOIN users u ON u.id=a.uploaded_by WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT 250', $params);
$totalAdmin = (int) q_val('SELECT COUNT(*) FROM arsip_berkas');

$items = [];
if ($tab === 'kegiatan') {
  $wherePeriod = $periodeFilter > 0 ? ' AND pd.periode_id = ?' : '';
  $periodParams = $periodeFilter > 0 ? [$periodeFilter] : [];
  $searchTerm = '%' . $q . '%';
  $add = function (string $jenis, string $judul, string $pemilik, string $periode, string $tanggal, string $url, bool $external = false) use (&$items, $q, $kegiatan): void {
    if ($kegiatan !== 'Semua' && $jenis !== $kegiatan)
      return;
    if ($q !== '' && mb_stripos($judul . ' ' . $pemilik . ' ' . $periode, $q) === false)
      return;
    $items[] = compact('jenis', 'judul', 'pemilik', 'periode', 'tanggal', 'url', 'external');
  };

  if (in_array($kegiatan, ['Semua', 'Berkas Pendaftaran'], true)) {
    $files = q_all("SELECT b.id, b.jenis_berkas, b.nama_file, b.tanggal_upload, u.nama, m.nim, p.nama AS periode_nama
            FROM berkas b JOIN pendaftaran pd ON pd.id=b.pendaftaran_id
            JOIN mahasiswa m ON m.id=pd.mahasiswa_id JOIN users u ON u.id=m.user_id
            LEFT JOIN periode p ON p.id=pd.periode_id WHERE 1=1 {$wherePeriod}
            ORDER BY b.id DESC LIMIT 100", $periodParams);
    foreach ($files as $f) {
      $add('Berkas Pendaftaran', (string) $f['jenis_berkas'], $f['nama'] . ' · ' . $f['nim'], (string) ($f['periode_nama'] ?? 'Umum'), (string) ($f['tanggal_upload'] ?? ''), '../file.php?t=berkas&id=' . (int) $f['id']);
    }
  }
  if (in_array($kegiatan, ['Semua', 'Logbook', 'Dokumentasi Google Drive'], true)) {
    $logs = q_all("SELECT lg.id, pd.id AS pendaftaran_id, lg.tanggal, lg.kegiatan, lg.link_drive, u.nama, m.nim, p.nama AS periode_nama
            FROM logbook lg JOIN penempatan pt ON pt.id=lg.penempatan_id
            JOIN pendaftaran pd ON pd.id=pt.pendaftaran_id JOIN mahasiswa m ON m.id=pt.mahasiswa_id
            JOIN users u ON u.id=m.user_id LEFT JOIN periode p ON p.id=pd.periode_id WHERE 1=1 {$wherePeriod}
            ORDER BY lg.tanggal DESC, lg.id DESC LIMIT 120", $periodParams);
    foreach ($logs as $l) {
      if ($kegiatan === 'Semua' || $kegiatan === 'Logbook') {
        $add('Logbook', mb_substr((string) $l['kegiatan'], 0, 90), $l['nama'] . ' · ' . $l['nim'], (string) ($l['periode_nama'] ?? 'Umum'), (string) $l['tanggal'], 'plotting.php?sel=' . (int) $l['pendaftaran_id']);
      }
      if ($url = arsip_drive_url($l['link_drive'] ?? null)) {
        $add('Dokumentasi Google Drive', 'Dokumentasi logbook ' . $l['tanggal'], $l['nama'] . ' · ' . $l['nim'], (string) ($l['periode_nama'] ?? 'Umum'), (string) $l['tanggal'], $url, true);
      }
    }
    $docs = q_all("SELECT dk.id, dk.link_drive, lg.tanggal, lg.link_drive AS log_link, u.nama, m.nim, p.nama AS periode_nama
            FROM dokumentasi dk JOIN logbook lg ON lg.id=dk.logbook_id JOIN penempatan pt ON pt.id=lg.penempatan_id
            JOIN pendaftaran pd ON pd.id=pt.pendaftaran_id JOIN mahasiswa m ON m.id=pt.mahasiswa_id
            JOIN users u ON u.id=m.user_id LEFT JOIN periode p ON p.id=pd.periode_id WHERE 1=1 {$wherePeriod}
            ORDER BY dk.id DESC LIMIT 120", $periodParams);
    foreach ($docs as $d) {
      $url = arsip_drive_url($d['link_drive'] ?? null);
      if ($url && $url !== arsip_drive_url($d['log_link'] ?? null)) {
        $add('Dokumentasi Google Drive', 'Dokumentasi kegiatan ' . $d['tanggal'], $d['nama'] . ' · ' . $d['nim'], (string) ($d['periode_nama'] ?? 'Umum'), (string) $d['tanggal'], $url, true);
      }
    }
  }
  if (in_array($kegiatan, ['Semua', 'Kunjungan Mentor'], true)) {
    $mentorWhere = $periodeFilter > 0 ? 'WHERE km.periode_id = ?' : '';
    $mentors = q_all("SELECT km.id, km.kunjungan_ke, km.tanggal_kunjungan, km.link_drive,
            me.nama, l.nama_lokasi, p.nama AS periode_nama FROM kunjungan_mentoring km
            JOIN mentor me ON me.id=km.mentor_id JOIN lokasi l ON l.id=km.lokasi_id
            LEFT JOIN periode p ON p.id=km.periode_id {$mentorWhere}
            ORDER BY km.tanggal_kunjungan DESC, km.id DESC LIMIT 100", $periodParams);
    foreach ($mentors as $m) {
      $add('Kunjungan Mentor', 'Kunjungan ke-' . $m['kunjungan_ke'] . ' · ' . $m['nama_lokasi'], (string) $m['nama'], (string) ($m['periode_nama'] ?? 'Umum'), (string) $m['tanggal_kunjungan'], arsip_drive_url($m['link_drive'] ?? null) ?: 'mentoring.php', (bool) arsip_drive_url($m['link_drive'] ?? null));
    }
  }
  if (in_array($kegiatan, ['Semua', 'Rekap Nilai'], true)) {
    $nilai = q_all("SELECT pt.id, pt.nilai_akhir, pt.status_kelulusan, u.nama, m.nim, p.nama AS periode_nama
            FROM penempatan pt JOIN pendaftaran pd ON pd.id=pt.pendaftaran_id
            JOIN mahasiswa m ON m.id=pt.mahasiswa_id JOIN users u ON u.id=m.user_id
            LEFT JOIN periode p ON p.id=pd.periode_id
            WHERE pt.is_published = 1 {$wherePeriod} ORDER BY pt.id DESC LIMIT 100", $periodParams);
    foreach ($nilai as $n) {
      $add('Rekap Nilai', 'Nilai akhir · ' . $n['nama'], (string) $n['nim'], (string) ($n['periode_nama'] ?? 'Umum'), '', 'rekap_detail.php?id=' . (int) $n['id']);
    }
  }
  usort($items, static fn($a, $b) => strcmp($b['tanggal'], $a['tanggal']));
}

page_start(['title' => 'Arsip Berkas PLP', 'active' => 'arsip.php', 'desc' => 'Dokumen administrasi dan referensi kegiatan PLP terpusat.']);
?>
<style>
  .arsip-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 20px
  }

  .arsip-tabs a {
    padding: 10px 18px;
    border-radius: 10px;
    border: 1px solid var(--line);
    color: var(--text);
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    background: #fff
  }

  .arsip-tabs a.active {
    background: var(--primary);
    color: #fff;
    border-color: var(--primary)
  }

  .arsip-note {
    padding: 13px 16px;
    border: 1px solid var(--line);
    background: var(--soft);
    border-radius: 10px;
    color: var(--muted);
    font-size: 12.5px;
    margin-bottom: 18px
  }

  .arsip-wrap {
    overflow-x: auto
  }

  .arsip-form-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 14px
  }

  .arsip-form-grid.two {
    grid-template-columns: 2fr 1fr
  }

  @media(max-width:900px) {

    .arsip-form-grid,
    .arsip-form-grid.two {
      grid-template-columns: 1fr
    }
  }
</style>
<div class="arsip-tabs">
  <a class="<?= $tab === 'administrasi' ? 'active' : '' ?>" href="arsip.php?tab=administrasi"><?= icon('folder', 15) ?>
    Arsip Administrasi</a>
  <a class="<?= $tab === 'kegiatan' ? 'active' : '' ?>" href="arsip.php?tab=kegiatan"><?= icon('book', 15) ?> Arsip
    Kegiatan PLP</a>
</div>
<?php if ($tab === 'administrasi'): ?>
  <div class="card" style="margin-bottom:20px">
    <?= card_head('Unggah Dokumen Administrasi', 'SK, pedoman, MoU, template, dan dokumen resmi lainnya', 'upload') ?>
    <div class="arsip-note">Dokumen ini disimpan di server SICAGUR+ FITK. Hanya Administrator yang dapat mengunduhnya
      melalui halaman arsip.</div>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="upload">
      <div class="arsip-form-grid" style="margin-bottom:14px">
        <div class="field"><label>Judul Berkas *</label><input class="input" name="judul" maxlength="200" required
            value="<?= e(post('judul')) ?>"><?= field_err($errors, 'judul') ?></div>
        <div class="field"><label>Kategori Berkas *</label><select class="select" name="kategori" required>
            <option value="">Pilih kategori</option><?php foreach ($kategoriList as $k): ?>
              <option value="<?= e($k) ?>" <?= post('kategori') === $k ? 'selected' : '' ?>><?= e($k) ?></option>
            <?php endforeach; ?>
          </select><?= field_err($errors, 'kategori') ?></div>
        <div class="field"><label>Periode PLP</label><select class="select" name="periode_id">
            <option value="">Umum / Tidak Terikat</option><?php foreach ($allPeriode as $p): ?>
              <option value="<?= (int) $p['id'] ?>" <?= (string) $p['id'] === (string) (post('periode_id') ?: ($per['id'] ?? '')) ? 'selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?>
          </select><?= field_err($errors, 'periode_id') ?></div>
      </div>
      <div class="arsip-form-grid two" style="margin-bottom:14px">
        <div class="field"><label>Deskripsi / Keterangan</label><textarea class="textarea" name="deskripsi"
            rows="2"><?= e(post('deskripsi')) ?></textarea><?= field_err($errors, 'deskripsi') ?></div>
        <div class="field"><label>Pilih Dokumen *</label><input name="file" type="file" required
            accept=".pdf,.doc,.docx,.xls,.xlsx,.zip" style="width:100%"><span class="hint">PDF, DOC, DOCX, XLS, XLSX, ZIP
            · maksimum 15 MB</span><?= field_err($errors, 'file') ?></div>
      </div>
      <button class="btn btn-primary" type="submit"><?= icon('upload', 16) ?> Simpan ke Arsip</button>
    </form>
  </div>
  <div class="card">
    <?= card_head('Direktori Arsip Administrasi', 'Total ' . $totalAdmin . ' berkas tersimpan', 'folder') ?>
    <form method="get" class="toolbar" style="margin-bottom:15px">
      <input type="hidden" name="tab" value="administrasi">
      <div class="search"><?= icon('search', 15) ?><input class="input" name="q" value="<?= e($q) ?>"
          placeholder="Cari judul, nama berkas, deskripsi"></div>
      <select class="select" name="kategori">
        <option value="">Semua kategori</option><?php foreach ($kategoriList as $k): ?>
          <option value="<?= e($k) ?>" <?= $katFilter === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
      </select>
      <select class="select" name="periode_id">
        <option value="">Semua periode</option><?php foreach ($allPeriode as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= $periodeFilter === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?>
          </option><?php endforeach; ?>
      </select>
      <button class="btn btn-primary btn-sm" type="submit">Cari</button>
    </form>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Dokumen</th>
            <th>Kategori</th>
            <th>Periode</th>
            <th>Format</th>
            <th>Diunggah</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$listArsip): ?>
            <tr>
              <td colspan="6" class="empty">Belum ada arsip yang cocok.</td>
            </tr><?php endif; ?>
          <?php foreach ($listArsip as $a): ?>
            <tr>
              <td><strong><?= e($a['judul']) ?></strong><span
                  class="sub"><?= e($a['nama_file']) ?><?= $a['deskripsi'] ? ' · ' . e($a['deskripsi']) : '' ?></span></td>
              <td><?= e($a['kategori']) ?></td>
              <td><?= e($a['periode_nama'] ?: 'Umum') ?></td>
              <td><?= e(strtoupper($a['tipe_file'] ?: '-')) ?> · <?= number_format(((int) $a['ukuran_file']) / 1024, 0) ?> KB
              </td>
              <td><?= e(tgl($a['created_at'], 'short')) ?><span class="sub"><?= e($a['uploader_nama'] ?: 'Admin') ?></span>
              </td>
              <td>
                <div style="display:flex;gap:8px;align-items:center"><a class="btn btn-outline btn-sm"
                    href="arsip_download.php?id=<?= (int) $a['id'] ?>">Unduh</a>
                  <form method="post" data-confirm="Hapus permanen arsip ini?"><?= csrf_field() ?><input type="hidden"
                      name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button
                      type="submit" class="btn btn-sm btn-danger">Hapus</button></form>
                </div>
              </td>
            </tr><?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (count($listArsip) === 250): ?>
      <p class="hint">Menampilkan 250 arsip terbaru. Gunakan filter untuk mempersempit pencarian.</p><?php endif; ?>
  </div>
<?php else: ?>
  <div class="arsip-note">Arsip kegiatan adalah referensi ke berkas pendaftaran, logbook, tautan dokumentasi Google Drive,
    kunjungan Mentor, dan nilai PLP yang sudah tersimpan. Data aslinya tidak disalin dan tidak dapat dihapus dari halaman
    ini.</div>
  <div class="card">
    <?= card_head('Direktori Arsip Kegiatan PLP', 'Menampilkan ' . count($items) . ' referensi kegiatan', 'book') ?>
    <form method="get" class="toolbar" style="margin-bottom:15px"><input type="hidden" name="tab" value="kegiatan">
      <div class="search"><?= icon('search', 15) ?><input class="input" name="q" value="<?= e($q) ?>"
          placeholder="Cari mahasiswa, sekolah, kegiatan"></div>
      <select class="select" name="jenis_kegiatan"><?php foreach ($kategoriKegiatan as $k): ?>
          <option value="<?= e($k) ?>" <?= $k === $kegiatan ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
      </select>
      <select class="select" name="periode_id">
        <option value="">Semua periode</option><?php foreach ($allPeriode as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= $periodeFilter === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?>
          </option><?php endforeach; ?>
      </select>
      <button class="btn btn-primary btn-sm" type="submit">Cari</button>
    </form>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Jenis</th>
            <th>Kegiatan / Dokumen</th>
            <th>Mahasiswa / Sekolah / Mentor</th>
            <th>Periode</th>
            <th>Tanggal</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
            <tr>
              <td colspan="6" class="empty">Belum ada aktivitas yang cocok dengan filter.</td>
            </tr><?php endif; ?>
          <?php foreach ($items as $a): ?>
            <tr>
              <td><span class="badge badge-info"><?= e($a['jenis']) ?></span></td>
              <td><strong><?= e($a['judul']) ?></strong></td>
              <td><?= e($a['pemilik']) ?></td>
              <td><?= e($a['periode']) ?></td>
              <td><?= $a['tanggal'] ? e(tgl($a['tanggal'], 'short')) : '-' ?></td>
              <td><a class="btn btn-outline btn-sm" href="<?= e($a['url']) ?>" <?= $a['external'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>><?= $a['external'] ? 'Buka Drive' : 'Lihat Sumber' ?></a></td>
            </tr><?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="hint">Menampilkan maksimal sejumlah data terbaru per modul. Hasil bukan arsip permanen terpisah; perubahan
      pada data sumber akan ikut terlihat di sini.</p>
  </div>
<?php endif; ?>
<?php page_end(); ?>