<?php
/** Validasi Logbook — setujui atau minta perbaikan */
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('logbook.php');
$id = (int)$d['id']; $user = getCurrentUser();
$errors = [];

if (is_post()) {
    csrf_check();
    $lid = post_int('id'); $aksi = post('action'); $cat = post('catatan');
    $lg = q_one("SELECT lg.* FROM logbook lg JOIN penempatan pt ON pt.id = lg.penempatan_id WHERE lg.id = ? AND pt.dpl_id = ?", [$lid, $id]);
    if (!$lg) { flash('danger', 'Logbook tidak ditemukan.'); redirect('logbook.php'); }
    if ($lg['status_validasi'] !== 'Menunggu') { flash('danger', 'Logbook ini tidak sedang menunggu validasi.'); redirect('logbook.php'); }
    if (mb_strlen($cat) > 1000) $errors['catatan'] = 'Catatan maksimal 1000 karakter.';
    if ($aksi === 'revisi' && $cat === '') $errors['catatan'] = 'Catatan perbaikan wajib diisi.';
    if (!in_array($aksi, ['setuju', 'revisi'], true)) $errors['catatan'] = 'Aksi tidak valid.';
    if (!$errors) {
        $saved = q("UPDATE logbook SET status_validasi = ?, catatan_dpl = ?, divalidasi_oleh = ?, tanggal_validasi = NOW() WHERE id = ? AND status_validasi = 'Menunggu' AND penempatan_id IN (SELECT id FROM penempatan WHERE dpl_id = ?)", [$aksi === 'setuju' ? 'Disetujui' : 'Perlu Revisi', $cat !== '' ? $cat : null, $user['id'], $lid, $id]);
        flash($saved->rowCount() ? 'success' : 'danger', $saved->rowCount() ? ($aksi === 'setuju' ? 'Logbook disetujui.' : 'Permintaan perbaikan dikirim ke mahasiswa.') : 'Status logbook sudah berubah. Silakan muat ulang.');
        redirect('logbook.php?status=' . urlencode(get('status', 'Menunggu')));
    }
    $_GET['review'] = (string)$lid;
}
$fs = get('status', 'Menunggu'); $q = get('q');
$where = ["pt.dpl_id = ?", "lg.status_validasi <> 'Draf'"]; $params = [$id];
if (in_array($fs, ['Menunggu', 'Disetujui', 'Perlu Revisi', 'Ditolak'], true)) { $where[] = 'lg.status_validasi = ?'; $params[] = $fs; }
if ($q !== '') { $where[] = '(u.nama LIKE ? OR m.nim LIKE ?)'; array_push($params, "%{$q}%", "%{$q}%"); }
$from = "FROM logbook lg JOIN penempatan pt ON pt.id = lg.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE " . implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) {$from}", $params);
$pg = paginate($total, 10);
$rows = q_all("SELECT lg.*, u.nama, m.nim {$from} ORDER BY lg.tanggal DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
$rev = get_int('review') ? q_one("SELECT lg.*, u.nama, m.nim FROM logbook lg JOIN penempatan pt ON pt.id = lg.penempatan_id JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id WHERE lg.id = ? AND pt.dpl_id = ?", [get_int('review'), $id]) : null;
page_start(['title' => 'Validasi Logbook', 'active' => 'logbook.php', 'desc' => 'Tinjau logbook mahasiswa, setujui atau minta perbaikan.']);
?>
<?php if ($rev): ?>
<div class="card"><?= card_head($rev['nama'] . ' · ' . tgl($rev['tanggal']), ($rev['jenis_kegiatan'] ?? '-') . ' · ' . nilai_fmt($rev['durasi_jam']) . ' jam', 'book', '<a class="btn btn-outline btn-sm" href="logbook.php">Tutup</a>') ?>
  <p style="font-size:13.5px"><b>Uraian kegiatan</b><br><?= nl2br(e($rev['kegiatan'])) ?></p>
  <?php if ($rev['hasil_kegiatan']): ?><p style="font-size:13.5px"><b>Hasil / refleksi</b><br><?= nl2br(e($rev['hasil_kegiatan'])) ?></p><?php endif; ?>
  <?php if ($rev['status_validasi'] === 'Menunggu'): ?>
  <form method="post" action="?review=<?= (int)$rev['id'] ?>&status=<?= e($fs) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$rev['id'] ?>">
    <div class="field"><label>Catatan (wajib bila meminta perbaikan)</label><textarea class="textarea" style="min-height:70px" name="catatan"><?= e(post('catatan')) ?></textarea><?= field_err($errors, 'catatan') ?></div>
    <div class="form-actions"><button class="btn btn-primary" name="action" value="setuju" type="submit"><?= icon('check', 16) ?> Setujui</button><button class="btn btn-danger" name="action" value="revisi" type="submit">Minta Perbaikan</button></div></form>
  <?php else: ?><p class="hint">Status: <?= badge($rev['status_validasi']) ?><?= $rev['catatan_dpl'] ? ' · Catatan: ' . e($rev['catatan_dpl']) : '' ?></p><?php endif; ?></div>
<?php endif; ?>
<form class="toolbar" method="get"><div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari mahasiswa"></div>
  <select class="select" name="status"><option value="">Semua status</option><?php foreach (['Menunggu', 'Disetujui', 'Perlu Revisi'] as $s): ?><option <?= $fs === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select><button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button></form>
<div class="card"><?= card_head('Daftar logbook', $total . ' entri', 'checks') ?>
  <?php if (!$rows): ?><div class="empty"><h3>Tidak ada logbook</h3><p>Tidak ada logbook dengan status ini.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Mahasiswa</th><th>Tanggal</th><th>Aktivitas</th><th>Durasi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['nama']) ?></strong><span class="sub"><?= e($r['nim']) ?></span></td><td><?= e(tgl($r['tanggal'], 'short')) ?></td><td><?= e(mb_strimwidth($r['kegiatan'], 0, 55, '…')) ?></td><td><?= e(nilai_fmt($r['durasi_jam'])) ?> jam</td><td><?= badge($r['status_validasi']) ?></td>
      <td class="act"><a class="lnk" href="?<?= e(http_build_query(array_filter(['review' => $r['id'], 'status' => $fs, 'q' => $q, 'p' => $pg['page']]))) ?>"><?= $r['status_validasi'] === 'Menunggu' ? 'Validasi' : 'Lihat' ?></a></td></tr><?php endforeach; ?></tbody></table></div>
  <div class="tbl-foot"><span>Menampilkan <?= count($rows) ?> dari <?= $total ?> entri</span><?= pager_html($pg) ?></div><?php endif; ?></div>
<?php page_end();
