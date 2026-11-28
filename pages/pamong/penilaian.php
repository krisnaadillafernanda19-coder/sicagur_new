<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$p = pamong_guard('penilaian.php');
$JENIS = 'Guru Pamong'; $COL = 'pamong_id'; $profId = (int)$p['id']; $activeFile = 'penilaian.php';
require __DIR__ . '/../../includes/modules/penilaian_form.php';
