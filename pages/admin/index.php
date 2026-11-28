<?php
/**
 * Dashboard Administrator - SICAGUR+ FITK
 * Fakultas Ilmu Tarbiyah dan Keguruan UIN Siber Syekh Nurjati Cirebon
 * Menampilkan statistik menyeluruh dan aktual sesuai spesifikasi Revisi FITK 2026.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$per = periode_aktif();

// 1. Data Statistik Pengguna & Mitra
$totalMhsPLP = (int)q_val("SELECT COUNT(*) FROM mahasiswa");
$totalSekolah = (int)q_val("SELECT COUNT(*) FROM lokasi WHERE status = 'Aktif'");
$totalPamong = (int)q_val("SELECT COUNT(*) FROM pamong");
$totalDPL = (int)q_val("SELECT COUNT(*) FROM dpl");
$totalMentor = (int)q_val("SELECT COUNT(*) FROM mentor");
$totalKelompok = (int)q_val("SELECT COUNT(*) FROM kelompok_plp");
$penempatanAktif = (int)q_val("SELECT COUNT(*) FROM penempatan WHERE status IN ('Belum Mulai','Berlangsung')");
$pendaftaranDiterima = (int)q_val("SELECT COUNT(*) FROM pendaftaran WHERE status = 'Diterima'");

// 2. Progres Logbook
$logTotal = (int)q_val("SELECT COUNT(*) FROM logbook");
$logDisetujui = (int)q_val("SELECT COUNT(*) FROM logbook WHERE status_validasi = 'Disetujui'");
$logMenunggu = (int)q_val("SELECT COUNT(*) FROM logbook WHERE status_validasi = 'Menunggu'");
$logPersen = $logTotal > 0 ? round(($logDisetujui / $logTotal) * 100, 1) : 0;

// 3. Progres Penilaian PLP
$penempatanTotal = (int)q_val("SELECT COUNT(*) FROM penempatan WHERE status <> 'Dibatalkan'");
$penilaianFinal = (int)q_val("SELECT COUNT(*) FROM penempatan WHERE status <> 'Dibatalkan' AND status_kelulusan IN ('Lulus','Tidak Lulus')");
$penilaianPublished = (int)q_val("SELECT COUNT(*) FROM penempatan WHERE is_published = 1");
$nilaiPersen = $penempatanTotal > 0 ? round(($penilaianFinal / $penempatanTotal) * 100, 1) : 0;

// 4. Progres Mentoring (Target 3x kunjungan per penugasan mentor)
$targetMentoring = (int)q_val("SELECT COALESCE(SUM(target_kunjungan), 0) FROM penugasan_mentor");
$realisasiMentoring = (int)q_val("SELECT COUNT(*) FROM kunjungan_mentoring WHERE status = 'Selesai'");
$mentorPersen = $targetMentoring > 0 ? round(($realisasiMentoring / $targetMentoring) * 100, 1) : 0;

// 5. Total Mahasiswa per Program Studi FITK
$mhsPerProdi = q_all("SELECT COALESCE(m.program_studi, 'Belum Ditentukan') AS prodi, COUNT(m.id) AS total_mhs,
                             SUM(CASE WHEN pd.status = 'Diterima' THEN 1 ELSE 0 END) AS mhs_diterima,
                             SUM(CASE WHEN pt.id IS NOT NULL AND pt.status <> 'Dibatalkan' THEN 1 ELSE 0 END) AS mhs_ditempatkan
                      FROM mahasiswa m
                      LEFT JOIN pendaftaran pd ON pd.mahasiswa_id = m.id AND pd.status <> 'Dibatalkan'
                      LEFT JOIN penempatan pt ON pt.mahasiswa_id = m.id AND pt.status <> 'Dibatalkan'
                      GROUP BY m.program_studi
                      ORDER BY total_mhs DESC");

// 6. Pengumuman & Timeline Terbaru
$pengumumanTerbaru = q_all("SELECT * FROM pengumuman_timeline WHERE is_published = 1 ORDER BY id DESC LIMIT 5");

// 7. Aktivitas Terbaru Lintas Role
$aktivitas = q_all("
 (SELECT CONCAT('Berkas ', u.nama, ' ', IF(b.status_verifikasi = 'Valid', 'divalidasi', 'diperiksa')) AS aktivitas, b.tanggal_verifikasi AS waktu, b.status_verifikasi AS status
    FROM berkas b JOIN pendaftaran pd ON pd.id = b.pendaftaran_id JOIN mahasiswa m ON m.id = pd.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE b.tanggal_verifikasi IS NOT NULL)
 UNION ALL
 (SELECT CONCAT(u.nama, ' ditempatkan di ', l.nama_lokasi), pt.created_at, 'Ditempatkan'
    FROM penempatan pt JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id JOIN lokasi l ON l.id = pt.lokasi_id)
 UNION ALL
 (SELECT CONCAT('Nilai ', pn.jenis_penilai, ' ', u.nama, ' disimpan (', pn.status, ')'), pn.updated_at, CONCAT('Skor ', FORMAT(pn.nilai, 1))
    FROM penilaian pn JOIN penempatan pt ON pt.id = pn.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id)
 UNION ALL
 (SELECT CONCAT('Kunjungan mentoring ke-', km.kunjungan_ke, ' di ', l.nama_lokasi, ' oleh ', um.nama), km.created_at, 'Mentoring'
    FROM kunjungan_mentoring km JOIN lokasi l ON l.id = km.lokasi_id JOIN mentor mt ON mt.id = km.mentor_id JOIN users um ON um.id = mt.user_id)
 ORDER BY waktu DESC LIMIT 6");

page_start(['title' => 'Dashboard Administrator', 'active' => 'index.php', 'desc' => 'Pusat komando operasional Pengenalan Lapangan Persekolahan (PLP) FITK UIN Siber Syekh Nurjati Cirebon.']);
?>

<div class="stats">
  <?= stat_card('Mahasiswa PLP', number_format($totalMhsPLP, 0, ',', '.'), "{$penempatanAktif} penempatan aktif", 'users') ?>
  <?= stat_card('Sekolah Mitra', number_format($totalSekolah, 0, ',', '.'), "Target integrasi ~114 sekolah", 'pin', 'blue') ?>
  <?= stat_card('DPL & Guru Pamong', "{$totalDPL} <small>DPL</small> · {$totalPamong} <small>Pamong</small>", "Pembimbing aktif lapangan", 'award') ?>
  <?= stat_card('Kelompok PLP', number_format($totalKelompok, 0, ',', '.'), "Terbagi di sekolah mitra", 'clipboard', 'gold') ?>
  <?= stat_card('Mentor Pimpinan', number_format($totalMentor, 0, ',', '.'), "Monitoring pimpinan fakultas", 'building') ?>
  <?= stat_card('Publikasi Nilai', "{$penilaianPublished}/{$penempatanTotal}", "{$penilaianFinal} nilai berstatus final", 'checks', 'blue') ?>
</div>

<!-- Kartu Ringkasan Progres Utama -->
<div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
  <div class="card" style="padding: 18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 8px;">
      <strong style="font-size:0.95rem;">Progres Logbook Harian</strong>
      <span class="badge badge-ok"><?= $logPersen ?>% Disetujui</span>
    </div>
    <div style="background:#e5ebe8; border-radius:8px; height:8px; overflow:hidden; margin-bottom:8px;">
      <div style="background:var(--primary); height:100%; width: <?= min(100, max(0, $logPersen)) ?>%;"></div>
    </div>
    <small style="color:var(--muted);"><?= $logDisetujui ?> disetujui · <?= $logMenunggu ?> menunggu validasi dari total <?= $logTotal ?> entri</small>
  </div>

  <div class="card" style="padding: 18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 8px;">
      <strong style="font-size:0.95rem;">Progres Penilaian 5 Aspek</strong>
      <span class="badge badge-info"><?= $nilaiPersen ?>% Lengkap</span>
    </div>
    <div style="background:#e5ebe8; border-radius:8px; height:8px; overflow:hidden; margin-bottom:8px;">
      <div style="background:#2563eb; height:100%; width: <?= min(100, max(0, $nilaiPersen)) ?>%;"></div>
    </div>
    <small style="color:var(--muted);"><?= $penilaianFinal ?> mahasiswa final · <?= $penempatanTotal - $penilaianFinal ?> menunggu penilaian DPL/Pamong</small>
  </div>

  <div class="card" style="padding: 18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 8px;">
      <strong style="font-size:0.95rem;">Progres Mentoring Pimpinan</strong>
      <span class="badge badge-warn"><?= $mentorPersen ?>% Kunjungan</span>
    </div>
    <div style="background:#e5ebe8; border-radius:8px; height:8px; overflow:hidden; margin-bottom:8px;">
      <div style="background:var(--gold); height:100%; width: <?= min(100, max(0, $mentorPersen)) ?>%;"></div>
    </div>
    <small style="color:var(--muted);"><?= $realisasiMentoring ?> kunjungan selesai dari target <?= $targetMentoring ?> kunjungan (3x per sekolah)</small>
  </div>
</div>

<div class="grid g-main2">
  <!-- Kolom Kiri: Breakdown Mahasiswa per Prodi FITK -->
  <div class="card">
    <?= card_head('Mahasiswa Berdasarkan Program Studi FITK', 'Distribusi peserta PLP per jurusan', 'database', '<a href="persyaratan.php" class="btn btn-sm btn-outline">Kelola Persyaratan</a>') ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Program Studi</th>
            <th style="text-align:center;">Total Mhs</th>
            <th style="text-align:center;">Diterima</th>
            <th style="text-align:center;">Ditempatkan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($mhsPerProdi)): ?>
            <tr><td colspan="4" class="empty">Belum ada data mahasiswa terdaftar.</td></tr>
          <?php else: ?>
            <?php foreach ($mhsPerProdi as $p): ?>
              <tr>
                <td><strong><?= e($p['prodi']) ?></strong></td>
                <td style="text-align:center;"><span class="badge badge-info"><?= $p['total_mhs'] ?></span></td>
                <td style="text-align:center;"><?= $p['mhs_diterima'] ?></td>
                <td style="text-align:center;"><?= $p['mhs_ditempatkan'] > 0 ? '<span class="badge badge-ok">' . $p['mhs_ditempatkan'] . '</span>' : '-' ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Kolom Kanan: Pengumuman, Timeline & Aktivitas -->
  <div style="display:flex; flex-direction:column; gap:20px;">
    <!-- Informasi & Timeline Terkini -->
    <div class="card">
      <?= card_head('Pengumuman & Timeline Terkini', 'Jadwal dan informasi resmi PLP', 'calendar', '<a href="informasi.php" class="btn btn-sm btn-outline">Kelola</a>') ?>
      <?php if (empty($pengumumanTerbaru)): ?>
        <div class="empty"><p>Belum ada pengumuman yang dipublikasikan.</p></div>
      <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:10px; padding: 14px 18px;">
          <?php foreach ($pengumumanTerbaru as $info): ?>
            <div style="padding:10px 12px; background:#f8faf9; border-left:4px solid var(--primary); border-radius:4px;">
              <div style="display:flex; justify-content:space-between; align-items:center;">
                <span class="badge badge-info" style="font-size:0.75rem;"><?= e($info['kategori']) ?></span>
                <?php if ($info['tanggal_mulai']): ?>
                  <small style="color:var(--muted);"><?= e(tgl($info['tanggal_mulai'], 'short')) ?> s.d. <?= e(tgl($info['tanggal_selesai'], 'short')) ?></small>
                <?php endif; ?>
              </div>
              <strong style="display:block; margin:6px 0 3px 0; font-size:0.92rem;"><?= e($info['judul']) ?></strong>
              <p style="margin:0; font-size:0.85rem; color:var(--muted); line-height:1.4;"><?= e(mb_strimwidth($info['konten'], 0, 110, '...')) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Aktivitas Terbaru -->
    <div class="card">
      <?= card_head('Aktivitas Terbaru Sistem', 'Log pembaruan lintas operasional', 'activity') ?>
      <?php if (!$aktivitas): ?>
        <div class="empty" style="padding:20px"><p>Belum ada aktivitas tercatat.</p></div>
      <?php else: ?>
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>Aktivitas</th><th>Waktu</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($aktivitas as $a): ?>
                <tr>
                  <td><?= e($a['aktivitas']) ?></td>
                  <td><strong><?= e(tgl($a['waktu'], 'short')) ?></strong><span class="sub"><?= e(date('H.i', strtotime($a['waktu']))) ?> WIB</span></td>
                  <td><?= badge($a['status'], str_starts_with($a['status'], 'Skor') ? 'warn' : null) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php page_end(); ?>
