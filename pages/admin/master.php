<?php
/** Data Master — tab: Mahasiswa, DPL, Guru Pamong, Program Studi, Periode */
require_once __DIR__ . '/../../includes/bootstrap.php';
guard(ROLE_ADMIN);

$tabs = ['mahasiswa' => 'Mahasiswa', 'dpl' => 'DPL', 'pamong' => 'Guru Pamong', 'mentor' => 'Mentor (Pimpinan)', 'prodi' => 'Program Studi', 'periode' => 'Periode'];
$tab = get('tab', 'mahasiswa');
if (!isset($tabs[$tab])) $tab = 'mahasiswa';

// Modul menangani POST-nya sendiri (sebelum output) lalu me-render konten ke buffer
ob_start();
require __DIR__ . '/../../includes/modules/master_' . ($tab === 'prodi' ? 'prodi' : ($tab === 'periode' ? 'periode' : 'person')) . '.php';
$body = ob_get_clean();

$per = periode_aktif();
page_start(['title' => 'Data Master', 'active' => 'master.php', 'desc' => 'Kelola mahasiswa, DPL, Guru Pamong, dan data pendukung sistem.']);
?>
<div class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a href="?tab=<?= e($k) ?>" class="<?= $k === $tab ? 'active' : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<?= $body ?>
<?php page_end();
