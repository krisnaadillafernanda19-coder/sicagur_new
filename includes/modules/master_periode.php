<?php
/** Modul Data Master: Periode (satu periode aktif pada satu waktu) */
$errors = [];
$fd = [];

if (is_post()) {
    csrf_check();
    $act = post('action'); $id = post_int('id');
    if ($act === 'activate') {
        $pdo = db(); $pdo->beginTransaction();
        q("UPDATE periode SET is_active = 0"); q("UPDATE periode SET is_active = 1 WHERE id = ?", [$id]);
        $pdo->commit(); flash('success', 'Periode aktif berhasil diubah.'); redirect('master.php?tab=periode');
    }
    if ($act === 'delete') {
        try { q("DELETE FROM periode WHERE id = ?", [$id]); flash('success', 'Periode berhasil dihapus.'); }
        catch (PDOException $e) {
            flash('danger', $e->getCode() === '23000' ? 'Periode tidak dapat dihapus karena sudah dipakai oleh data pendaftaran.' : 'Gagal menghapus periode.');
        }
        redirect('master.php?tab=periode');
    }
    if ($act === 'save') {
        $fd = ['id' => $id, 'nama' => post('nama'), 'semester' => post('semester'), 'tahun_ajaran' => post('tahun_ajaran'),
            'tanggal_mulai' => post('tanggal_mulai'), 'tanggal_selesai' => post('tanggal_selesai'), 'batas_plotting' => post('batas_plotting'),
            'batas_finalisasi' => post('batas_finalisasi'), 'target_hari_logbook' => post('target_hari_logbook', '36'),
            'target_dokumentasi' => post('target_dokumentasi', '15'), 'is_active' => post('is_active') === '1' ? '1' : '0'];
        $errors = validate($fd, [
            'nama' => ['label' => 'Nama periode', 'rules' => 'required|max:100'],
            'semester' => ['label' => 'Semester', 'rules' => 'required|in:Ganjil,Genap'],
            'tahun_ajaran' => ['label' => 'Tahun ajaran', 'rules' => 'required|regex:/^\d{4}\/\d{4}$/'],
            'tanggal_mulai' => ['label' => 'Tanggal mulai', 'rules' => 'required|date'],
            'tanggal_selesai' => ['label' => 'Tanggal selesai', 'rules' => 'required|date'],
            'batas_plotting' => ['label' => 'Batas plotting', 'rules' => 'date'],
            'batas_finalisasi' => ['label' => 'Batas finalisasi', 'rules' => 'date'],
            'target_hari_logbook' => ['label' => 'Target hari logbook', 'rules' => 'required|int|between:1,365'],
            'target_dokumentasi' => ['label' => 'Target dokumentasi', 'rules' => 'required|int|between:0,500'],
        ]);
        if (!$errors && $fd['tanggal_selesai'] < $fd['tanggal_mulai']) $errors['tanggal_selesai'] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
        if (!isset($errors['nama']) && q_val("SELECT id FROM periode WHERE nama = ? AND id <> ?", [$fd['nama'], $id])) $errors['nama'] = 'Nama periode sudah ada.';
        if (!$errors) {
            $pdo = db(); $pdo->beginTransaction();
            $v = [$fd['nama'], $fd['semester'], $fd['tahun_ajaran'], $fd['tanggal_mulai'], $fd['tanggal_selesai'], $fd['batas_plotting'] ?: null, $fd['batas_finalisasi'] ?: null, (int)$fd['target_hari_logbook'], (int)$fd['target_dokumentasi'], (int)$fd['is_active']];
            if ($fd['is_active'] === '1') q("UPDATE periode SET is_active = 0 WHERE id <> ?", [$id]);
            if ($id) q("UPDATE periode SET nama=?, semester=?, tahun_ajaran=?, tanggal_mulai=?, tanggal_selesai=?, batas_plotting=?, batas_finalisasi=?, target_hari_logbook=?, target_dokumentasi=?, is_active=? WHERE id=?", array_merge($v, [$id]));
            else q("INSERT INTO periode (nama, semester, tahun_ajaran, tanggal_mulai, tanggal_selesai, batas_plotting, batas_finalisasi, target_hari_logbook, target_dokumentasi, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)", $v);
            $pdo->commit();
            flash('success', 'Periode berhasil disimpan.'); redirect('master.php?tab=periode');
        }
    }
}

$editId = get_int('edit');
$showForm = get('new') === '1' || $editId > 0 || $errors;
if ($showForm && !$errors) $fd = $editId ? (q_one("SELECT * FROM periode WHERE id = ?", [$editId]) ?: []) : ['semester' => 'Ganjil', 'target_hari_logbook' => 36, 'target_dokumentasi' => 15];
$rows = q_all("SELECT p.*, (SELECT COUNT(*) FROM pendaftaran pd WHERE pd.periode_id = p.id) AS jml FROM periode p ORDER BY p.tanggal_mulai DESC, p.id DESC");
?>
<?php if ($showForm): ?>
<div class="card">
  <?= card_head(!empty($fd['id']) ? 'Edit Periode' : 'Tambah Periode', '', 'edit', '<a class="btn btn-outline btn-sm" href="master.php?tab=periode">Batal</a>') ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($fd['id'] ?? 0) ?>">
    <div class="row3">
      <div class="field"><label>Nama periode *</label><input class="input" name="nama" maxlength="100" placeholder="Semester Ganjil 2026/2027" value="<?= e($fd['nama'] ?? '') ?>"><?= field_err($errors, 'nama') ?></div>
      <div class="field"><label>Semester *</label><select class="select" name="semester"><?php foreach (['Ganjil', 'Genap'] as $s): ?><option <?= ($fd['semester'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select><?= field_err($errors, 'semester') ?></div>
      <div class="field"><label>Tahun ajaran *</label><input class="input" name="tahun_ajaran" placeholder="2026/2027" value="<?= e($fd['tahun_ajaran'] ?? '') ?>"><?= field_err($errors, 'tahun_ajaran') ?></div>
    </div>
    <div class="row3">
      <div class="field"><label>Tanggal mulai *</label><input class="input" type="date" name="tanggal_mulai" value="<?= e($fd['tanggal_mulai'] ?? '') ?>"><?= field_err($errors, 'tanggal_mulai') ?></div>
      <div class="field"><label>Tanggal selesai *</label><input class="input" type="date" name="tanggal_selesai" value="<?= e($fd['tanggal_selesai'] ?? '') ?>"><?= field_err($errors, 'tanggal_selesai') ?></div>
      <div class="field"><label>Status</label><select class="select" name="is_active"><option value="0" <?= ($fd['is_active'] ?? 0) == 0 ? 'selected' : '' ?>>Tidak aktif</option><option value="1" <?= ($fd['is_active'] ?? 0) == 1 ? 'selected' : '' ?>>Aktif (menonaktifkan periode lain)</option></select></div>
    </div>
    <div class="row3">
      <div class="field"><label>Batas plotting</label><input class="input" type="date" name="batas_plotting" value="<?= e($fd['batas_plotting'] ?? '') ?>"><?= field_err($errors, 'batas_plotting') ?></div>
      <div class="field"><label>Batas finalisasi nilai</label><input class="input" type="date" name="batas_finalisasi" value="<?= e($fd['batas_finalisasi'] ?? '') ?>"><?= field_err($errors, 'batas_finalisasi') ?></div>
      <div class="row2"><div class="field"><label>Target hari logbook *</label><input class="input" name="target_hari_logbook" value="<?= e($fd['target_hari_logbook'] ?? 36) ?>"><?= field_err($errors, 'target_hari_logbook') ?></div>
        <div class="field"><label>Target foto dokumentasi *</label><input class="input" name="target_dokumentasi" value="<?= e($fd['target_dokumentasi'] ?? 15) ?>"><?= field_err($errors, 'target_dokumentasi') ?></div></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan</button></div>
  </form>
</div>
<?php endif; ?>
<div class="card">
  <?= card_head('Periode PLP & Magang', count($rows) . ' periode · hanya satu periode dapat aktif', 'calendar', '<a class="btn btn-primary" href="?tab=periode&new=1">' . icon('plus', 16) . ' Tambah Periode</a>') ?>
  <?php if (!$rows): ?><div class="empty"><h3>Belum ada periode</h3><p>Tambahkan periode lalu aktifkan agar pendaftaran mahasiswa dapat dibuka.</p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Periode</th><th>Pelaksanaan</th><th>Batas plotting</th><th>Batas finalisasi</th><th>Pendaftar</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['semester'] . ' ' . $r['tahun_ajaran']) ?></span></td>
      <td><?= e(tgl($r['tanggal_mulai'], 'mid')) ?> – <?= e(tgl($r['tanggal_selesai'], 'mid')) ?></td>
      <td><?= e(tgl($r['batas_plotting'], 'mid')) ?></td><td><?= e(tgl($r['batas_finalisasi'], 'mid')) ?></td><td><?= (int)$r['jml'] ?></td>
      <td><?= badge($r['is_active'] ? 'Aktif' : 'Tidak Aktif') ?></td>
      <td class="act"><a class="lnk" href="?tab=periode&edit=<?= (int)$r['id'] ?>">Edit</a>
        <?php if (!$r['is_active']): ?><form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="lnk" type="submit">Aktifkan</button></form><?php endif; ?>
        <form class="inline" method="post" data-confirm="Hapus periode ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="lnk" type="submit">Hapus</button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
