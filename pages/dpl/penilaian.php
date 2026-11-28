<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$d = dpl_guard('penilaian.php');
$JENIS = 'DPL'; $COL = 'dpl_id'; $profId = (int)$d['id']; $activeFile = 'penilaian.php';
require __DIR__ . '/../../includes/modules/penilaian_form.php';
