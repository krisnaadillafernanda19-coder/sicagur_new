<?php
/**
 * Modul Informasi, Pengumuman, dan Timeline PLP FITK
 * SICAGUR+ FITK UIN Siber Syekh Nurjati Cirebon
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$errors = [];
$action = post('action') ?: get('action');
$katFilter = get('kategori', '');

$kategoriList = [
    'Timeline UKT' => 'Timeline Pembayaran UKT',
    'Timeline Pendaftaran' => 'Timeline Pendaftaran PLP',
    'Timeline Penempatan' => 'Timeline Penempatan / Plotting',
    'Jadwal Pembekalan' => 'Jadwal Pembekalan PLP & DPL',
    'Jadwal Pelaksanaan' => 'Jadwal Pelaksanaan Praktik PLP',
    'Jadwal Laporan' => 'Jadwal Pengumpulan & Ujian Laporan',
    'Jadwal Penilaian' => 'Jadwal Penilaian & Publikasi Nilai',
    'Pengumuman' => 'Pengumuman Umum & Kebijakan Fakultas',
];

if (is_post()) {
    csrf_check();
    $act = post('action');

    if ($act === 'save') {
        $id = post_int('id');
        $kat = post('kategori');
        $judul = trim(post('judul'));
        $konten = trim(post('konten'));
        $prodi = post('program_studi') ?: null;
        $mulai = post('tanggal_mulai') ?: null;
        $selesai = post('tanggal_selesai') ?: null;
        $pub = post_int('is_published', 1);

        if (empty($judul)) $errors['judul'] = 'Judul timeline / pengumuman wajib diisi.';
        if (empty($konten)) $errors['konten'] = 'Isi konten wajib diisi.';

        if (empty($errors)) {
            if ($id > 0) {
                q("UPDATE pengumuman_timeline SET kategori=?, judul=?, konten=?, program_studi=?, tanggal_mulai=?, tanggal_selesai=?, is_published=? WHERE id=?",
                  [$kat, $judul, $konten, $prodi, $mulai, $selesai, $pub, $id]);
                flash('success', 'Informasi timeline/pengumuman berhasil diperbarui.');
            } else {
                q("INSERT INTO pengumuman_timeline (kategori, judul, konten, program_studi, tanggal_mulai, tanggal_selesai, is_published) VALUES (?,?,?,?,?,?,?)",
                  [$kat, $judul, $konten, $prodi, $mulai, $selesai, $pub]);
                flash('success', 'Informasi timeline/pengumuman baru berhasil ditambahkan.');
            }
            redirect('informasi.php' . ($kat ? '?kategori=' . urlencode($kat) : ''));
        }
    } elseif ($act === 'toggle_publish') {
        $id = post_int('id');
        q("UPDATE pengumuman_timeline SET is_published = IF(is_published=1, 0, 1) WHERE id = ?", [$id]);
        flash('success', 'Status publikasi informasi berhasil diperbarui.');
        redirect('informasi.php' . ($katFilter ? '?kategori=' . urlencode($katFilter) : ''));
    } elseif ($act === 'delete') {
        $id = post_int('id');
        q("DELETE FROM pengumuman_timeline WHERE id = ?", [$id]);
        flash('success', 'Data timeline/pengumuman berhasil dihapus.');
        redirect('informasi.php');
    }
}

// Edit Mode
$editRow = null;
if ($action === 'edit') {
    $eid = get_int('id');
    $editRow = q_one("SELECT * FROM pengumuman_timeline WHERE id = ?", [$eid]);
}

// Filter Query
$where = ['1=1'];
$params = [];
if (!empty($katFilter)) {
    $where[] = 'kategori = ?';
    $params[] = $katFilter;
}
$list = q_all("SELECT * FROM pengumuman_timeline WHERE " . implode(' AND ', $where) . " ORDER BY (kategori LIKE 'Timeline%') DESC, tanggal_mulai DESC, id DESC", $params);

page_start(['title' => 'Informasi, Pengumuman, dan Timeline', 'active' => 'informasi.php', 'desc' => 'Kelola jadwal pembayaran UKT, pendaftaran, penempatan, pembekalan, pelaksanaan, laporan, dan penilaian PLP secara real-time.']);
?>

<div class="card" style="margin-bottom: 24px;">
  <?= card_head($editRow ? 'Edit Informasi / Timeline' : 'Tambah Informasi / Timeline Kegiatan', 'Kelola agenda dan pengumuman yang tampil langsung di akun mahasiswa', 'calendar') ?>
  <div style="padding: 16px 20px;">
    <form method="POST" action="informasi.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editRow['id'] ?? 0 ?>">

      <div class="grid" style="grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 14px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Kategori Agenda / Informasi *</label>
          <select name="kategori" required style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <?php foreach ($kategoriList as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= ($editRow['kategori'] ?? $katFilter) === $k ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Khusus Program Studi (Opsional)</label>
          <input type="text" name="program_studi" value="<?= e($editRow['program_studi'] ?? '') ?>" placeholder="Kosongkan jika berlaku untuk semua prodi" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
        </div>

        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Status Publikasi</label>
          <select name="is_published" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
            <option value="1" <?= ($editRow['is_published'] ?? 1) == 1 ? 'selected' : '' ?>>Publikasikan Sekarang (Aktif)</option>
            <option value="0" <?= ($editRow['is_published'] ?? 1) == 0 ? 'selected' : '' ?>>Draf (Simpan Dulu)</option>
          </select>
        </div>
      </div>

      <div style="margin-bottom: 14px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Judul Kegiatan / Informasi *</label>
        <input type="text" name="judul" value="<?= e($editRow['judul'] ?? '') ?>" required placeholder="Contoh: Jadwal Pembekalan Peserta PLP Bersama DPL" style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;">
        <?= field_err($errors, 'judul') ?>
      </div>

      <div style="margin-bottom: 14px;">
        <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Rincian Konten / Petunjuk Teknis *</label>
        <textarea name="konten" rows="3" required placeholder="Tuliskan keterangan lengkap, lokasi, ketentuan, dan informasi penting lainnya..." style="width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:6px;"><?= e($editRow['konten'] ?? '') ?></textarea>
        <?= field_err($errors, 'konten') ?>
      </div>

      <div class="grid" style="grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px;">
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Tanggal Mulai</label>
          <input type="date" name="tanggal_mulai" value="<?= e($editRow['tanggal_mulai'] ?? '') ?>" style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
        </div>
        <div>
          <label style="display:block; font-weight:600; font-size:0.88rem; margin-bottom:6px;">Tanggal Selesai</label>
          <input type="date" name="tanggal_selesai" value="<?= e($editRow['tanggal_selesai'] ?? '') ?>" style="width:100%; padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
        </div>
      </div>

      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn btn-primary"><?= icon('check-circle', 16) ?> <?= $editRow ? 'Simpan Perubahan' : 'Publikasikan Informasi' ?></button>
        <?php if ($editRow): ?>
          <a href="informasi.php" class="btn btn-outline">Batal Edit</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <?= card_head('Daftar Agenda & Pengumuman PLP', 'Total ' . count($list) . ' informasi terdaftar', 'calendar') ?>
  <div style="padding: 12px 20px; border-bottom: 1px solid var(--line); background:#fafbfb;">
    <form method="GET" action="informasi.php" style="display:flex; gap:12px; align-items:center;">
      <select name="kategori" onchange="this.form.submit()" style="padding:8px 12px; border:1px solid var(--line); border-radius:6px;">
        <option value="">Semua Kategori</option>
        <?php foreach ($kategoriList as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $katFilter === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($katFilter): ?>
        <a href="informasi.php" class="btn btn-sm btn-outline">Reset Filter</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Kategori</th>
          <th>Judul & Konten</th>
          <th>Rentang Waktu</th>
          <th>Cakupan</th>
          <th>Status</th>
          <th style="text-align:right;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($list)): ?>
          <tr><td colspan="6" class="empty">Belum ada agenda/pengumuman dalam kategori ini.</td></tr>
        <?php else: ?>
          <?php foreach ($list as $r): ?>
            <tr>
              <td><span class="badge badge-info"><?= e($r['kategori']) ?></span></td>
              <td>
                <strong><?= e($r['judul']) ?></strong>
                <p class="sub" style="margin:3px 0 0 0; font-size:0.84rem;"><?= e(mb_strimwidth($r['konten'], 0, 140, '...')) ?></p>
              </td>
              <td>
                <?php if ($r['tanggal_mulai']): ?>
                  <strong><?= e(tgl($r['tanggal_mulai'], 'short')) ?></strong>
                  <?php if ($r['tanggal_selesai']): ?>
                    <span class="sub">s.d. <?= e(tgl($r['tanggal_selesai'], 'short')) ?></span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="sub">Tentatif</span>
                <?php endif; ?>
              </td>
              <td><?= $r['program_studi'] ? '<span class="badge badge-warn">' . e($r['program_studi']) . '</span>' : '<span class="badge">Semua Prodi FITK</span>' ?></td>
              <td>
                <form method="POST" action="informasi.php" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_publish">
                  <input type="hidden" name="id" value="<?= $r['id'] ?>">
                  <button type="submit" class="badge <?= $r['is_published'] ? 'badge-ok' : 'badge-danger' ?>" style="cursor:pointer; border:none;">
                    <?= $r['is_published'] ? 'Publik' : 'Draf' ?>
                  </button>
                </form>
              </td>
              <td style="text-align:right;">
                <div style="display:inline-flex; gap:6px;">
                  <a href="informasi.php?action=edit&id=<?= $r['id'] ?>" class="btn btn-sm btn-outline">Edit</a>
                  <form method="POST" action="informasi.php" onsubmit="return confirm('Hapus informasi ini?');" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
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
