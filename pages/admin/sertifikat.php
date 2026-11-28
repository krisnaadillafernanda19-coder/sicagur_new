<?php
/** Kelola sertifikat per penempatan: nomor, status (Draft/Terbit/Dibatalkan) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/rekap_query.php';
guard(ROLE_ADMIN);

$id = get_int('id') ?: post_int('id');
$r = q_one(rekap_base_sql() . ' AND pt.id = ?', [$id]);
if (!$r) { flash('danger', 'Data penempatan tidak ditemukan.'); redirect('rekap.php'); }
$errors = [];

if (is_post()) {
    csrf_check();
    $act = post('action');
    $s = q_one("SELECT * FROM sertifikat WHERE penempatan_id = ?", [$id]);
    if ($r['status_kelulusan'] !== 'Lulus') {
        flash('danger', 'Sertifikat hanya dapat dikelola untuk mahasiswa berstatus Lulus.');
    } elseif ($act === 'buat' && !$s) {
        for ($i = 0; $i < 3; $i++) {
            try {
                q("INSERT INTO sertifikat (penempatan_id, nomor_sertifikat, tanggal_terbit, status) VALUES (?,?, CURDATE(), 'Draft')", [$id, generate_nomor_sertifikat($r['jenis_program'])]);
                flash('success', 'Draf sertifikat dibuat.'); break;
            } catch (PDOException $e) { if ($e->getCode() !== '23000' || $i === 2) { flash('danger', 'Gagal membuat sertifikat.'); } }
        }
    } elseif ($s && $act === 'nomor') {
        $no = post('nomor');
        $errors = validate(['nomor' => $no], ['nomor' => ['label' => 'Nomor sertifikat', 'rules' => 'required|max:100|regex:/^[A-Za-z0-9\/.\-]+$/']]);
        if (!$errors && q_val("SELECT id FROM sertifikat WHERE nomor_sertifikat = ? AND id <> ?", [$no, $s['id']])) $errors['nomor'] = 'Nomor sudah dipakai sertifikat lain.';
        if (!$errors) { q("UPDATE sertifikat SET nomor_sertifikat = ? WHERE id = ?", [$no, $s['id']]); flash('success', 'Nomor sertifikat diperbarui.'); }
    } elseif ($s && $act === 'terbit' && $s['status'] !== 'Terbit') {
        q("UPDATE sertifikat SET status = 'Terbit', tanggal_terbit = CURDATE() WHERE id = ?", [$s['id']]); flash('success', 'Sertifikat diterbitkan.');
    } elseif ($s && $act === 'batal' && $s['status'] === 'Terbit') {
        q("UPDATE sertifikat SET status = 'Dibatalkan' WHERE id = ?", [$s['id']]); flash('success', 'Sertifikat dibatalkan.');
    } elseif ($s && $act === 'draf' && $s['status'] === 'Dibatalkan') {
        q("UPDATE sertifikat SET status = 'Draft' WHERE id = ?", [$s['id']]); flash('success', 'Sertifikat dikembalikan menjadi draf.');
    }
    if (!$errors) redirect('sertifikat.php?id=' . $id);
}
$s = q_one("SELECT * FROM sertifikat WHERE penempatan_id = ?", [$id]);
page_start(['title' => 'Kelola Sertifikat', 'active' => 'rekap.php', 'h1' => 'Sertifikat ' . $r['nama'], 'desc' => $r['nim'] . ' · Nilai akhir ' . nilai_fmt($r['nilai_akhir']) . ' · ' . $r['status_kelulusan'],
    'actions' => '<a class="btn btn-outline" href="rekap.php">Kembali</a>']);
?>
<div class="card" style="max-width:720px">
  <?= card_head('Status sertifikat', $s ? 'Nomor ' . $s['nomor_sertifikat'] : 'Belum dibuat', 'award', $s ? badge($s['status']) : '') ?>
  <?php if ($r['status_kelulusan'] !== 'Lulus'): ?>
    <div class="alert alert-warning"><?= icon('alert', 18) ?><div>Mahasiswa belum berstatus Lulus, sertifikat belum dapat dikelola.</div></div>
  <?php elseif (!$s): ?>
    <p style="font-size:13px;color:var(--muted)">Nomor sertifikat dibuat otomatis (format SERT/PLP|MGN/tahun/urut) dan masih dapat diubah selama berstatus draf.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="buat"><button class="btn btn-primary" type="submit"><?= icon('plus', 16) ?> Buat Draf Sertifikat</button></form>
  <?php else: ?>
    <dl class="kv" style="margin-bottom:16px"><dt>Program</dt><dd><?= e($r['jenis_program']) ?> · <?= e($r['nama_lokasi']) ?></dd><dt>Tanggal terbit</dt><dd><?= $s['status'] === 'Terbit' ? e(tgl($s['tanggal_terbit'])) : 'Belum diterbitkan' ?></dd></dl>
    <?php if ($s['status'] !== 'Terbit'): ?>
    <form method="post" style="margin-bottom:14px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="nomor">
      <div class="field"><label>Nomor sertifikat</label><div style="display:flex;gap:8px"><input class="input" name="nomor" value="<?= e(post('nomor', $s['nomor_sertifikat'])) ?>"><button class="btn btn-outline" type="submit">Simpan nomor</button></div><?= field_err($errors, 'nomor') ?></div></form>
    <?php endif; ?>
    <div class="form-actions">
      <a class="btn btn-outline" target="_blank" rel="noopener" href="../sertifikat_cetak.php?id=<?= $id ?>"><?= icon('printer', 16) ?> Pratinjau / Cetak</a>
      <?php foreach ([['Draft', 'terbit', 'Terbitkan', 'btn-primary', 'check'], ['Terbit', 'batal', 'Batalkan', 'btn-danger', 'x'], ['Dibatalkan', 'draf', 'Kembalikan ke draf', 'btn-outline', 'edit']] as [$from, $a, $lb, $cl, $ic]):
        if ($s['status'] !== $from) continue; ?>
        <form method="post" class="inline" data-confirm="<?= e($lb) ?> sertifikat ini?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="<?= $a ?>"><button class="btn <?= $cl ?>" type="submit"><?= icon($ic, 16) ?> <?= e($lb) ?></button></form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php page_end();
