<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_MENTOR);
$profil = profil_mentor();
$mentorId = (int) ($profil['id'] ?? 0);
$penugasan = $mentorId ? q_all("SELECT pm.*, l.nama_lokasi, l.alamat, l.wilayah, (SELECT COUNT(*) FROM kunjungan_mentoring km WHERE km.penugasan_id=pm.id AND km.status='Selesai') AS realisasi FROM penugasan_mentor pm JOIN lokasi l ON l.id=pm.lokasi_id WHERE pm.mentor_id=? ORDER BY l.nama_lokasi", [$mentorId]) : [];

$pid = get_int('penugasan');
$selected = null;
foreach ($penugasan as $t)
    if ((int) $t['id'] === $pid)
        $selected = $t;
if (is_post()) {
    csrf_check();
    $pid = post_int('penugasan_id');
    $selected = null;
    foreach ($penugasan as $t)
        if ((int) $t['id'] === $pid)
            $selected = $t;
    if (!$selected) {
        flash('danger', 'Penugasan tidak ditemukan atau bukan milik Anda.');
        redirect('kunjungan.php');
    }
    $urutan = post_int('kunjungan_ke');
    $tanggal = post('tanggal_kunjungan');
    $catatan = trim(post('catatan_mentoring'));
    $linkDrive = trim(post('link_drive'));
    $dateParts = explode('-', $tanggal);
    $validDate = count($dateParts) === 3 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) && checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0]);
    if ($urutan < 1 || $urutan > min(3, (int) $selected['target_kunjungan']) || !$validDate || $tanggal > date('Y-m-d') || !$catatan || mb_strlen($catatan) > 5000) {
        flash('danger', 'Periksa urutan (1–3), tanggal kunjungan yang sudah berlangsung, dan catatan (maksimal 5.000 karakter).');
        redirect('kunjungan.php?penugasan=' . $pid);
    }
    $host = strtolower((string) parse_url($linkDrive, PHP_URL_HOST));
    $scheme = strtolower((string) parse_url($linkDrive, PHP_URL_SCHEME));
    if (!filter_var($linkDrive, FILTER_VALIDATE_URL) || $scheme !== 'https' || !in_array($host, ['drive.google.com', 'docs.google.com', 'photos.google.com'], true)) {
        flash('danger', 'Masukkan tautan Google Drive yang valid (https://drive.google.com/...).');
        redirect('kunjungan.php?penugasan=' . $pid);
    }
    try {
        q("INSERT INTO kunjungan_mentoring (penugasan_id, mentor_id, lokasi_id, periode_id, kunjungan_ke, tanggal_kunjungan, catatan_mentoring, link_drive, status) VALUES (?,?,?,?,?,?,?,?,'Selesai')", [$pid, $mentorId, $selected['lokasi_id'], $selected['periode_id'], $urutan, $tanggal, $catatan, $linkDrive]);
        flash('success', 'Catatan mentoring berhasil disimpan.');
    } catch (PDOException $e) {
        flash('danger', 'Kunjungan ke-' . $urutan . ' sudah dicatat atau tidak dapat disimpan.');
    }
    redirect('kunjungan.php?penugasan=' . $pid);
}
$visits = $selected ? q_all("SELECT * FROM kunjungan_mentoring WHERE penugasan_id=? ORDER BY kunjungan_ke", [$selected['id']]) : [];

page_start(['title' => 'Catatan Mentoring', 'active' => 'kunjungan.php', 'desc' => 'Data sesuai penugasan akun Anda.']);
?>
<div class="card" style="padding:18px">
    <h3>Catatan Kunjungan</h3>
    <form method="get"><label>Sekolah</label><select class="input" name="penugasan" onchange="this.form.submit()">
            <option value="">Pilih sekolah</option><?php foreach ($penugasan as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= $pid === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['nama_lokasi']) ?>
                </option><?php endforeach ?>
        </select></form><?php if ($selected): ?>
        <hr>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="penugasan_id" value="<?= (int) $selected['id'] ?>">
            <div class="field"><label>Kunjungan ke</label><select class="input" name="kunjungan_ke"
                    required><?php for ($i = 1; $i <= min(3, (int) $selected['target_kunjungan']); $i++): ?>
                        <option value="<?= $i ?>"><?= $i ?></option><?php endfor ?>
                </select></div>
            <div class="field"><label>Tanggal</label><input class="input" type="date" name="tanggal_kunjungan" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="field"><label>Catatan mentoring</label><textarea class="textarea" name="catatan_mentoring"
                    required></textarea></div>
            <div class="field"><label>Link Dokumentasi Google Drive *</label><input class="input" type="url"
                    name="link_drive" placeholder="https://drive.google.com/..." maxlength="1000" required><span
                    class="hint">Pastikan akses tautan diberikan kepada pihak yang berwenang untuk memeriksa
                    dokumentasi.</span></div><button type="submit" class="btn btn-primary">Simpan kunjungan</button>
        </form><?php endif ?>
</div>
<div class="card" style="margin-top:16px"><?= card_head('Riwayat Kunjungan', count($visits) . ' catatan', 'activity') ?>
    <div class="tbl-wrap">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Ke</th>
                    <th>Tanggal</th>
                    <th>Catatan</th>
                    <th>Dokumentasi</th>
                </tr>
            </thead>
            <tbody><?php foreach ($visits as $v): ?>
                    <tr>
                        <td><?= (int) $v['kunjungan_ke'] ?></td>
                        <td><?= e($v['tanggal_kunjungan']) ?></td>
                        <td><?= nl2br(e($v['catatan_mentoring'])) ?></td>
                        <td><?php if (!empty($v['link_drive'])): ?><a class="btn btn-outline btn-sm"
                                    href="<?= e($v['link_drive']) ?>" target="_blank" rel="noopener noreferrer">Buka Google
                                    Drive</a><?php else: ?><span class="sub">Belum ada</span><?php endif; ?></td>
                    </tr><?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_end();
