<?php
/**
 * Modul generik CRUD akun + profil (Mahasiswa / DPL / Guru Pamong).
 * Di-include dari pages/admin/master.php; variabel $tab menentukan konfigurasi.
 */
$CFG = [
  'mahasiswa' => [
    'role' => 'mahasiswa',
    'table' => 'mahasiswa',
    'label' => 'Mahasiswa',
    'title' => 'Data mahasiswa',
    'icon' => 'database',
    'fields' => [
      'nim' => ['label' => 'NIM', 'rules' => 'required|max:30|regex:/^[0-9A-Za-z.\-]+$/', 'unique' => true],
      'fakultas' => ['label' => 'Fakultas', 'rules' => 'required|max:100', 'type' => 'fakultas'],
      'program_studi' => ['label' => 'Program Studi', 'rules' => 'required|max:100', 'type' => 'prodi'],
      'semester' => ['label' => 'Semester', 'rules' => 'int|between:1,14', 'type' => 'number'],
      'no_hp' => ['label' => 'No. HP', 'rules' => 'max:20|regex:/^[0-9+\-\s]{6,20}$/'],
      'alamat' => ['label' => 'Alamat', 'rules' => 'max:500', 'type' => 'textarea'],
    ],
    'cols' => ['nim' => 'NIM', 'nama' => 'NAMA', 'fakultas' => 'FAKULTAS', 'program_studi' => 'PROGRAM STUDI'],
    'search' => ['p.nim', 'u.nama', 'p.fakultas', 'p.program_studi'],
    'key' => 'nim',
  ],
  'dpl' => [
    'role' => 'dpl',
    'table' => 'dpl',
    'label' => 'DPL',
    'title' => 'Data DPL',
    'icon' => 'users',
    'fields' => [
      'nidn' => ['label' => 'NIDN', 'rules' => 'max:30|regex:/^[0-9A-Za-z.\-]+$/', 'unique' => true],
      'fakultas' => ['label' => 'Fakultas', 'rules' => 'max:100', 'type' => 'fakultas'],
      'program_studi' => ['label' => 'Program Studi', 'rules' => 'max:100', 'type' => 'prodi'],
      'no_hp' => ['label' => 'No. HP', 'rules' => 'max:20|regex:/^[0-9+\-\s]{6,20}$/'],
      'alamat' => ['label' => 'Alamat', 'rules' => 'max:500', 'type' => 'textarea'],
    ],
    'cols' => ['nidn' => 'NIDN', 'nama' => 'NAMA', 'fakultas' => 'FAKULTAS', 'program_studi' => 'PROGRAM STUDI'],
    'search' => ['p.nidn', 'u.nama', 'p.fakultas', 'p.program_studi'],
    'key' => 'nidn',
  ],
  'pamong' => [
    'role' => 'pamong',
    'table' => 'pamong',
    'label' => 'Guru Pamong',
    'title' => 'Data Guru Pamong',
    'icon' => 'users',
    'fields' => [
      'nip' => ['label' => 'NIP', 'rules' => 'max:30|regex:/^[0-9A-Za-z.\-]+$/', 'unique' => true],
      'nama_instansi' => ['label' => 'Instansi / Sekolah', 'rules' => 'max:150'],
      'jabatan' => ['label' => 'Jabatan', 'rules' => 'max:100'],
      'no_hp' => ['label' => 'No. HP', 'rules' => 'max:20|regex:/^[0-9+\-\s]{6,20}$/'],
      'alamat' => ['label' => 'Alamat', 'rules' => 'max:500', 'type' => 'textarea'],
    ],
    'cols' => ['nip' => 'NIP', 'nama' => 'NAMA', 'nama_instansi' => 'INSTANSI'],
    'search' => ['p.nip', 'u.nama', 'p.nama_instansi'],
    'key' => 'nip',
  ],
  'mentor' => [
    'role' => 'mentor',
    'table' => 'mentor',
    'label' => 'Mentor Pimpinan',
    'title' => 'Data Mentor (Pimpinan FITK)',
    'icon' => 'award',
    'fields' => [
      'nip' => ['label' => 'NIP', 'rules' => 'max:30|regex:/^[0-9A-Za-z.\-]+$/', 'unique' => true],
      'jabatan' => ['label' => 'Jabatan', 'rules' => 'required|max:100'],
      'no_hp' => ['label' => 'No. HP', 'rules' => 'max:20|regex:/^[0-9+\-\s]{6,20}$/'],
      'alamat' => ['label' => 'Alamat / Kantor', 'rules' => 'max:500', 'type' => 'textarea'],
    ],
    'cols' => ['nip' => 'NIP', 'nama' => 'NAMA', 'jabatan' => 'JABATAN', 'no_hp' => 'NO. HP'],
    'search' => ['p.nip', 'u.nama', 'p.jabatan'],
    'key' => 'nip',
  ],
][$tab];

$T = $CFG['table'];
$errors = [];
$self = (int) getCurrentUser()['id'];
$akunLokal = in_array($tab, ['pamong', 'mentor'], true);
$akademik = in_array($tab, ['mahasiswa', 'dpl'], true);
$kredensialBaru = $_SESSION['_master_kredensial_baru'] ?? null;
unset($_SESSION['_master_kredensial_baru']);


/* ------------------------------ POST: simpan / hapus */
if (is_post()) {
  csrf_check();
  $act = post('action');
  $profId = post_int('id');

  if ($act === 'download_kredensial' && $akunLokal) {
    $list = $_SESSION['_master_kredensial_unduh'][$tab] ?? [];
    if (!$list) {
      flash('warning', 'Tidak ada kredensial baru untuk diunduh atau sesi telah berakhir.');
      redirect('master.php?tab=' . $tab);
    }
    unset($_SESSION['_master_kredensial_unduh'][$tab]);
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    header('Content-Type: text/csv; charset=UTF-8');
    $filename = $tab === 'pamong' ? 'Data_Akun_Guru_Pamong.csv' : 'Data_Akun_Mentor_Pimpinan.csv';
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    if ($tab === 'pamong') {
      fputcsv($out, ['No.', 'Nama Guru Pamong', 'NIP', 'Username', 'Password Sementara'], ',', '"', "\\");
      $no = 1;
      foreach ($list as $item) {
        fputcsv($out, [$no++, $item['nama'], $item['nip'], $item['username'], $item['password']], ',', '"', "\\");
      }
    } else { // mentor
      fputcsv($out, ['No.', 'Nama Mentor', 'NIP', 'Jabatan', 'Username', 'Password Sementara'], ',', '"', "\\");
      $no = 1;
      foreach ($list as $item) {
        fputcsv($out, [$no++, $item['nama'], $item['nip'], $item['jabatan'], $item['username'], $item['password']], ',', '"', "\\");
      }
    }
    fclose($out);
    exit;
  }

  if ($akademik) {
    flash('warning', 'Identitas Mahasiswa dan DPL bersumber dari Portal Akademik. Administrator hanya dapat melihat data pada halaman ini.');
    redirect('master.php?tab=' . $tab);
  }

  if ($act === 'delete') {
    $row = q_one("SELECT user_id FROM {$T} WHERE id = ?", [$profId]);
    if (!$row) {
      flash('danger', 'Data tidak ditemukan.');
    } elseif ((int) $row['user_id'] === $self) {
      flash('danger', 'Anda tidak dapat menghapus akun Anda sendiri.');
    } else {
      try {
        q("DELETE FROM users WHERE id = ? AND role = ?", [$row['user_id'], $CFG['role']]);
        flash('success', $CFG['label'] . ' berhasil dihapus.');
      } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
          flash('danger', 'Data tidak dapat dihapus karena sudah dipakai pada data lain (pendaftaran/penempatan/penilaian). Nonaktifkan akun melalui menu Edit sebagai gantinya.');
        } else {
          error_log('[MASTER_DELETE] ' . $e->getMessage());
          flash('danger', 'Terjadi kesalahan saat menghapus data.');
        }
      }
    }
    redirect('master.php?tab=' . $tab);
  }

  if ($act === 'reset_password' && $akunLokal) {
    $row = q_one("SELECT u.id, u.username, u.nama FROM {$T} p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND u.role = ?", [$profId, $CFG['role']]);
    if (!$row) {
      flash('danger', 'Akun tidak ditemukan.');
    } else {
      $passwordSementara = bin2hex(random_bytes(12));
      q("UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?", [password_hash($passwordSementara, PASSWORD_DEFAULT), $row['id']]);
      $profDetail = q_one("SELECT * FROM {$T} WHERE id = ?", [$profId]);
      $credData = [
        'tab' => $tab,
        'label' => $CFG['label'],
        'nama' => $row['nama'],
        'nip' => $profDetail['nip'] ?? '-',
        'jabatan' => $profDetail['jabatan'] ?? '-',
        'instansi' => $profDetail['nama_instansi'] ?? '-',
        'username' => $row['username'],
        'password' => $passwordSementara,
      ];
      $_SESSION['_master_kredensial_baru'] = $credData;
      $_SESSION['_master_kredensial_unduh'][$tab] = [$credData];
      flash('success', 'Password sementara berhasil diperbarui. Silakan salin atau unduh file CSV.');
    }
    redirect('master.php?tab=' . $tab);
  }

  if ($act === 'save') {
    $isEdit = $profId > 0;
    $data = [
      'nama' => post('nama'),
      'username' => post('username'),
      'email' => post('email'),
      'password' => $_POST['password'] ?? '',
      'is_active' => post('is_active') === '1' ? '1' : '0',
    ];
    $rules = [
      'nama' => ['label' => 'Nama lengkap', 'rules' => 'required|max:100'],
      'username' => ['label' => 'Username', 'rules' => 'required|regex:/^[A-Za-z0-9._-]{3,50}$/'],
      'email' => ['label' => 'Email', 'rules' => 'required|email|max:100'],
      'password' => ['label' => 'Password', 'rules' => $akunLokal ? '' : (($isEdit ? '' : 'required|') . 'min:8|max:72')],
    ];
    foreach ($CFG['fields'] as $f => $def) {
      $data[$f] = post($f);
      $rules[$f] = ['label' => $def['label'], 'rules' => $def['rules']];
    }
    if ($akunLokal)
      $data['password'] = '';
    $errors = validate($data, $rules);

    // Validasi relasi fakultas & program studi jika keduanya ada
    if (isset($data['fakultas'], $data['program_studi'])) {
      if ($data['fakultas'] !== '' && $data['program_studi'] !== '') {
        if (!validasi_fakultas_prodi($data['fakultas'], $data['program_studi'])) {
          $errors['program_studi'] = 'Program studi tidak terdaftar di bawah ' . $data['fakultas'] . '.';
        }
      } elseif ($data['program_studi'] !== '' && $data['fakultas'] === '') {
        $data['fakultas'] = fakultas_dari_prodi($data['program_studi']);
      }
    }

    $existing = $isEdit ? q_one("SELECT * FROM {$T} WHERE id = ?", [$profId]) : null;
    if ($isEdit && !$existing)
      $errors['nama'] = 'Data yang diedit tidak ditemukan.';
    $uid = $existing['user_id'] ?? 0;

    if (!isset($errors['username']) && q_val("SELECT id FROM users WHERE username = ? AND id <> ?", [$data['username'], $uid]))
      $errors['username'] = 'Username sudah dipakai.';
    if (!isset($errors['email']) && q_val("SELECT id FROM users WHERE email = ? AND id <> ?", [$data['email'], $uid]))
      $errors['email'] = 'Email sudah dipakai.';
    $kf = $CFG['key'];
    if (!isset($errors[$kf]) && $data[$kf] !== '' && q_val("SELECT id FROM {$T} WHERE {$kf} = ? AND id <> ?", [$data[$kf], $profId]))
      $errors[$kf] = $CFG['fields'][$kf]['label'] . ' sudah terdaftar.';
    if ($isEdit && $uid === $self && $data['is_active'] !== '1')
      $errors['is_active'] = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';

    if (!$errors) {
      $pdo = db();
      try {
        $pdo->beginTransaction();
        $vals = [];
        foreach ($CFG['fields'] as $f => $def)
          $vals[$f] = $data[$f] === '' ? null : $data[$f];
        if ($T === 'mentor') {
          $vals['nama'] = $data['nama'];
        }
        if ($isEdit) {
          if ($data['password'] !== '') {
            q("UPDATE users SET nama=?, username=?, email=?, password=?, is_active=? WHERE id=?", [$data['nama'], $data['username'], $data['email'], password_hash($data['password'], PASSWORD_BCRYPT), (int) $data['is_active'], $uid]);
          } else {
            q("UPDATE users SET nama=?, username=?, email=?, is_active=? WHERE id=?", [$data['nama'], $data['username'], $data['email'], (int) $data['is_active'], $uid]);
          }
          $set = implode(', ', array_map(fn($f) => "{$f} = ?", array_keys($vals)));
          q("UPDATE {$T} SET {$set} WHERE id = ?", array_merge(array_values($vals), [$profId]));
        } else {
          $passwordSementara = $akunLokal ? bin2hex(random_bytes(12)) : $data['password'];
          q("INSERT INTO users (nama, username, email, password, role, is_active, must_change_password) VALUES (?,?,?,?,?,?,?)", [
            $data['nama'],
            $data['username'],
            $data['email'],
            password_hash($passwordSementara, PASSWORD_DEFAULT),
            $CFG['role'],
            (int) $data['is_active'],
            $akunLokal ? 1 : 0
          ]);
          $newUid = (int) $pdo->lastInsertId();
          $cols = implode(', ', array_keys($vals));
          $ph = implode(', ', array_fill(0, count($vals) + 1, '?'));
          q("INSERT INTO {$T} (user_id, {$cols}) VALUES ({$ph})", array_merge([$newUid], array_values($vals)));
        }
        $pdo->commit();
        if (!$isEdit && $akunLokal) {
          $credData = [
            'tab' => $tab,
            'label' => $CFG['label'],
            'nama' => $data['nama'],
            'nip' => $vals['nip'] ?? '-',
            'jabatan' => $vals['jabatan'] ?? '-',
            'instansi' => $vals['nama_instansi'] ?? '-',
            'username' => $data['username'],
            'password' => $passwordSementara,
          ];
          $_SESSION['_master_kredensial_baru'] = $credData;
          $_SESSION['_master_kredensial_unduh'][$tab] = [$credData];
        }
        flash('success', $CFG['label'] . ($isEdit ? ' berhasil diperbarui.' : ' berhasil ditambahkan.'));
        redirect('master.php?tab=' . $tab);
      } catch (PDOException $e) {
        if ($pdo->inTransaction())
          $pdo->rollBack();
        error_log('[MASTER_SAVE] ' . $e->getMessage());
        $errors['nama'] = $e->getCode() === '23000' ? 'Data duplikat atau tidak memenuhi relasi database.' : 'Gagal menyimpan data.';
      }
    }
    old_set($data + ['id' => $profId]);
  }
}

/* ------------------------------ Data tampilan */
$q = get('q');
$st = get('status');
$where = ['1=1'];
$params = [];
if ($akademik) {
  $where[] = "(p.fakultas LIKE '%Tarbiyah%' OR p.fakultas LIKE '%FITK%')";
}
if ($q !== '') {
  $where[] = '(' . implode(' OR ', array_map(fn($c) => "{$c} LIKE ?", $CFG['search'])) . ')';
  $params = array_fill(0, count($CFG['search']), '%' . $q . '%');
}
if ($st === 'Aktif')
  $where[] = 'u.is_active = 1';
elseif ($st === 'Nonaktif')
  $where[] = 'u.is_active = 0';
$W = implode(' AND ', $where);
$total = (int) q_val("SELECT COUNT(*) FROM {$T} p JOIN users u ON u.id = p.user_id WHERE {$W}", $params);
$grandTotal = $akademik
  ? (int) q_val("SELECT COUNT(*) FROM {$T} p WHERE (p.fakultas LIKE '%Tarbiyah%' OR p.fakultas LIKE '%FITK%')")
  : (int) q_val("SELECT COUNT(*) FROM {$T}");
$pg = paginate($total, 10);
$rows = q_all("SELECT p.*, u.nama, u.username, u.email, u.is_active FROM {$T} p JOIN users u ON u.id = p.user_id WHERE {$W} ORDER BY u.nama LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

$detailId = $akademik ? get_int('detail') : 0;
$detailData = $detailId > 0 ? q_one("SELECT p.*, u.nama, u.username, u.email, u.is_active FROM {$T} p JOIN users u ON u.id = p.user_id WHERE p.id = ?", [$detailId]) : null;
$editId = $akademik ? 0 : get_int('edit');
$showForm = !$akademik && ((get('new') === '1') || $editId > 0 || !empty($errors));
$formData = [];
if ($showForm) {
  if (!empty($_SESSION['_old']) && $errors) {
    $formData = $_SESSION['_old'];
  } elseif ($editId > 0) {
    $formData = q_one("SELECT p.*, u.nama, u.username, u.email, u.is_active FROM {$T} p JOIN users u ON u.id = p.user_id WHERE p.id = ?", [$editId]) ?: [];
    if (!$formData) {
      $showForm = false;
    }
  } else {
    $formData = ['is_active' => '1'];
  }
}
old_clear();
$fakultasList = daftar_fakultas();
$prodiList = q_all("SELECT id, kode, nama, fakultas FROM program_studi WHERE fakultas LIKE '%Tarbiyah%' OR fakultas LIKE '%FITK%' ORDER BY nama");
$fid = (int) ($formData['id'] ?? 0);
?>
<?php if ($kredensialBaru && $akunLokal): ?>
  <div class="card" style="margin-bottom:20px;border-left:4px solid var(--primary);background:#fcfdfc">
    <?= card_head('Kredensial Akun ' . e($kredensialBaru['label']) . ' Berhasil Dibuat', 'Salin sekarang atau unduh file CSV. Password sementara ini tidak ditampilkan lagi setelah sesi berakhir.', 'lock') ?>
    <div style="padding:16px 20px;">
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:16px;margin-bottom:16px;background:var(--card);padding:14px;border-radius:8px;border:1px solid var(--border)">
        <div>
          <span style="font-size:12px;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:0.5px">Nama Lengkap</span>
          <strong style="font-size:15px"><?= e($kredensialBaru['nama']) ?></strong>
          <?php if (!empty($kredensialBaru['nip']) && $kredensialBaru['nip'] !== '-'): ?>
            <span style="font-size:12px;color:var(--text-muted);display:block">NIP: <?= e($kredensialBaru['nip']) ?></span>
          <?php endif; ?>
          <?php if (!empty($kredensialBaru['jabatan']) && $kredensialBaru['jabatan'] !== '-'): ?>
            <span style="font-size:12px;color:var(--text-muted);display:block">Jabatan: <?= e($kredensialBaru['jabatan']) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <span style="font-size:12px;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:0.5px">Username Login</span>
          <div style="display:flex;align-items:center;gap:6px;margin-top:2px">
            <code style="font-size:14px;font-weight:600;padding:4px 8px;background:var(--bg);border-radius:4px"><?= e($kredensialBaru['username']) ?></code>
            <button type="button" class="btn btn-outline btn-sm" style="padding:4px 8px;font-size:12px" onclick="navigator.clipboard.writeText('<?= e($kredensialBaru['username']) ?>');this.textContent='Tersalin!';setTimeout(()=>this.textContent='Salin',2000)">Salin</button>
          </div>
        </div>
        <div>
          <span style="font-size:12px;color:var(--text-muted);display:block;text-transform:uppercase;letter-spacing:0.5px">Password Sementara</span>
          <div style="display:flex;align-items:center;gap:6px;margin-top:2px">
            <code style="font-size:14px;font-weight:600;padding:4px 8px;background:var(--bg);border-radius:4px;color:var(--primary)"><?= e($kredensialBaru['password']) ?></code>
            <button type="button" class="btn btn-outline btn-sm" style="padding:4px 8px;font-size:12px" onclick="navigator.clipboard.writeText('<?= e($kredensialBaru['password']) ?>');this.textContent='Tersalin!';setTimeout(()=>this.textContent='Salin',2000)">Salin</button>
          </div>
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
        <p class="hint" style="margin:0;max-width:650px">Sampaikan informasi akun secara pribadi kepada pemilik akun. Pengguna diwajibkan mengganti kata sandi saat pertama kali login ke sistem SICAGUR+ FITK.</p>
        <form method="post" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="download_kredensial">
          <button type="submit" class="btn btn-primary btn-sm"><?= icon('download', 14) ?> Unduh CSV Kredensial</button>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>
<?php if ($akademik): ?>
  <div class="card" style="margin-bottom:18px;border-left:4px solid var(--primary)">
    <?= card_head('Data Akademik Terintegrasi (FITK)', 'Data identitas berasal dari proses autentikasi dan sinkronisasi profil Portal Kampus Fakultas Ilmu Tarbiyah dan Keguruan', 'database') ?>
    <p class="hint" style="margin:0">Daftar ini menampilkan data mahasiswa/DPL Fakultas Ilmu Tarbiyah dan Keguruan (FITK) yang sudah tercatat di SICAGUR+ FITK. Identitas bersumber resmi dari Portal Kampus.</p>
    <?php if ($tab === 'dpl'): ?>
      <p class="hint" style="margin-top:10px">Penetapan dosen sebagai DPL dan penugasannya tetap dikelola melalui alur penempatan PLP, bukan melalui perubahan identitas akademik.</p>
    <?php endif; ?>
  </div>
  <?php if ($detailData): ?>
    <div class="card" style="margin-bottom:18px">
      <?= card_head('Detail ' . $CFG['label'], 'Informasi yang tercatat pada database SICAGUR+ FITK', 'user', '<a href="master.php?tab=' . e($tab) . '" class="btn btn-outline btn-sm">Kembali</a>') ?>
      <dl class="kv">
        <dt>Nama</dt>
        <dd><?= e($detailData['nama'] ?? '-') ?></dd>
        <dt>Username Portal</dt>
        <dd><?= e($detailData['username'] ?? '-') ?></dd>
        <dt><?= $tab === 'mahasiswa' ? 'NIM' : 'NIDN' ?></dt>
        <dd><?= e($detailData[$CFG['key']] ?: '-') ?></dd>
        <?php if ($tab === 'dpl'): ?>
          <dt>NIP</dt>
          <dd><?= e($detailData['nip'] ?? '-') ?></dd>
        <?php endif; ?>
        <dt>Fakultas</dt>
        <dd><?= e($detailData['fakultas'] ?? '-') ?></dd>
        <dt>Program Studi</dt>
        <dd><?= e($detailData['program_studi'] ?? '-') ?></dd>
        <?php if ($tab === 'mahasiswa'): ?>
          <dt>Semester</dt>
          <dd><?= e($detailData['semester'] ?? '-') ?></dd>
        <?php endif; ?>
        <dt>Email</dt>
        <dd><?= e($detailData['email'] ?? '-') ?></dd>
        <dt>No. HP</dt>
        <dd><?= e($detailData['no_hp'] ?? '-') ?></dd>
        <dt>Alamat</dt>
        <dd><?= e($detailData['alamat'] ?? '-') ?></dd>
        <dt>Status Akun</dt>
        <dd><?= badge(!empty($detailData['is_active']) ? 'Aktif' : 'Tidak Aktif') ?></dd>
      </dl>
    </div>
  <?php endif; ?>
<?php endif; ?>
<?php if ($showForm): ?>
  <div class="card">
    <?= card_head(($fid ? 'Edit ' : 'Tambah ') . $CFG['label'], 'Data akun dan profil ' . e($CFG['label']), 'edit', '<a class="btn btn-outline btn-sm" href="master.php?tab=' . e($tab) . '">Batal</a>') ?>
    <form method="post" autocomplete="off" style="padding:16px 20px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $fid ?>">

      <div style="font-size:13px;font-weight:700;color:var(--primary);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;padding-bottom:6px;border-bottom:1px solid var(--border)">
        1. Informasi Pribadi & Penugasan
      </div>
      <div class="row3">
        <div class="field">
          <label>Nama Lengkap *</label>
          <input class="input <?= isset($errors['nama']) ? 'err' : '' ?>" name="nama" maxlength="100" value="<?= e($formData['nama'] ?? '') ?>" placeholder="Nama lengkap beserta gelar jika ada">
          <?= field_err($errors, 'nama') ?>
        </div>
        <div class="field">
          <label>NIP</label>
          <input class="input <?= isset($errors['nip']) ? 'err' : '' ?>" name="nip" maxlength="30" value="<?= e($formData['nip'] ?? '') ?>" placeholder="Nomor Induk Pegawai">
          <?= field_err($errors, 'nip') ?>
        </div>
        <?php if ($tab === 'pamong'): ?>
          <div class="field">
            <label>Instansi / Sekolah Mitra</label>
            <input class="input <?= isset($errors['nama_instansi']) ? 'err' : '' ?>" name="nama_instansi" maxlength="150" value="<?= e($formData['nama_instansi'] ?? '') ?>" placeholder="Nama sekolah tempat bertugas">
            <?= field_err($errors, 'nama_instansi') ?>
          </div>
        <?php elseif ($tab === 'mentor'): ?>
          <div class="field">
            <label>Jabatan *</label>
            <input class="input <?= isset($errors['jabatan']) ? 'err' : '' ?>" name="jabatan" maxlength="100" value="<?= e($formData['jabatan'] ?? '') ?>" placeholder="Contoh: Dekan, Wakil Dekan, Kepala Laboratorium FITK">
            <?= field_err($errors, 'jabatan') ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="row3" style="margin-top:10px">
        <?php if ($tab === 'pamong'): ?>
          <div class="field">
            <label>Jabatan di Sekolah</label>
            <input class="input" name="jabatan" maxlength="100" value="<?= e($formData['jabatan'] ?? '') ?>" placeholder="Contoh: Guru Pamong, Guru Mata Pelajaran">
          </div>
        <?php endif; ?>
        <div class="field">
          <label>No. HP / WhatsApp</label>
          <input class="input" name="no_hp" maxlength="20" value="<?= e($formData['no_hp'] ?? '') ?>" placeholder="08xxxxxxxxxx">
        </div>
        <div class="field" style="<?= $tab === 'mentor' ? 'grid-column: span 2;' : '' ?>">
          <label>Alamat / Kantor</label>
          <input class="input" name="alamat" maxlength="500" value="<?= e($formData['alamat'] ?? '') ?>" placeholder="Alamat instansi / kantor">
        </div>
      </div>

      <div style="font-size:13px;font-weight:700;color:var(--primary);text-transform:uppercase;letter-spacing:0.5px;margin-top:24px;margin-bottom:12px;padding-bottom:6px;border-bottom:1px solid var(--border)">
        2. Akun Login & Akses Portal
      </div>
      <div class="row3">
        <div class="field">
          <label>Username *</label>
          <input class="input <?= isset($errors['username']) ? 'err' : '' ?>" name="username" maxlength="50" value="<?= e($formData['username'] ?? '') ?>" placeholder="Username login">
          <?= field_err($errors, 'username') ?>
        </div>
        <div class="field">
          <label>Email *</label>
          <input class="input <?= isset($errors['email']) ? 'err' : '' ?>" type="email" name="email" maxlength="100" value="<?= e($formData['email'] ?? '') ?>" placeholder="email@contoh.com">
          <?= field_err($errors, 'email') ?>
        </div>
        <div class="field">
          <label>Status Akun</label>
          <select class="select" name="is_active">
            <option value="1" <?= ($formData['is_active'] ?? '1') == '1' ? 'selected' : '' ?>>Aktif</option>
            <option value="0" <?= ($formData['is_active'] ?? '1') == '0' ? 'selected' : '' ?>>Nonaktif</option>
          </select>
          <?= field_err($errors, 'is_active') ?>
        </div>
      </div>

      <div style="background:var(--bg);padding:12px 14px;border-radius:8px;margin-top:12px;font-size:13px;color:var(--text-muted)">
        <?= $fid 
          ? '<strong>Kata Sandi:</strong> Kata sandi saat ini tersimpan dalam bentuk enkripsi hash yang aman. Jika pengguna membutuhkan kredensial baru, gunakan tombol <em>Reset Password</em> pada daftar akun.' 
          : '<strong>Kata Sandi Sementara:</strong> Password sementara yang unik akan dibuat secara otomatis saat akun disimpan. Anda dapat langsung menyalinnya atau mengunduh file CSV Excel. Pengguna diwajibkan mengganti kata sandi pada saat pertama kali login.' 
        ?>
      </div>

      <div class="form-actions" style="margin-top:20px">
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Data <?= e($CFG['label']) ?></button>
        <a class="btn btn-outline" href="master.php?tab=<?= e($tab) ?>">Batal</a>
      </div>
    </form>
  </div>
<?php endif; ?>

<form class="toolbar" method="get">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= e($q) ?>"
      placeholder="Cari <?= e(strtolower(implode(', ', array_slice(array_values($CFG['cols']), 0, 3)))) ?>"></div>
  <select class="select" name="status">
    <option value="">Semua status</option>
    <option <?= $st === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
    <option <?= $st === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
  </select>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Terapkan</button>
</form>

<div class="card">
  <?= card_head($CFG['title'], $grandTotal . ' data tercatat', $CFG['icon'], $akademik ? '' : '<a class="btn btn-primary" href="?tab=' . e($tab) . '&new=1">' . icon('plus', 16) . ' Tambah ' . e($CFG['label']) . '</a>') ?>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('database', 30) ?>
      <h3>Belum ada data</h3>
      <p>
        <?= $q !== '' || $st !== '' ? 'Tidak ada data yang cocok dengan filter.' : ($akademik ? 'Belum ada data yang tercatat dari autentikasi / sinkronisasi Portal Kampus.' : 'Klik "Tambah ' . e($CFG['label']) . '" untuk mulai mengisi data.') ?>
      </p>
    </div>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <?php foreach ($CFG['cols'] as $label): ?>
              <th><?= e($label) ?></th><?php endforeach; ?>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <?php foreach ($CFG['cols'] as $c => $label): ?>
                <td>
                  <?= $c === 'nama' ? '<strong>' . e($r['nama']) . '</strong><span class="sub">' . e($r['email']) . '</span>' : e($r[$c] ?? '-') ?>
                </td>
              <?php endforeach; ?>
              <td><?= badge($r['is_active'] ? 'Aktif' : 'Tidak Aktif') ?></td>
              <td class="act">
                <?php if ($akademik): ?>
                  <a class="lnk" href="?tab=<?= e($tab) ?>&detail=<?= (int) $r['id'] ?>">Lihat Detail</a>
                <?php else: ?>
                  <a class="lnk" href="?tab=<?= e($tab) ?>&edit=<?= (int) $r['id'] ?>">Edit</a>
                <?php endif; ?>
                <?php if ($akunLokal): ?>
                  <form class="inline" method="post"
                    data-confirm="Reset password sementara akun <?= e($r['nama']) ?>? Password lama tidak akan berlaku lagi.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden"
                      name="id" value="<?= (int) $r['id'] ?>">
                    <button class="lnk" type="submit">Reset Password</button>
                  </form>
                <?php endif; ?>
                <?php if (!$akademik): ?>
                  <form class="inline" method="post"
                    data-confirm="Hapus <?= e($r['nama']) ?>? Tindakan ini tidak dapat dibatalkan.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id"
                      value="<?= (int) $r['id'] ?>">
                    <button class="lnk" type="submit">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="tbl-foot"><span>Menampilkan <?= count($rows) ?> dari <?= $total ?> data</span><?= pager_html($pg) ?></div>
  <?php endif; ?>
</div>