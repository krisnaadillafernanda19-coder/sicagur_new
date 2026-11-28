<?php
/**
 * Dashboard Mahasiswa - SICAGUR+ FITK
 * Pengenalan Lapangan Persekolahan (PLP) FITK UIN Siber Syekh Nurjati Cirebon
 * Menampilkan profil lengkap, status UKT, pendaftaran, kelompok, penempatan, logbook, laporan, dan nilai.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('index.php');
$per = periode_aktif();

$pd = pendaftaran_aktif((int)$m['id']);
$pt = mhs_penempatan((int)$m['id']);
$br = $pd ? berkas_ringkasan((int)$pd['id']) : null;
$lg = $pt ? logbook_ringkasan((int)$pt['id']) : null;
$kelompok = kelompok_mahasiswa((int)$m['id']);
$targetLog = (int)($per['target_hari_logbook'] ?? 36);

// Status UKT Mahasiswa
$statusUKT = $m['status_ukt'] ?? 'Menunggu Verifikasi';
$isPJJ = (bool)($m['is_pjj'] ?? false);

// Status Laporan Akhir (Individu & Kelompok)
$laporanIndividu = q_one("SELECT * FROM laporan_plp WHERE mahasiswa_id = ? AND jenis_laporan = 'Individu' ORDER BY id DESC LIMIT 1", [$m['id']]);
$laporanKelompok = $kelompok ? q_one("SELECT * FROM laporan_plp WHERE kelompok_id = ? AND jenis_laporan = 'Kelompok' ORDER BY id DESC LIMIT 1", [$kelompok['id']]) : null;

// Progres Kegiatan
$progKeg = 0; $minggu = null;
if ($pt) {
    $span = max(1, strtotime($pt['tanggal_selesai']) - strtotime($pt['tanggal_mulai']));
    $progKeg = (int)max(0, min(100, round((time() - strtotime($pt['tanggal_mulai'])) / $span * 100)));
    $minggu = minggu_ke($pt['tanggal_mulai'], $pt['tanggal_selesai']);
}

// Status Penilaian Resmi Juknis 2026 (Hanya jika Admin sudah memublikasikan)
$nilaiTerbit = false;
$nilaiAkhir = null;
$predikat = null;
if ($pt && !empty($pt['is_published']) && $pt['nilai_akhir'] !== null) {
    $nilaiTerbit = true;
    $nilaiAkhir = (float)$pt['nilai_akhir'];
    $predikat = predikat_juknis_2026($nilaiAkhir);
}

// Pengumuman Terkini untuk Prodi Mahasiswa
$infoProdi = q_all("SELECT * FROM pengumuman_timeline WHERE is_published = 1 AND (program_studi IS NULL OR program_studi = '' OR program_studi = ?) ORDER BY id DESC LIMIT 3", [$m['program_studi']]);

page_start([
    'title' => 'Dashboard Mahasiswa',
    'h1' => 'Dashboard Mahasiswa PLP FITK',
    'active' => 'index.php',
    'desc' => 'Portal resmi pengelolaan Pengenalan Lapangan Persekolahan (PLP) FITK UIN Siber Syekh Nurjati Cirebon.',
    'badge' => $per ? '<span class="badge badge-ok">Periode aktif · ' . e($per['nama']) . '</span>' : ''
]);
?>

<!-- Alert Status Pembayaran UKT & Pembatasan Pendaftaran jika Belum Lunas -->
<?php if ($statusUKT !== 'Lunas'): ?>
  <div class="callout" style="background:#fef2f2; border-left:4px solid #ef4444; color:#991b1b; margin-bottom:20px;">
    <?= icon('alert', 22) ?>
    <div>
      <strong style="font-size:0.95rem;">Perhatian: Status UKT Belum Terverifikasi (<?= e($statusUKT) ?>)</strong>
      <p style="margin:4px 0 0 0; font-size:0.86rem; line-height:1.45;">
        Sesuai ketentuan akademik FITK, mahasiswa wajib menyelesaikan pembayaran UKT semester berjalan sebelum dapat melakukan pendaftaran PLP. Anda tetap dapat melihat jadwal timeline dan dokumen persyaratan pada menu <b>Persyaratan & Timeline</b>.
      </p>
    </div>
  </div>
<?php endif; ?>

<!-- Kartu Profil & Identitas Mahasiswa PLP -->
<div class="card" style="margin-bottom: 24px; padding: 18px 22px; background: linear-gradient(135deg, #f8faf9 0%, #eef5f2 100%); border-left: 4px solid var(--primary);">
  <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:16px;">
    <div>
      <span class="badge badge-info" style="margin-bottom:6px;"><?= $isPJJ ? 'JALUR PJJ / KEMITRAAN MANDIRI' : 'JALUR PLP REGULER FITK' ?></span>
      <h2 style="margin:0 0 4px 0; font-size:1.25rem; color:var(--primary);"><?= e($_SESSION['user']['nama']) ?></h2>
      <p style="margin:0; font-size:0.88rem; color:var(--muted);">
        NIM: <b><?= e($m['nim']) ?></b> · Program Studi: <b><?= e($m['program_studi']) ?></b> · Semester: <b><?= e($m['semester'] ?: '6') ?></b>
      </p>
    </div>
    <div style="display:flex; gap:10px; align-items:center;">
      <div style="text-align:right;">
        <small style="display:block; color:var(--muted); font-size:0.75rem;">STATUS UKT AKADEMIK</small>
        <span class="badge <?= $statusUKT === 'Lunas' ? 'badge-ok' : 'badge-danger' ?>" style="font-size:0.85rem; font-weight:700;">
          <?= $statusUKT === 'Lunas' ? '✓ UKT Lunas' : '✗ Belum Lunas' ?>
        </span>
      </div>
      <div style="text-align:right; border-left:1px solid #cbd5e1; padding-left:12px;">
        <small style="display:block; color:var(--muted); font-size:0.75rem;">STATUS PENDAFTARAN</small>
        <?= badge($pd ? $pd['status'] : 'Belum Daftar') ?>
      </div>
    </div>
  </div>
</div>

<!-- Statistik Utama Mahasiswa -->
<div class="stats">
  <?= stat_card('Kelompok PLP', $kelompok ? e($kelompok['nomor_kelompok']) : 'Belum ada', $kelompok ? e($kelompok['nama_kelompok']) : 'Diatur oleh Admin', 'users', 'gold') ?>
  <?= stat_card('Sekolah Mitra', e($pt['nama_lokasi'] ?? ($kelompok['nama_lokasi'] ?? 'Belum ditempatkan')), $pt ? 'Penempatan aktif' : 'Menunggu plotting', 'pin', 'blue') ?>
  <?= stat_card('DPL & Pamong', ($pt['dpl_nama'] ?? ($kelompok['dpl_nama'] ?? 'Belum ada')), ($pt['pamong_nama'] ?? ($kelompok['pamong_nama'] ?? 'Pamong belum ada')), 'award') ?>
  <?= stat_card('Logbook Harian', $lg ? $lg['disetujui'] . ' <small>disetujui</small>' : '0', $lg ? "{$lg['menunggu']} menunggu verifikasi" : 'Dokumentasi Google Drive', 'book') ?>
  <?= stat_card('Laporan Akhir', ($laporanIndividu ? $laporanIndividu['status_pemeriksaan'] : 'Belum kumpul'), $laporanKelompok ? 'Laporan kelompok: ' . $laporanKelompok['status_pemeriksaan'] : 'Individu & Kelompok', 'file', 'gold') ?>
  <?= stat_card('Nilai Akhir PLP', $nilaiTerbit ? number_format($nilaiAkhir, 1) : 'Belum Publik', $nilaiTerbit ? "Predikat: {$predikat[0]} ({$predikat[2]})" : 'Menunggu publikasi Admin', 'grad', $nilaiTerbit ? 'ok' : 'blue') ?>
</div>

<div class="grid g2">
  <!-- Kolom Kiri: Progres & Agenda -->
  <div class="card">
    <?= card_head('Progres Pelaksanaan PLP', 'Capaian tahapan dan instrumen kegiatan', 'activity') ?>
    <div style="padding: 16px 20px;">
      <div style="margin-bottom:14px;">
        <div style="display:flex; justify-content:space-between; font-size:12.5px; margin-bottom:6px;">
          <span>Pelaksanaan Praktik Sekolah</span><b><?= $progKeg ?>%</b>
        </div>
        <div class="progress"><i style="width:<?= $progKeg ?>%"></i></div>
      </div>

      <div style="margin-bottom:14px;">
        <div style="display:flex; justify-content:space-between; font-size:12.5px; margin-bottom:6px;">
          <span>Logbook & Portofolio Drive Disetujui</span><b><?= $lg ? min(100, round(($lg['disetujui'] / $targetLog) * 100)) : 0 ?>%</b>
        </div>
        <div class="progress"><i style="width:<?= $lg ? min(100, round(($lg['disetujui'] / $targetLog) * 100)) : 0 ?>%"></i></div>
        <small style="color:var(--muted);"><?= (int)($lg['disetujui'] ?? 0) ?> disetujui dari target <?= $targetLog ?> hari praktik</small>
      </div>

      <div class="callout" style="background:#eff6ff; border-left:4px solid #3b82f6; color:#1e40af; margin-top:16px;">
        <?= icon('pin', 18) ?>
        <div>
          <b>Penempatan Anda:</b><br>
          <?= $pt ? e($pt['nama_lokasi']) . ' (' . e($pt['lokasi_alamat'] ?: 'Sekolah Mitra') . ')' : 'Lokasi penempatan Anda sedang dalam proses penetapan oleh panitia PLP FITK.' ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Pengumuman Khusus Prodi Mahasiswa -->
  <div class="card">
    <?= card_head('Pengumuman & Timeline PLP FITK', 'Informasi resmi dari Fakultas dan Program Studi', 'calendar', '<a href="informasi.php" class="btn btn-sm btn-outline">Lihat Semua</a>') ?>
    <div style="padding: 14px 20px;">
      <?php if (empty($infoProdi)): ?>
        <p class="sub">Belum ada pengumuman khusus untuk program studi Anda.</p>
      <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:12px;">
          <?php foreach ($infoProdi as $ip): ?>
            <div style="padding:10px 12px; background:#f8faf9; border-left:3px solid var(--primary); border-radius:4px;">
              <div style="display:flex; justify-content:space-between;">
                <span class="badge badge-info" style="font-size:0.75rem;"><?= e($ip['kategori']) ?></span>
                <?php if ($ip['tanggal_mulai']): ?><small style="color:var(--muted);"><?= e(tgl($ip['tanggal_mulai'], 'short')) ?></small><?php endif; ?>
              </div>
              <strong style="display:block; margin:5px 0 2px 0; font-size:0.9rem;"><?= e($ip['judul']) ?></strong>
              <p style="margin:0; font-size:0.83rem; color:var(--muted);"><?= e(mb_strimwidth($ip['konten'], 0, 100, '...')) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php page_end(); ?>
