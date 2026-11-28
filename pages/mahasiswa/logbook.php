<?php
/** Logbook Harian Mahasiswa — SICAGUR+ FITK
 * Catat aktivitas harian PLP, refleksi, kendala, solusi, dan tautan Google Drive.
 * Sesuai arahan Wadek FITK: Dokumentasi dialihkan sepenuhnya ke Google Drive.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
$m = mhs_guard('logbook.php');
$pt = mhs_penempatan((int)$m['id']);
$per = periode_aktif();

if (!$pt) {
    page_start(['title' => 'Logbook Harian PLP', 'active' => 'logbook.php', 'desc' => 'Catat aktivitas harian dan ajukan persetujuan kepada pembimbing.']);
    echo '<div class="card"><div class="empty">' . icon('book', 32) . '<h3>Logbook belum tersedia</h3><p>Logbook dapat diisi setelah Anda ditempatkan di sekolah mitra oleh Administrator. Selesaikan pendaftaran dan verifikasi berkas terlebih dahulu.</p></div></div>';
    page_end(); exit;
}
$ptId = (int)$pt['id'];
const EDITABLE_LOG = ['Draf', 'Perlu Revisi', 'Ditolak'];
$errors = [];

if (is_post()) {
    csrf_check();
    $act = post('action'); 
    $id = post_int('id');
    $ex = $id ? q_one("SELECT * FROM logbook WHERE id = ? AND penempatan_id = ?", [$id, $ptId]) : null;
    if ($id > 0 && !$ex) {
        flash('danger', 'Logbook tidak ditemukan atau bukan milik Anda.');
        redirect('logbook.php');
    }

    if ($act === 'hapus') {
        if ($ex && $ex['status_validasi'] === 'Draf') {
            $deleted = q("DELETE FROM logbook WHERE id = ? AND penempatan_id = ? AND status_validasi = 'Draf'", [$id, $ptId]);
            flash($deleted->rowCount() ? 'success' : 'danger', $deleted->rowCount() ? 'Draf logbook berhasil dihapus.' : 'Logbook sudah berubah status, silakan muat ulang.');
        } else {
            flash('danger', 'Hanya draf logbook yang dapat dihapus.');
        }
        redirect('logbook.php');
    }

    if (in_array($act, ['draf', 'ajukan'], true)) {
        if ($ex && !in_array($ex['status_validasi'], EDITABLE_LOG, true)) {
            flash('danger', 'Entri yang sudah disetujui tidak dapat diubah.');
            redirect('logbook.php');
        }

        $d = [
            'tanggal'        => post('tanggal'),
            'durasi_jam'     => post('durasi_jam'),
            'jenis_kegiatan' => post('jenis_kegiatan'),
            'kegiatan'       => post('kegiatan'),
            'hasil_kegiatan' => post('hasil_kegiatan'),
            'kendala'        => post('kendala'),
            'solusi'         => post('solusi'),
            'link_drive'     => trim(post('link_drive') ?? '')
        ];

        $rules = [
            'tanggal'        => ['label' => 'Tanggal kegiatan', 'rules' => 'required|date'],
            'durasi_jam'     => ['label' => 'Durasi', 'rules' => 'required|num|between:0.5,' . MAX_DURASI_JAM],
            'jenis_kegiatan' => ['label' => 'Jenis kegiatan', 'rules' => 'required|in:' . implode(',', JENIS_KEGIATAN)],
            'kegiatan'       => ['label' => 'Uraian kegiatan', 'rules' => 'required|min:' . ($act === 'ajukan' ? 20 : 3) . '|max:3000'],
            'hasil_kegiatan' => ['label' => 'Hasil / refleksi', 'rules' => 'max:3000'],
            'kendala'        => ['label' => 'Kendala', 'rules' => 'max:1500'],
            'solusi'         => ['label' => 'Solusi / penanganan', 'rules' => 'max:1500'],
        ];

        $errors = validate($d, $rules);

        // Validasi Google Drive link
        if (!empty($d['link_drive'])) {
            if (!validasi_link_drive($d['link_drive'])) {
                $errors['link_drive'] = 'Tautan harus berupa URL valid dari Google Drive atau Google Docs (contoh: https://drive.google.com/...)';
            }
        } elseif ($act === 'ajukan') {
            // Tautan Google Drive disarankan saat ajukan
            // Tidak mengunci total jika belum ada, tapi diberi validasi format jika diisi
        }

        if (!$errors) {
            if ($d['tanggal'] > date('Y-m-d')) {
                $errors['tanggal'] = 'Tanggal tidak boleh di masa depan.';
            } elseif ($d['tanggal'] < $pt['tanggal_mulai'] || $d['tanggal'] > $pt['tanggal_selesai']) {
                $errors['tanggal'] = 'Tanggal harus berada dalam masa penempatan (' . tgl($pt['tanggal_mulai'], 'mid') . ' – ' . tgl($pt['tanggal_selesai'], 'mid') . ').';
            } elseif (q_val("SELECT id FROM logbook WHERE penempatan_id = ? AND tanggal = ? AND id <> ?", [$ptId, $d['tanggal'], $id])) {
                $errors['tanggal'] = 'Sudah ada entri logbook pada tanggal ini.';
            }
        }

        if (!$errors) {
            $status = $act === 'ajukan' ? 'Menunggu' : 'Draf';
            $v = [
                $d['tanggal'], 
                $d['jenis_kegiatan'], 
                num_in($d['durasi_jam']), 
                $d['kegiatan'], 
                $d['hasil_kegiatan'] !== '' ? $d['hasil_kegiatan'] : null,
                $d['kendala'] !== '' ? $d['kendala'] : null,
                $d['solusi'] !== '' ? $d['solusi'] : null,
                $d['link_drive'] !== '' ? $d['link_drive'] : null,
                $status
            ];

            if ($ex) {
                $updated = q("UPDATE logbook SET tanggal=?, jenis_kegiatan=?, durasi_jam=?, kegiatan=?, hasil_kegiatan=?, kendala=?, solusi=?, link_drive=?, status_validasi=?, catatan_dpl=NULL, divalidasi_oleh=NULL, tanggal_validasi=NULL WHERE id=? AND penempatan_id=? AND status_validasi IN ('Draf', 'Perlu Revisi', 'Ditolak')", 
                  array_merge($v, [$id, $ptId]));
                if ($updated->rowCount() === 0) {
                    flash('danger', 'Logbook tidak dapat diubah karena statusnya sudah berubah. Silakan muat ulang.');
                    redirect('logbook.php');
                }
                $logId = $id;
            } else {
                q("INSERT INTO logbook (penempatan_id, tanggal, jenis_kegiatan, durasi_jam, kegiatan, hasil_kegiatan, kendala, solusi, link_drive, status_validasi) VALUES (?,?,?,?,?,?,?,?,?,?)", 
                  array_merge([$ptId], $v));
                $logId = (int)db()->lastInsertId();
            }

            flash('success', $act === 'ajukan' ? 'Logbook berhasil diajukan ke DPL dan Guru Pamong untuk divalidasi.' : 'Draf logbook berhasil disimpan.');
            redirect('logbook.php');
        }
        old_set($d + ['id' => $id]);
    }
}

$fs = get('status');
$W = 'lg.penempatan_id = ?'; 
$params = [$ptId];
if (in_array($fs, ['Draf', 'Menunggu', 'Disetujui', 'Perlu Revisi', 'Ditolak'], true)) { 
    $W .= ' AND lg.status_validasi = ?'; 
    $params[] = $fs; 
}
$total = (int)q_val("SELECT COUNT(*) FROM logbook lg WHERE {$W}", $params);
$pg = paginate($total, 10);
$rows = q_all("SELECT lg.*, 
               (SELECT COUNT(*) FROM dokumentasi dk WHERE dk.logbook_id = lg.id) AS foto_lama_n
               FROM logbook lg WHERE {$W} ORDER BY lg.tanggal DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
$rs = logbook_ringkasan($ptId);
$target = (int)($per['target_hari_logbook'] ?? 36);
[$wk, $wkTotal] = minggu_ke($pt['tanggal_mulai'], $pt['tanggal_selesai']);

$edit = null; 
$lihat = null;
if (get_int('edit')) $edit = q_one("SELECT * FROM logbook WHERE id = ? AND penempatan_id = ?", [get_int('edit'), $ptId]);
if (get_int('lihat')) {
    $lihat = q_one("SELECT lg.*, u.nama AS validator FROM logbook lg LEFT JOIN users u ON u.id = lg.divalidasi_oleh WHERE lg.id = ? AND lg.penempatan_id = ?", [get_int('lihat'), $ptId]);
    if ($lihat) {
        $lihat['dok'] = q_all("SELECT * FROM dokumentasi WHERE logbook_id = ? ORDER BY id", [$lihat['id']]);
    }
}
if ($edit && !in_array($edit['status_validasi'], EDITABLE_LOG, true)) { 
    $lihat = $edit; 
    $edit = null; 
}
$f = $_SESSION['_old'] ?? $edit ?? ['tanggal' => (date('Y-m-d') <= $pt['tanggal_selesai'] && date('Y-m-d') >= $pt['tanggal_mulai']) ? date('Y-m-d') : $pt['tanggal_mulai']];
$fid = (int)($f['id'] ?? 0);

page_start([
    'title' => 'Logbook Harian PLP', 
    'active' => 'logbook.php', 
    'desc' => 'Catat kegiatan harian PLP, refleksi, kendala, serta lampirkan tautan Google Drive dokumentasi kegiatan.',
    'actions' => '<a class="btn btn-primary" href="logbook.php#form">' . icon('plus', 16) . ' Tambah Logbook</a>'
]);
?>

<div class="stats">
  <?= stat_card('Total logbook', $rs['total'] . ' <small>hari</small>', 'Target minimal ' . $target . ' hari kegiatan PLP', 'calendar') ?>
  <?= stat_card('Disetujui', $rs['disetujui'] . ' <small>entri</small>', 'Divalidasi DPL / Guru Pamong', 'check-circle', 'blue') ?>
  <?= stat_card('Menunggu Validasi', $rs['menunggu'] . ' <small>entri</small>', 'Dalam antrean telaah pembimbing', 'clock', 'orange') ?>
  <?= stat_card('Status Revisi', (string)($rs['perlu_revisi'] ?? 0) . ' <small>entri</small>', 'Perlu perbaikan dari pembimbing', 'alert-circle', 'red') ?>
</div>

<div class="grid g-main">
  <div class="card">
    <?= card_head('Entri Kegiatan Harian PLP', "Minggu ke-{$wk} dari {$wkTotal}", 'book', 
        '<form method="get"><select class="select" name="status" onchange="this.form.submit()"><option value="">Semua status</option>' . 
        implode('', array_map(fn($s) => '<option' . ($fs === $s ? ' selected' : '') . '>' . e($s) . '</option>', ['Draf', 'Menunggu', 'Disetujui', 'Perlu Revisi'])) . 
        '</select></form>') ?>

    <?php if ($lihat): ?>
      <div class="alert alert-info" style="display:block;margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px">
          <div>
            <b><?= e(tgl($lihat['tanggal'])) ?> · <?= e($lihat['jenis_kegiatan'] ?? '-') ?> · <?= e(nilai_fmt($lihat['durasi_jam'])) ?> jam</b>
          </div>
          <div><?= badge($lihat['status_validasi']) ?></div>
        </div>
        
        <div style="margin-top:12px">
          <div style="font-weight:600;color:var(--text-muted);font-size:12px;margin-bottom:4px">URAIAN KEGIATAN:</div>
          <div style="background:var(--bg);padding:10px;border-radius:6px;border:1px solid var(--line)"><?= nl2br(e($lihat['kegiatan'])) ?></div>
        </div>

        <?php if (!empty($lihat['hasil_kegiatan'])): ?>
          <div style="margin-top:10px">
            <div style="font-weight:600;color:var(--text-muted);font-size:12px;margin-bottom:4px">HASIL / REFLEKSI PEMBELAJARAN:</div>
            <div style="background:var(--bg);padding:10px;border-radius:6px;border:1px solid var(--line)"><?= nl2br(e($lihat['hasil_kegiatan'])) ?></div>
          </div>
        <?php endif; ?>

        <?php if (!empty($lihat['kendala'])): ?>
          <div style="margin-top:10px">
            <div style="font-weight:600;color:var(--text-muted);font-size:12px;margin-bottom:4px">KENDALA:</div>
            <div style="background:var(--bg);padding:10px;border-radius:6px;border:1px solid var(--line)"><?= nl2br(e($lihat['kendala'])) ?></div>
          </div>
        <?php endif; ?>

        <?php if (!empty($lihat['solusi'])): ?>
          <div style="margin-top:10px">
            <div style="font-weight:600;color:var(--text-muted);font-size:12px;margin-bottom:4px">SOLUSI:</div>
            <div style="background:var(--bg);padding:10px;border-radius:6px;border:1px solid var(--line)"><?= nl2br(e($lihat['solusi'])) ?></div>
          </div>
        <?php endif; ?>

        <div style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <?php if (!empty($lihat['link_drive'])): ?>
            <a href="<?= e($lihat['link_drive']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline" style="background:#fff">
              <?= icon('external-link', 14) ?> <b>Buka Dokumentasi di Google Drive</b>
            </a>
          <?php else: ?>
            <span class="sub">Tidak ada tautan Google Drive terlampir</span>
          <?php endif; ?>

          <?php if (!empty($lihat['dok'])): ?>
            <span class="badge badge-info"><?= count($lihat['dok']) ?> Arsip Foto Lama</span>
          <?php endif; ?>
        </div>

        <?php if (!empty($lihat['catatan_dpl'])): ?>
          <div class="callout" style="margin-top:12px;border-left-color:var(--primary)">
            <?= icon('alert-circle', 18) ?>
            <div>
              <b>Catatan Pembimbing:</b>
              <div><?= e($lihat['catatan_dpl']) ?></div>
              <?php if (!empty($lihat['validator'])): ?>
                <small class="sub">Oleh: <?= e($lihat['validator']) ?><?= !empty($lihat['tanggal_validasi']) ? ' (' . tgl($lihat['tanggal_validasi'], 'short') . ')' : '' ?></small>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <div style="margin-top:12px">
          <a class="lnk" href="logbook.php">Tutup Detail</a>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!$rows): ?>
      <div class="empty">
        <h3>Belum ada entri logbook</h3>
        <p>Isi formulir di sebelah kanan untuk menambahkan aktivitas harian kegiatan PLP Anda.</p>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Aktivitas & Refleksi</th>
              <th>Durasi</th>
              <th>Dokumentasi</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): 
              $ed = in_array($r['status_validasi'], EDITABLE_LOG, true); 
            ?>
              <tr>
                <td><b><?= e(tgl($r['tanggal'], 'short')) ?></b></td>
                <td>
                  <b><?= e(mb_strimwidth($r['kegiatan'], 0, 45, '…')) ?></b>
                  <span class="sub"><?= e($r['jenis_kegiatan'] ?? '') ?></span>
                </td>
                <td><?= e(nilai_fmt($r['durasi_jam'])) ?> jam</td>
                <td>
                  <?php if (!empty($r['link_drive'])): ?>
                    <a href="<?= e($r['link_drive']) ?>" target="_blank" rel="noopener noreferrer" class="badge badge-info" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px">
                      <?= icon('external-link', 12) ?> Drive
                    </a>
                  <?php elseif ((int)$r['foto_lama_n'] > 0): ?>
                    <span class="badge badge-secondary"><?= (int)$r['foto_lama_n'] ?> Foto</span>
                  <?php else: ?>
                    <span class="sub" style="margin:0">-</span>
                  <?php endif; ?>
                </td>
                <td><?= badge($r['status_validasi']) ?></td>
                <td class="act">
                  <a class="lnk" href="?<?= $ed ? 'edit' : 'lihat' ?>=<?= (int)$r['id'] ?>#form"><?= $ed ? 'Edit' : 'Lihat' ?></a>
                  <?php if ($ed && $r['status_validasi'] === 'Draf'): ?>
                    <form class="inline" method="post" data-confirm="Hapus draf logbook ini?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="hapus">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="lnk" type="submit" style="color:var(--danger)">Hapus</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="tbl-foot">
        <span>Menampilkan <?= count($rows) ?> dari <?= $total ?> entri</span>
        <?= pager_html($pg) ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card" id="form">
    <?= card_head($fid ? 'Edit Entri Logbook' : 'Tambah Entri Logbook PLP', 'Dokumentasi terintegrasi dengan tautan Google Drive', 'edit') ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $fid ?>">
      
      <div class="field">
        <label>Tanggal kegiatan *</label>
        <input class="input" type="date" name="tanggal" min="<?= e($pt['tanggal_mulai']) ?>" max="<?= e(min(date('Y-m-d'), $pt['tanggal_selesai'])) ?>" value="<?= e($f['tanggal'] ?? '') ?>">
        <?= field_err($errors, 'tanggal') ?>
      </div>

      <div class="row2">
        <div class="field">
          <label>Durasi (jam) *</label>
          <input class="input" name="durasi_jam" inputmode="decimal" placeholder="6" value="<?= e($f['durasi_jam'] ?? '') ?>">
          <?= field_err($errors, 'durasi_jam') ?>
        </div>
        <div class="field">
          <label>Jenis kegiatan *</label>
          <select class="select" name="jenis_kegiatan">
            <option value="">— Pilih —</option>
            <?php foreach (JENIS_KEGIATAN as $j): ?>
              <option <?= ($f['jenis_kegiatan'] ?? '') === $j ? 'selected' : '' ?>><?= e($j) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_err($errors, 'jenis_kegiatan') ?>
        </div>
      </div>

      <div class="field">
        <label>Uraian kegiatan *</label>
        <textarea class="textarea" name="kegiatan" placeholder="Uraikan aktivitas praktik pembelajaran / kependidikan yang dilakukan hari ini..."><?= e($f['kegiatan'] ?? '') ?></textarea>
        <?= field_err($errors, 'kegiatan') ?>
      </div>

      <div class="field">
        <label>Hasil / refleksi pembelajaran</label>
        <textarea class="textarea" style="min-height:65px" name="hasil_kegiatan" placeholder="Refleksi capaian pembelajaran, respon siswa, atau hasil kegiatan..."><?= e($f['hasil_kegiatan'] ?? '') ?></textarea>
        <?= field_err($errors, 'hasil_kegiatan') ?>
      </div>

      <div class="row2">
        <div class="field">
          <label>Kendala yang dihadapi (opsional)</label>
          <textarea class="textarea" style="min-height:55px" name="kendala" placeholder="Tuliskan kendala teknis / pedagogik jika ada..."><?= e($f['kendala'] ?? '') ?></textarea>
          <?= field_err($errors, 'kendala') ?>
        </div>
        <div class="field">
          <label>Solusi / tindak lanjut (opsional)</label>
          <textarea class="textarea" style="min-height:55px" name="solusi" placeholder="Upaya penyelesaian atau rencana tindak lanjut..."><?= e($f['solusi'] ?? '') ?></textarea>
          <?= field_err($errors, 'solusi') ?>
        </div>
      </div>

      <!-- Dokumentasi Google Drive (Sesuai Arahan Wadek FITK & Juknis 2026) -->
      <div style="background:var(--soft);border-radius:10px;padding:14px;margin:12px 0;border:1px solid var(--line)">
        <b style="display:flex;align-items:center;gap:6px;font-size:13px;color:var(--primary);margin-bottom:6px">
          <?= icon('external-link', 16) ?> Tautan Dokumentasi Google Drive (Folder/File)
        </b>
        <p style="font-size:12px;color:var(--text-muted);margin:0 0 8px">
          Sesuai ketentuan FITK, mahasiswa tidak mengunggah foto fisik ke server. Simpan foto, video, portofolio, atau instrumen pembelajaran Anda di Google Drive dan cantumkan tautannya di sini.
        </p>
        <div class="field" style="margin-bottom:6px">
          <input class="input" name="link_drive" type="url" placeholder="https://drive.google.com/drive/folders/... atau https://docs.google.com/..." value="<?= e($f['link_drive'] ?? '') ?>">
          <?= field_err($errors, 'link_drive') ?>
        </div>
        <div style="font-size:11.5px;color:var(--info);background:#eff6ff;padding:8px 10px;border-radius:6px;border:1px solid #bfdbfe">
          <b>Petunjuk Izin Akses Google Drive:</b> Pastikan setelan akses tautan Google Drive diatur ke: <i>"Anyone with the link can view"</i> (Siapa saja yang memiliki link dapat melihat) agar DPL dan Guru Pamong dapat langsung memeriksa bukti tanpa kendala izin.
        </div>
      </div>

      <?php if ($fid && ($f['catatan_dpl'] ?? '')): ?>
        <div class="callout" style="margin-bottom:12px">
          <?= icon('alert-circle', 18) ?>
          <div><b>Catatan Pembimbing:</b> <?= e($f['catatan_dpl']) ?></div>
        </div>
      <?php endif; ?>

      <div class="form-actions">
        <button class="btn btn-outline" name="action" value="draf" type="submit">Simpan Draf</button>
        <button class="btn btn-primary" name="action" value="ajukan" type="submit">
          <?= icon('send', 16) ?> Ajukan ke Pembimbing
        </button>
      </div>
    </form>
  </div>
</div>

<?php old_clear(); page_end();
