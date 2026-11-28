<?php
/** Modul Data Master: Program Studi */
$errors = [];
$fd = [];

if (is_post()) {
    csrf_check();
    $act = post('action'); $id = post_int('id');
    if ($act === 'delete') {
        $row = q_one("SELECT nama FROM program_studi WHERE id = ?", [$id]);
        if (!$row) {
            flash('danger', 'Program studi tidak ditemukan.');
        } else {
            $dipakai = (int)q_val("SELECT (SELECT COUNT(*) FROM mahasiswa WHERE program_studi = ?) + (SELECT COUNT(*) FROM dpl WHERE program_studi = ?)", [$row['nama'], $row['nama']]);
            if ($dipakai > 0) flash('danger', "Program studi tidak dapat dihapus karena dipakai oleh {$dipakai} data mahasiswa/DPL.");
            else { q("DELETE FROM program_studi WHERE id = ?", [$id]); flash('success', 'Program studi berhasil dihapus.'); }
        }
        redirect('master.php?tab=prodi');
    }
    if ($act === 'save') {
        $fd = ['nama' => post('nama'), 'kode' => post('kode'), 'fakultas' => FAKULTAS_FITK, 'id' => $id];
        $errors = validate($fd, [
            'nama' => ['label' => 'Nama program studi', 'rules' => 'required|max:100'],
            'kode' => ['label' => 'Kode', 'rules' => 'max:20|regex:/^[A-Za-z0-9.\-]+$/'],
        ]);
        if (!isset($errors['nama']) && q_val("SELECT id FROM program_studi WHERE nama = ? AND id <> ?", [$fd['nama'], $id])) $errors['nama'] = 'Nama program studi sudah ada.';
        if (!isset($errors['kode']) && $fd['kode'] !== '' && q_val("SELECT id FROM program_studi WHERE kode = ? AND id <> ?", [$fd['kode'], $id])) $errors['kode'] = 'Kode sudah dipakai.';
        if (!$errors) {
            $kode = $fd['kode'] === '' ? null : $fd['kode']; $fak = FAKULTAS_FITK;
            if ($id) {
                $old = q_val("SELECT nama FROM program_studi WHERE id = ?", [$id]);
                $pdo = db(); $pdo->beginTransaction();
                q("UPDATE program_studi SET nama=?, kode=?, fakultas=? WHERE id=?", [$fd['nama'], $kode, $fak, $id]);
                if ($old && $old !== $fd['nama']) { // jaga konsistensi teks prodi pada profil
                    q("UPDATE mahasiswa SET program_studi = ? WHERE program_studi = ?", [$fd['nama'], $old]);
                    q("UPDATE dpl SET program_studi = ? WHERE program_studi = ?", [$fd['nama'], $old]);
                }
                $pdo->commit();
            } else {
                q("INSERT INTO program_studi (nama, kode, fakultas) VALUES (?,?,?)", [$fd['nama'], $kode, $fak]);
            }
            flash('success', 'Program studi berhasil disimpan.');
            redirect('master.php?tab=prodi');
        }
    }
}

$editId = get_int('edit');
$showForm = get('new') === '1' || $editId > 0 || $errors;
if ($showForm && !$errors) $fd = $editId ? (q_one("SELECT * FROM program_studi WHERE id = ?", [$editId]) ?: []) : [];
$q = get('q');
$where = ["(ps.fakultas LIKE '%Tarbiyah%' OR ps.fakultas LIKE '%FITK%')"];
$params = [];
if ($q !== '') {
    $where[] = '(ps.nama LIKE ? OR ps.kode LIKE ?)';
    array_push($params, "%{$q}%", "%{$q}%");
}
$W = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM program_studi ps WHERE {$W}", $params);
$pg = paginate($total, 12);
$rows = q_all("SELECT ps.*, (SELECT COUNT(*) FROM mahasiswa m WHERE m.program_studi = ps.nama AND (m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')) AS jml_mhs,
               (SELECT COUNT(*) FROM dpl d WHERE d.program_studi = ps.nama AND (d.fakultas LIKE '%Tarbiyah%' OR d.fakultas LIKE '%FITK%')) AS jml_dpl
               FROM program_studi ps WHERE {$W} ORDER BY ps.nama LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
$fakultasList = daftar_fakultas();
?>
<?php if ($showForm): ?>
<div class="card">
  <?= card_head(!empty($fd['id']) ? 'Edit Program Studi' : 'Tambah Program Studi', 'Kelola informasi data master program studi Fakultas Ilmu Tarbiyah dan Keguruan (FITK)', 'edit', '<a class="btn btn-outline btn-sm" href="master.php?tab=prodi">Batal</a>') ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($fd['id'] ?? 0) ?>">
    <div class="row3">
      <div class="field"><label>Nama program studi *</label><input class="input <?= isset($errors['nama']) ? 'err' : '' ?>" name="nama" maxlength="100" value="<?= e($fd['nama'] ?? '') ?>"><?= field_err($errors, 'nama') ?></div>
      <div class="field"><label>Kode</label><input class="input" name="kode" maxlength="20" placeholder="Contoh: PAI, TBI" value="<?= e($fd['kode'] ?? '') ?>"><?= field_err($errors, 'kode') ?></div>
      <div class="field">
        <label>Fakultas *</label>
        <input class="input" name="fakultas" value="<?= e(FAKULTAS_FITK) ?>" readonly style="background:var(--bg);cursor:not-allowed">
        <span class="sub" style="margin-top:4px;display:block">Khusus Fakultas Ilmu Tarbiyah dan Keguruan (FITK)</span>
      </div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Program Studi</button><a class="btn btn-outline" href="master.php?tab=prodi">Batal</a></div>
  </form>
</div>
<?php endif; ?>
<form class="toolbar" method="get"><input type="hidden" name="tab" value="prodi">
  <div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau kode program studi FITK"></div>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button>
  <?php if ($q !== ''): ?><a class="btn btn-outline" href="master.php?tab=prodi">Reset</a><?php endif; ?>
</form>
<div class="card">
  <?= card_head('Program Studi FITK', $total . ' program studi terdaftar', 'database', '<a class="btn btn-primary" href="?tab=prodi&new=1">' . icon('plus', 16) . ' Tambah Program Studi</a>') ?>
  <?php if (!$rows): ?><div class="empty"><?= icon('database', 28) ?><h3>Belum ada program studi</h3><p>Tidak ada program studi yang cocok dengan filter atau kriteria pencarian.</p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Nama Program Studi</th><th>Fakultas</th><th>Mahasiswa</th><th>DPL</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td><span class="badge badge-muted"><?= e($r['kode'] ?? '-') ?></span></td>
      <td><strong><?= e($r['nama']) ?></strong></td>
      <td><span style="font-size:12.5px;color:var(--text)"><?= e($r['fakultas'] ?? '-') ?></span></td>
      <td><span class="badge <?= $r['jml_mhs'] > 0 ? 'badge-ok' : 'badge-muted' ?>"><?= (int)$r['jml_mhs'] ?> mhs</span></td>
      <td><span class="badge <?= $r['jml_dpl'] > 0 ? 'badge-info' : 'badge-muted' ?>"><?= (int)$r['jml_dpl'] ?> DPL</span></td>
      <td class="act"><a class="lnk" href="?tab=prodi&edit=<?= (int)$r['id'] ?>">Edit</a>
        <form class="inline" method="post" data-confirm="Hapus program studi <?= e($r['nama']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="lnk danger" type="submit">Hapus</button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <div class="tbl-foot"><span>Menampilkan <?= count($rows) ?> dari <?= $total ?> data</span><?= pager_html($pg) ?></div>
  <?php endif; ?>
</div>
