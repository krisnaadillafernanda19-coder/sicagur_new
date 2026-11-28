<?php
/** Kelompok Saya — SICAGUR+ FITK
 * Menampilkan rincian kelompok PLP, nomor kelompok, sekolah mitra, DPL, Guru Pamong,
 * serta daftar seluruh mahasiswa anggota kelompok (Nama, NIM, Program Studi, Jabatan).
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('kelompok.php');
$kelompok = kelompok_mahasiswa((int)$m['id']);

page_start([
    'title' => 'Kelompok Saya', 
    'active' => 'kelompok.php', 
    'desc' => 'Informasi regu kelompok PLP, sekolah penempatan mitra, dosen pembimbing, dan rekan kelompok.'
]);

if (!$kelompok):
?>
  <div class="card">
    <div class="empty">
      <?= icon('users', 36) ?>
      <h3>Belum Terdaftar dalam Kelompok</h3>
      <p>Administrator belum memasukkan Anda ke dalam kelompok PLP. Penentuan kelompok dilakukan setelah proses pendaftaran dan verifikasi berkas selesai.</p>
      <div style="margin-top:12px">
        <a href="index.php" class="btn btn-outline">Kembali ke Dashboard</a>
      </div>
    </div>
  </div>
<?php 
else:
  $anggota = anggota_kelompok((int)$kelompok['id']);
?>

<div class="card" style="margin-bottom:20px;border-top:4px solid var(--primary)">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:16px">
    <div>
      <span class="badge badge-info" style="font-size:12px;margin-bottom:6px">Nomor Kelompok: <?= e($kelompok['nomor_kelompok'] ?? '-') ?></span>
      <h2 style="margin:4px 0 6px"><?= e($kelompok['nama_kelompok'] ?? 'Kelompok PLP') ?></h2>
      <p style="color:var(--text-muted);font-size:13px;margin:0"><?= icon('map-pin', 14) ?> <?= e($kelompok['nama_lokasi'] ?? '-') ?> &mdash; <?= e($kelompok['sekolah_alamat'] ?? '') ?></p>
    </div>
    <div style="text-align:right">
      <span class="badge badge-secondary" style="font-size:12px">Status Saya: <b><?= e($kelompok['jabatan'] ?? 'Anggota') ?></b></span>
      <div style="margin-top:6px;font-size:12px;color:var(--text-muted)">Total Anggota: <b><?= count($anggota) ?> Mahasiswa</b></div>
    </div>
  </div>

  <div class="grid" style="grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:16px;background:var(--soft);padding:16px;border-radius:10px;border:1px solid var(--line)">
    <div>
      <div style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px">Dosen Pembimbing Lapangan (DPL)</div>
      <div style="font-weight:600;font-size:14px;color:var(--text)"><?= icon('user-check', 14) ?> <?= e($kelompok['dpl_nama'] ?? 'Belum ditentukan') ?></div>
      <?php if (!empty($kelompok['dpl_email'])): ?>
        <div style="font-size:12px;color:var(--text-muted)"><?= e($kelompok['dpl_email']) ?></div>
      <?php endif; ?>
      <?php if (!empty($kelompok['dpl_hp'])): ?>
        <div style="font-size:12px;color:var(--text-muted)">No. HP: <?= e($kelompok['dpl_hp']) ?></div>
      <?php endif; ?>
    </div>

    <div>
      <div style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px">Guru Pamong Sekolah</div>
      <div style="font-weight:600;font-size:14px;color:var(--text)"><?= icon('award', 14) ?> <?= e($kelompok['pamong_nama'] ?? 'Belum ditentukan') ?></div>
      <?php if (!empty($kelompok['pamong_hp'])): ?>
        <div style="font-size:12px;color:var(--text-muted)">No. HP: <?= e($kelompok['pamong_hp']) ?></div>
      <?php endif; ?>
      <div style="font-size:12px;color:var(--text-muted)">Mitra: <?= e($kelompok['nama_lokasi'] ?? '-') ?></div>
    </div>
  </div>
</div>

<div class="card">
  <?= card_head('Daftar Anggota Kelompok', count($anggota) . ' mahasiswa terdaftar', 'users') ?>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th style="width:50px">No</th>
          <th>Nama Lengkap</th>
          <th>NIM</th>
          <th>Program Studi</th>
          <th>Peran Kelompok</th>
          <th>Kontak</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($anggota as $i => $ag): 
          $isMe = ((int)$ag['mahasiswa_id'] === (int)$m['id']);
        ?>
          <tr style="<?= $isMe ? 'background:rgba(22, 101, 52, 0.05);font-weight:600' : '' ?>">
            <td><?= $i + 1 ?></td>
            <td>
              <?= e($ag['nama']) ?>
              <?php if ($isMe): ?>
                <span class="badge badge-info" style="margin-left:6px;font-size:10px">Saya</span>
              <?php endif; ?>
            </td>
            <td><code><?= e($ag['nim']) ?></code></td>
            <td><?= e($ag['program_studi'] ?? '-') ?></td>
            <td>
              <?php if ($ag['jabatan'] === 'Ketua'): ?>
                <span class="badge badge-primary"><?= icon('star', 12) ?> Ketua Kelompok</span>
              <?php else: ?>
                <span class="badge badge-secondary">Anggota</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($ag['no_hp'])): ?>
                <span style="font-size:12px"><?= e($ag['no_hp']) ?></span>
              <?php else: ?>
                <span class="sub"><?= e($ag['email'] ?? '-') ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card" style="margin-top:20px">
  <div class="callout" style="border-left-color:var(--info)">
    <?= icon('info', 20) ?>
    <div>
      <b>Koordinasi Kelompok & Pelaporan Bersama:</b>
      <p style="margin:4px 0 0;font-size:12.5px;color:var(--text)">
        Kelompok PLP bertugas melaksanakan kegiatan observasi persekolahan, pembelajaran kolaboratif, serta menyusun <b>Laporan Akhir Kelompok</b>. Laporan kelompok dapat diunggah melalui menu <a href="laporan.php"><b>Laporan Akhir PLP</b></a> oleh ketua maupun anggota kelompok.
      </p>
    </div>
  </div>
</div>

<?php endif; ?>
<?php page_end();
