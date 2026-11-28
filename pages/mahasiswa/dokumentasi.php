<?php
/** Dokumentasi & Portofolio Google Drive — SICAGUR+ FITK
 * Pengelolaan tautan Google Drive dokumentasi dan portofolio kegiatan PLP.
 * Sesuai arahan Wadek FITK: Fitur upload foto fisik digantikan sepenuhnya dengan Google Drive.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('dokumentasi.php');
$pt = mhs_penempatan((int)$m['id']);
$per = periode_aktif();

if (!$pt) {
    page_start(['title' => 'Dokumentasi Google Drive', 'active' => 'logbook.php', 'desc' => 'Kelola tautan Google Drive dokumentasi kegiatan PLP.']);
    echo '<div class="card"><div class="empty">' . icon('folder', 32) . '<h3>Dokumentasi belum tersedia</h3><p>Dokumentasi dapat dikelola setelah Anda ditempatkan di sekolah mitra dan mengisi logbook.</p></div></div>';
    page_end(); exit;
}
$ptId = (int)$pt['id'];
$errors = [];

if (is_post()) {
    csrf_check();
    $act = post('action');
    $id = post_int('id');

    if ($act === 'hapus') {
        $d = q_one("SELECT dk.* FROM dokumentasi dk JOIN logbook lg ON lg.id = dk.logbook_id WHERE dk.id = ? AND lg.penempatan_id = ?", [$id, $ptId]);
        if ($d) {
            if (!empty($d['path_file'])) {
                delete_upload($d['path_file']);
            }
            q("DELETE FROM dokumentasi WHERE id = ?", [$id]);
            flash('success', 'Dokumentasi tautan berhasil dihapus.');
        } else {
            flash('danger', 'Data dokumentasi tidak ditemukan.');
        }
        redirect('dokumentasi.php');
    }

    if ($act === 'simpan') {
        $d = [
            'judul'            => post('judul'),
            'tanggal_kegiatan' => post('tanggal_kegiatan'),
            'logbook_id'       => post('logbook_id'),
            'link_drive'       => trim(post('link_drive') ?? ''),
            'keterangan'       => post('keterangan')
        ];

        $rules = [
            'judul'            => ['label' => 'Judul dokumentasi', 'rules' => 'required|max:150'],
            'tanggal_kegiatan' => ['label' => 'Tanggal kegiatan', 'rules' => 'required|date'],
            'logbook_id'       => ['label' => 'Entri logbook terkait', 'rules' => 'required|int'],
            'link_drive'       => ['label' => 'Tautan Google Drive', 'rules' => 'required'],
            'keterangan'       => ['label' => 'Keterangan', 'rules' => 'max:500'],
        ];

        $errors = validate($d, $rules);

        if (!$errors && !q_val("SELECT id FROM logbook WHERE id = ? AND penempatan_id = ?", [(int)$d['logbook_id'], $ptId])) {
            $errors['logbook_id'] = 'Entri logbook tidak valid.';
        }
        if (!$errors && !validasi_link_drive($d['link_drive'])) {
            $errors['link_drive'] = 'Tautan harus berupa tautan Google Drive atau Google Docs yang valid (contoh: https://drive.google.com/...)';
        }

        if (!$errors) {
            // Simpan ke dokumentasi
            q("INSERT INTO dokumentasi (logbook_id, judul, tanggal_kegiatan, link_drive, keterangan, status_verifikasi) 
               VALUES (?, ?, ?, ?, ?, 'Menunggu')",
              [(int)$d['logbook_id'], $d['judul'], $d['tanggal_kegiatan'], $d['link_drive'], $d['keterangan'] !== '' ? $d['keterangan'] : null]);

            // Sinkronkan juga ke tabel logbook.link_drive bila belum ada
            q("UPDATE logbook SET link_drive = ? WHERE id = ? AND (link_drive IS NULL OR link_drive = '')",
              [$d['link_drive'], (int)$d['logbook_id']]);

            flash('success', 'Tautan dokumentasi Google Drive berhasil disimpan dan dapat diakses oleh DPL serta Guru Pamong.');
            redirect('dokumentasi.php');
        }
        old_set($d);
    }
}

// Ambil semua dokumentasi (baik link Drive maupun arsip foto lama)
$doks = q_all("SELECT dk.*, lg.tanggal AS log_tanggal, lg.kegiatan AS log_kegiatan 
               FROM dokumentasi dk 
               JOIN logbook lg ON lg.id = dk.logbook_id 
               WHERE lg.penempatan_id = ? 
               ORDER BY dk.id DESC", [$ptId]);

$logs = q_all("SELECT id, tanggal, LEFT(kegiatan, 50) k FROM logbook WHERE penempatan_id = ? ORDER BY tanggal DESC", [$ptId]);
$v = fn($k, $fb = '') => $_SESSION['_old'][$k] ?? $fb;

page_start([
    'title' => 'Dokumentasi & Portofolio Google Drive', 
    'active' => 'logbook.php', 
    'desc' => 'Kelola tautan dokumentasi video, foto kegiatan, dan portofolio PLP berbasis cloud Google Drive.'
]);
?>

<div class="alert alert-info">
  <?= icon('check-circle', 18) ?>
  <div>
    <b>Kebijakan Dokumentasi SICAGUR+ FITK:</b> Seluruh dokumentasi kegiatan PLP (foto, video, instrumen, dan bukti kependidikan) menggunakan tautan <b>Google Drive</b>. Pastikan setelan izin akses Google Drive Anda diatur ke <b>"Anyone with the link can view" (Siapa saja yang memiliki link dapat melihat)</b>.
  </div>
</div>

<div class="stats">
  <?= stat_card('Total Dokumentasi', (string)count($doks), 'Tautan Google Drive & arsip terdaftar', 'folder') ?>
  <?= stat_card('Entri Logbook', (string)count($logs), 'Aktivitas harian PLP tercatat', 'calendar', 'blue') ?>
  <?= stat_card('Metode Penyimpanan', 'Google Drive', 'Bebas batasan ukuran server FITK', 'cloud', 'green') ?>
</div>

<div class="grid g-main">
  <div class="card">
    <?= card_head('Daftar Tautan Dokumentasi & Portofolio', count($doks) . ' bukti kegiatan terdaftar', 'folder') ?>
    <?php if (!$doks): ?>
      <div class="empty">
        <h3>Belum ada dokumentasi</h3>
        <p>Gunakan formulir di sebelah kanan untuk menautkan folder/file Google Drive dokumentasi kegiatan PLP Anda.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Judul & Tanggal</th>
              <th>Aktivitas Terkait</th>
              <th>Tautan / Bukti</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($doks as $d): ?>
              <tr>
                <td>
                  <b><?= e($d['judul']) ?></b>
                  <span class="sub"><?= e(tgl($d['tanggal_kegiatan'] ?? $d['log_tanggal'], 'mid')) ?></span>
                  <?php if (!empty($d['keterangan'])): ?>
                    <p style="font-size:11.5px;color:var(--text-muted);margin:3px 0 0"><?= e($d['keterangan']) ?></p>
                  <?php endif; ?>
                </td>
                <td>
                  <span style="font-size:12px;color:var(--text)"><?= e(mb_strimwidth($d['log_kegiatan'] ?? '-', 0, 40, '…')) ?></span>
                </td>
                <td>
                  <?php if (!empty($d['link_drive'])): ?>
                    <a href="<?= e($d['link_drive']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline" style="padding:4px 10px;font-size:11.5px;display:inline-flex;align-items:center;gap:4px">
                      <?= icon('external-link', 13) ?> Buka di Drive
                    </a>
                  <?php elseif (!empty($d['path_file'])): ?>
                    <a target="_blank" rel="noopener" href="../file.php?t=dokumentasi&id=<?= (int)$d['id'] ?>" class="badge badge-secondary">
                      <?= icon('image', 12) ?> Lihat Foto Lama
                    </a>
                  <?php else: ?>
                    <span class="sub">-</span>
                  <?php endif; ?>
                </td>
                <td class="act">
                  <form method="post" class="inline" data-confirm="Hapus dokumentasi ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="hapus">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <button class="lnk" type="submit" style="color:var(--danger)">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <?= card_head('Tambah Tautan Google Drive', 'Tautkan bukti kegiatan ke logbook harian', 'link') ?>
    <?php if (!$logs): ?>
      <div class="alert alert-warning">
        <?= icon('alert', 18) ?>
        <div>Buat minimal satu entri <a href="logbook.php"><b>logbook</b></a> terlebih dahulu, karena dokumentasi dikaitkan dengan kegiatan harian.</div>
      </div>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="simpan">
        
        <div class="field">
          <label>Judul Dokumentasi *</label>
          <input class="input" name="judul" maxlength="150" placeholder="Contoh: Video Praktik Pembelajaran Matematika Kelas VIII" value="<?= e($v('judul')) ?>">
          <?= field_err($errors, 'judul') ?>
        </div>

        <div class="field">
          <label>Tanggal Kegiatan *</label>
          <input class="input" type="date" name="tanggal_kegiatan" max="<?= date('Y-m-d') ?>" value="<?= e($v('tanggal_kegiatan', date('Y-m-d'))) ?>">
          <?= field_err($errors, 'tanggal_kegiatan') ?>
        </div>

        <div class="field">
          <label>Kaitkan ke Entri Logbook *</label>
          <select class="select" name="logbook_id">
            <option value="">— Pilih Aktivitas Harian —</option>
            <?php foreach ($logs as $l): ?>
              <option value="<?= (int)$l['id'] ?>" <?= (string)$l['id'] === (string)$v('logbook_id') ? 'selected' : '' ?>>
                <?= e(tgl($l['tanggal'], 'mid')) ?> — <?= e($l['k']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'logbook_id') ?>
        </div>

        <div class="field">
          <label>Tautan URL Google Drive *</label>
          <input class="input" name="link_drive" type="url" placeholder="https://drive.google.com/drive/folders/... atau https://docs.google.com/..." value="<?= e($v('link_drive')) ?>">
          <?= field_err($errors, 'link_drive') ?>
          <span class="hint">Pastikan setelan berbagi Drive adalah <b>"Anyone with the link can view"</b>.</span>
        </div>

        <div class="field">
          <label>Keterangan Tambahan</label>
          <textarea class="textarea" style="min-height:60px" name="keterangan" placeholder="Catatan singkat isi berkas, modul, atau video..."><?= e($v('keterangan')) ?></textarea>
          <?= field_err($errors, 'keterangan') ?>
        </div>

        <div class="form-actions">
          <button class="btn btn-primary" type="submit">
            <?= icon('link', 16) ?> Simpan Tautan Dokumentasi
          </button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php old_clear(); page_end();
