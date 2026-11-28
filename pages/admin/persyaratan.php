<?php
/**
 * Modul Pengelolaan Persyaratan PLP Berdasarkan Program Studi FITK
 * SICAGUR+ FITK UIN Siber Syekh Nurjati Cirebon
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$errors = [];
$action = post('action') ?: get('action');
$prodiFilter = get('prodi', '');
$jenisFilter = get('jenis', '');

// Ambil daftar prodi FITK
$prodiRows = q_all("SELECT DISTINCT nama FROM program_studi WHERE fakultas = 'Fakultas Ilmu Tarbiyah dan Keguruan' ORDER BY nama ASC");
$prodiList = array_column($prodiRows, 'nama');
if (empty($prodiList)) {
    $prodiList = [
        'Pendidikan Agama Islam', 'Pendidikan Bahasa Arab', 'Tadris Bahasa Inggris',
        'Tadris IPS', 'Tadris Matematika', 'Tadris Biologi', 'Pendidikan Guru Madrasah Ibtidaiyah',
        'Pendidikan Islam Anak Usia Dini', 'Manajemen Pendidikan Islam', 'Tadris Bahasa Indonesia',
        'Tadris Kimia', 'Tadris Fisika', 'Informatika', 'Matematika',
        'PJJ Pendidikan Agama Islam', 'PJJ Pendidikan Bahasa Arab', 'PJJ Pendidikan Guru Madrasah Ibtidaiyah'
    ];
}

// Handle Form POST Actions
if (is_post()) {
    csrf_check();
    $act = post('action');

    if ($act === 'save') {
        $id = post_int('id');
        $prodi = post('program_studi');
        $nama = trim(post('nama_persyaratan'));
        $desk = trim(post('deskripsi'));
        $jenis = post('jenis');
        $wajib = post_int('is_wajib', 1);
        $pub = post_int('is_published', 1);
        $mulai = post('berlaku_mulai') ?: null;
        $sampai = post('berlaku_sampai') ?: null;

        if (empty($nama)) $errors['nama_persyaratan'] = 'Nama persyaratan wajib diisi.';
        if (empty($prodi)) $errors['program_studi'] = 'Program studi wajib dipilih.';

        $templatePath = null;
        if (!empty($_FILES['dokumen_template']['name']) ||
            (isset($_FILES['dokumen_template']['error']) && (int) $_FILES['dokumen_template']['error'] !== UPLOAD_ERR_NO_FILE)) {
            if (!$errors) {
                $uploaded = save_template_upload($_FILES['dokumen_template']);
                if ($uploaded['ok']) {
                    $templatePath = $uploaded['path_file'];
                } else {
                    $errors['dokumen_template'] = $uploaded['error'];
                }
            }
        }

        if (empty($errors)) {
            try {
            if ($id > 0) {
                if ($templatePath) {
                    q("UPDATE persyaratan_prodi SET program_studi=?, nama_persyaratan=?, deskripsi=?, dokumen_template=?, jenis=?, is_wajib=?, is_published=?, berlaku_mulai=?, berlaku_sampai=? WHERE id=?",
                      [$prodi, $nama, $desk, $templatePath, $jenis, $wajib, $pub, $mulai, $sampai, $id]);
                } else {
                    q("UPDATE persyaratan_prodi SET program_studi=?, nama_persyaratan=?, deskripsi=?, jenis=?, is_wajib=?, is_published=?, berlaku_mulai=?, berlaku_sampai=? WHERE id=?",
                      [$prodi, $nama, $desk, $jenis, $wajib, $pub, $mulai, $sampai, $id]);
                }
                flash('success', 'Persyaratan program studi berhasil diperbarui.');
            } else {
                q("INSERT INTO persyaratan_prodi (program_studi, nama_persyaratan, deskripsi, dokumen_template, jenis, is_wajib, is_published, berlaku_mulai, berlaku_sampai) VALUES (?,?,?,?,?,?,?,?,?)",
                  [$prodi, $nama, $desk, $templatePath, $jenis, $wajib, $pub, $mulai, $sampai]);
                flash('success', 'Persyaratan baru untuk program studi berhasil ditambahkan.');
            }
            redirect('persyaratan.php' . ($prodi ? '?prodi=' . urlencode($prodi) : ''));
            } catch (Throwable $e) {
                if ($templatePath) delete_upload($templatePath);
                error_log('[PERSYARATAN_SAVE] ' . $e->getMessage());
                $errors['dokumen_template'] = 'Data persyaratan gagal disimpan. Periksa koneksi dan data, lalu coba lagi.';
            }
        }
    } elseif ($act === 'toggle_publish') {
        $id = post_int('id');
        q("UPDATE persyaratan_prodi SET is_published = IF(is_published=1, 0, 1) WHERE id = ?", [$id]);
        flash('success', 'Status publikasi persyaratan berhasil diperbarui.');
        redirect('persyaratan.php' . ($prodiFilter ? '?prodi=' . urlencode($prodiFilter) : ''));
    } elseif ($act === 'delete') {
        $id = post_int('id');
        q("DELETE FROM persyaratan_prodi WHERE id = ?", [$id]);
        flash('success', 'Persyaratan berhasil dihapus.');
        redirect('persyaratan.php' . ($prodiFilter ? '?prodi=' . urlencode($prodiFilter) : ''));
    }
}

// Data Filter & Query
$where = ['1=1'];
$params = [];
if (!empty($prodiFilter)) {
    $where[] = 'program_studi = ?';
    $params[] = $prodiFilter;
}
if (!empty($jenisFilter)) {
    $where[] = 'jenis = ?';
    $params[] = $jenisFilter;
}

$whereSql = implode(' AND ', $where);
$persyaratanList = q_all("SELECT * FROM persyaratan_prodi WHERE {$whereSql} ORDER BY program_studi ASC, id ASC", $params);

// Edit Row if requested
$editRow = null;
if ($action === 'edit') {
    $eid = get_int('id');
    $editRow = q_one("SELECT * FROM persyaratan_prodi WHERE id = ?", [$eid]);
}

page_start(['title' => 'Persyaratan Berdasarkan Program Studi', 'active' => 'persyaratan.php', 'desc' => 'Kelola dokumen dan prasyarat pendaftaran PLP spesifik per program studi FITK.']);
?>

<div class="card" style="margin-bottom: 24px;">
  <?= card_head($editRow ? 'Edit Persyaratan Program Studi' : 'Tambah Persyaratan Program Studi', 'Form konfigurasi persyaratan dinamis per jurusan', 'clipboard') ?>
  <div style="padding: 16px 20px;">
    <form method="POST" action="persyaratan.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editRow['id'] ?? 0 ?>">

      <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 14px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Program Studi FITK *</label>
          <select name="program_studi" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="">-- Pilih Program Studi --</option>
            <?php foreach ($prodiList as $p): ?>
              <option value="<?= e($p) ?>" <?= ($editRow['program_studi'] ?? $prodiFilter) === $p ? 'selected' : '' ?>><?= e($p) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'program_studi') ?>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Jenis Persyaratan *</label>
          <select name="jenis" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="Dokumen" <?= ($editRow['jenis'] ?? '') === 'Dokumen' ? 'selected' : '' ?>>Dokumen Upload</option>
            <option value="Akademik" <?= ($editRow['jenis'] ?? '') === 'Akademik' ? 'selected' : '' ?>>Prasyarat Akademik</option>
            <option value="Administrasi" <?= ($editRow['jenis'] ?? '') === 'Administrasi' ? 'selected' : '' ?>>Administrasi / Pembayaran</option>
          </select>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Sifat Kewajiban</label>
          <select name="is_wajib" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="1" <?= ($editRow['is_wajib'] ?? 1) == 1 ? 'selected' : '' ?>>Wajib (Mandatory)</option>
            <option value="0" <?= ($editRow['is_wajib'] ?? 1) == 0 ? 'selected' : '' ?>>Opsional / Skema Tertentu</option>
          </select>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Status Publikasi</label>
          <select name="is_published" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="1" <?= ($editRow['is_published'] ?? 1) == 1 ? 'selected' : '' ?>>Publikasikan Sekarang</option>
            <option value="0" <?= ($editRow['is_published'] ?? 1) == 0 ? 'selected' : '' ?>>Draf (Disembunyikan)</option>
          </select>
        </div>
      </div>

      <div style="margin-bottom: 14px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Nama Persyaratan *</label>
        <input type="text" name="nama_persyaratan" value="<?= e($editRow['nama_persyaratan'] ?? '') ?>" required placeholder="Contoh: Bukti Kelulusan Microteaching Min. Nilai B (76-80)" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
        <?= field_err($errors, 'nama_persyaratan') ?>
      </div>

      <div style="margin-bottom: 14px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Deskripsi / Instruksi Tambahan</label>
        <textarea name="deskripsi" rows="2" placeholder="Jelaskan ketentuan khusus yang harus dipenuhi mahasiswa..." style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;"><?= e($editRow['deskripsi'] ?? '') ?></textarea>
      </div>

      <div class="grid" style="grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 18px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Unggah Template Dokumen (Opsional)</label>
          <input type="file" name="dokumen_template" accept=".pdf,.doc,.docx,.xls,.xlsx,.zip" style="font-size:0.85rem;">
          <?php if (!empty($editRow['dokumen_template'])): ?>
            <div style="margin-top:4px;"><a href="../template_download.php?id=<?= (int) $editRow['id'] ?>" target="_blank" class="sub">Unduh template saat ini</a></div>
          <?php endif; ?>
          <?= field_err($errors, 'dokumen_template') ?>
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Berlaku Mulai</label>
          <input type="date" name="berlaku_mulai" value="<?= e($editRow['berlaku_mulai'] ?? '') ?>" style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Berlaku Sampai</label>
          <input type="date" name="berlaku_sampai" value="<?= e($editRow['berlaku_sampai'] ?? '') ?>" style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
        </div>
      </div>

      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary"><?= icon('check-circle', 16) ?> <?= $editRow ? 'Simpan Perubahan' : 'Tambah Persyaratan' ?></button>
        <?php if ($editRow): ?>
          <a href="persyaratan.php" class="btn btn-outline">Batal Edit</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Filter dan Tabel Persyaratan -->
<div class="card">
  <?= card_head('Daftar Persyaratan Program Studi FITK', 'Total ' . count($persyaratanList) . ' persyaratan terkonfigurasi', 'database') ?>
  <div style="padding: 12px 20px; border-bottom: 1px solid var(--line); background:#fafbfb;">
    <form method="GET" action="persyaratan.php" style="display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
      <div style="min-width:240px;">
        <select name="prodi" onchange="this.form.submit()" style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
          <option value="">Semua Program Studi FITK</option>
          <?php foreach ($prodiList as $p): ?>
            <option value="<?= e($p) ?>" <?= $prodiFilter === $p ? 'selected' : '' ?>><?= e($p) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <select name="jenis" onchange="this.form.submit()" style="padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
          <option value="">Semua Jenis</option>
          <option value="Dokumen" <?= $jenisFilter === 'Dokumen' ? 'selected' : '' ?>>Dokumen Upload</option>
          <option value="Akademik" <?= $jenisFilter === 'Akademik' ? 'selected' : '' ?>>Akademik</option>
          <option value="Administrasi" <?= $jenisFilter === 'Administrasi' ? 'selected' : '' ?>>Administrasi</option>
        </select>
      </div>

      <?php if ($prodiFilter || $jenisFilter): ?>
        <a href="persyaratan.php" class="btn btn-sm btn-outline">Reset Filter</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Program Studi</th>
          <th>Nama Persyaratan & Deskripsi</th>
          <th>Jenis</th>
          <th>Kewajiban</th>
          <th>Template</th>
          <th>Status</th>
          <th style="text-align:right;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($persyaratanList)): ?>
          <tr><td colspan="7" class="empty">Tidak ada data persyaratan yang sesuai filter.</td></tr>
        <?php else: ?>
          <?php foreach ($persyaratanList as $row): ?>
            <tr>
              <td><strong style="color:var(--primary);"><?= e($row['program_studi']) ?></strong></td>
              <td>
                <strong><?= e($row['nama_persyaratan']) ?></strong>
                <?php if ($row['deskripsi']): ?>
                  <p class="sub" style="margin:2px 0 0 0; font-size:0.83rem;"><?= e($row['deskripsi']) ?></p>
                <?php endif; ?>
              </td>
              <td><span class="badge badge-info"><?= e($row['jenis']) ?></span></td>
              <td><?= $row['is_wajib'] ? '<span class="badge badge-warn">Wajib</span>' : '<span class="badge">Opsional</span>' ?></td>
              <td>
                <?php if ($row['dokumen_template']): ?>
                  <a href="../template_download.php?id=<?= (int) $row['id'] ?>" target="_blank" class="badge badge-ok"><?= icon('download', 13) ?> Unduh</a>
                <?php else: ?>
                  <span class="sub">-</span>
                <?php endif; ?>
              </td>
              <td>
                <form method="POST" action="persyaratan.php" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_publish">
                  <input type="hidden" name="id" value="<?= $row['id'] ?>">
                  <button type="submit" class="badge <?= $row['is_published'] ? 'badge-ok' : 'badge-danger' ?>" style="cursor:pointer; border:none;" title="Klik untuk ubah status publikasi">
                    <?= $row['is_published'] ? 'Dipublikasikan' : 'Draf' ?>
                  </button>
                </form>
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex; gap:6px;">
                  <a href="persyaratan.php?action=edit&id=<?= $row['id'] ?>&prodi=<?= urlencode($prodiFilter) ?>" class="btn btn-sm btn-outline">Edit</a>
                  <form method="POST" action="persyaratan.php" onsubmit="return confirm('Hapus persyaratan ini?');" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end(); ?>
