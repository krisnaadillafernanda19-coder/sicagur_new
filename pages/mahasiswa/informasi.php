<?php
/**
 * Informasi, Timeline & Persyaratan PLP Mahasiswa - SICAGUR+ FITK
 * Menampilkan persyaratan spesifik sesuai program studi mahasiswa FITK dan jadwal agenda resmi.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('informasi.php');
$per = periode_aktif();

$prodiMhs = $m['program_studi'] ?? '';

// 1. Ambil Persyaratan Khusus Program Studi Mahasiswa dari Database
$syaratProdi = q_all("SELECT * FROM persyaratan_prodi WHERE is_published = 1 AND (program_studi = ? OR program_studi = 'Semua') ORDER BY is_wajib DESC, jenis ASC, id ASC", [$prodiMhs]);

// 2. Ambil Timeline & Pengumuman Resmi dari Database
$timelines = q_all("SELECT * FROM pengumuman_timeline WHERE is_published = 1 AND (program_studi IS NULL OR program_studi = '' OR program_studi = ?) ORDER BY (kategori LIKE 'Timeline%') DESC, tanggal_mulai ASC, id ASC", [$prodiMhs]);

page_start([
    'title' => 'Persyaratan & Timeline PLP',
    'active' => 'informasi.php',
    'desc' => 'Ketentuan resmi, timeline pembayaran UKT, jadwal agenda, dan persyaratan dokumen Pengenalan Lapangan Persekolahan (PLP) FITK.'
]);
?>

<!-- Header Program Studi Mahasiswa -->
<div class="card" style="background: linear-gradient(135deg, rgba(7,62,48,0.06) 0%, rgba(210,162,59,0.08) 100%); border-left: 4px solid var(--primary); margin-bottom: 24px;">
  <div style="display:flex; align-items:flex-start; gap:16px; flex-wrap:wrap;">
    <div style="width:48px; height:48px; border-radius:12px; background:var(--ok-bg); color:var(--primary); display:grid; place-items:center; flex:none;">
      <?= icon('grad', 26) ?>
    </div>
    <div style="flex:1; min-width:260px;">
      <span class="badge badge-info" style="margin-bottom:4px;">PROGRAM STUDI: <?= strtoupper(e($prodiMhs)) ?></span>
      <h2 style="margin:2px 0 6px; font-size:1.2rem; color:var(--primary);">Panduan & Persyaratan PLP FITK 2026</h2>
      <p style="margin:0; font-size:0.88rem; color:var(--text); line-height:1.5;">
        Halaman ini memuat persyaratan pendaftaran yang telah disesuaikan secara khusus untuk jurusan <b><?= e($prodiMhs) ?></b> di Fakultas Ilmu Tarbiyah dan Keguruan (FITK) UIN Siber Syekh Nurjati Cirebon.
      </p>
    </div>
  </div>
</div>

<div class="grid g-main2" style="margin-bottom: 24px;">
  <!-- Kolom 1: Persyaratan Khusus Program Studi Mahasiswa -->
  <div class="card">
    <?= card_head('Persyaratan Jurusan: ' . $prodiMhs, 'Daftar dokumen dan kriteria kelayakan pendaftaran', 'clipboard') ?>
    <div style="padding: 16px 20px;">
      <?php if (empty($syaratProdi)): ?>
        <p class="sub">Belum ada persyaratan khusus yang dipublikasikan untuk program studi ini.</p>
      <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:14px;">
          <?php foreach ($syaratProdi as $idx => $sp): ?>
            <div style="padding:12px 14px; background:#f8faf9; border:1px solid var(--line); border-radius:6px;">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                <span class="badge <?= $sp['is_wajib'] ? 'badge-warn' : 'badge' ?>" style="font-size:0.75rem;">
                  <?= $sp['is_wajib'] ? 'Wajib Dipenuhi' : 'Kondisional / Opsional' ?>
                </span>
                <span class="badge badge-info" style="font-size:0.75rem;"><?= e($sp['jenis']) ?></span>
              </div>
              <strong style="display:block; font-size:0.92rem; color:var(--primary); margin: 6px 0 3px 0;">
                <?= ($idx + 1) ?>. <?= e($sp['nama_persyaratan']) ?>
              </strong>
              <?php if ($sp['deskripsi']): ?>
                <p style="margin:0 0 8px 0; font-size:0.84rem; color:var(--muted); line-height:1.45;"><?= e($sp['deskripsi']) ?></p>
              <?php endif; ?>

              <?php if ($sp['dokumen_template']): ?>
                <div style="margin-top:6px;">
                  <a href="../template_download.php?id=<?= (int) $sp['id'] ?>" target="_blank" class="badge badge-ok" style="text-decoration:none;">
                    <?= icon('download', 13) ?> Unduh Template Format Resmi
                  </a>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Kolom 2: Skema Pelaksanaan PLP FITK 2026 -->
  <div class="card">
    <?= card_head('Skema Pelaksanaan PLP FITK', 'Berdasarkan Juknis PLP FITK 2026', 'building') ?>
    <div style="padding: 16px 20px;">
      <div style="display:flex; flex-direction:column; gap:12px;">
        <div style="padding:10px 12px; background:#f8faf9; border-left:4px solid var(--primary); border-radius:4px;">
          <strong style="color:var(--primary); font-size:0.92rem;">1. PLP Reguler</strong>
          <p style="margin:3px 0 0; font-size:0.83rem; color:var(--muted); line-height:1.45;">
            Dilaksanakan di Sekolah &amp; Madrasah yang telah memiliki Nota Kesepahaman (MoU) di wilayah Ciayumajakuning. Mahasiswa ditempatkan secara berkelompok oleh fakultas.
          </p>
        </div>

        <div style="padding:10px 12px; background:#f8faf9; border-left:4px solid var(--gold); border-radius:4px;">
          <strong style="color:#92400e; font-size:0.92rem;">2. PLP Rekognisi</strong>
          <p style="margin:3px 0 0; font-size:0.83rem; color:var(--muted); line-height:1.45;">
            Pengakuan pengalaman mengajar bagi mahasiswa yang telah aktif mengajar di satuan pendidikan formal. Melampirkan SK/Surat Tugas mengajar dan menghasilkan artikel ilmiah terakreditasi SINTA.
          </p>
        </div>

        <div style="padding:10px 12px; background:#f8faf9; border-left:4px solid #2563eb; border-radius:4px;">
          <strong style="color:#1e40af; font-size:0.92rem;">3. PLP Jalur PJJ (Pendidikan Jarak Jauh)</strong>
          <p style="margin:3px 0 0; font-size:0.83rem; color:var(--muted); line-height:1.45;">
            Khusus mahasiswa program PJJ. Mahasiswa dapat mengusulkan sekolah tujuan mandiri dan mengunggah dokumen kemitraan/MoU untuk diverifikasi oleh administrator.
          </p>
        </div>

        <div style="padding:10px 12px; background:#f8faf9; border-left:4px solid #7c3aed; border-radius:4px;">
          <strong style="color:#5b21b6; font-size:0.92rem;">4. PLP-KKN Terintegrasi Internasional</strong>
          <p style="margin:3px 0 0; font-size:0.83rem; color:var(--muted); line-height:1.45;">
            Dilaksanakan di Sekolah Indonesia Luar Negeri (SILN) di Malaysia dan Saudi Arabia melalui seleksi dan pembekalan terpusat.
          </p>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Timeline & Agenda Kegiatan PLP -->
<div class="card">
  <?= card_head('Agenda, Timeline UKT & Jadwal Pelaksanaan PLP 2026', 'Jadwal operasional yang berlaku untuk periode berjalan', 'calendar') ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Kategori Agenda</th>
          <th>Nama Kegiatan / Informasi</th>
          <th>Jadwal Pelaksanaan</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($timelines)): ?>
          <tr><td colspan="4" class="empty">Belum ada agenda atau timeline yang diterbitkan.</td></tr>
        <?php else: ?>
          <?php foreach ($timelines as $t): ?>
            <tr>
              <td><span class="badge badge-info"><?= e($t['kategori']) ?></span></td>
              <td>
                <strong style="color:var(--primary);"><?= e($t['judul']) ?></strong>
                <p class="sub" style="margin:3px 0 0; font-size:0.84rem;"><?= e($t['konten']) ?></p>
              </td>
              <td>
                <?php if ($t['tanggal_mulai']): ?>
                  <strong><?= e(tgl($t['tanggal_mulai'], 'mid')) ?></strong>
                  <?php if ($t['tanggal_selesai']): ?>
                    <span class="sub">s.d. <?= e(tgl($t['tanggal_selesai'], 'mid')) ?></span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="sub">Tentatif</span>
                <?php endif; ?>
              </td>
              <td><span class="badge badge-ok">Aktif</span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end(); ?>
