<?php

/***
 * * Modul Profil (dipakai seluruh role: Mahasiswa, DPL, Guru Pamong, Admin).*
 * **
 * * Mahasiswa: Read-Only Academic Profile — data bersumber dari Bridge API v2.*
 * * Role lain: Profil editable dengan upload foto & ganti password.*
 */

$user = getCurrentUser();

$role = getCurrentRole();



$prof = match ($role) {

  ROLE_MAHASISWA => profil_mahasiswa(),

  ROLE_DPL => profil_dpl(),

  ROLE_PAMONG => profil_pamong(),

  ROLE_MENTOR => profil_mentor(),

  ROLE_MITRA => profil_mitra(),

  default => null

};



$table = match ($role) {

  ROLE_MAHASISWA => 'mahasiswa',

  ROLE_DPL => 'dpl',

  ROLE_PAMONG => 'pamong',

  ROLE_MENTOR => 'mentor',

  default => null

};



$editable = match ($role) {

  ROLE_MAHASISWA => [], // mahasiswa tidak boleh edit via form ini

  ROLE_DPL => ['no_hp' => ['No. HP / WhatsApp', 'max:20|regex:/^[0-9+\\\\-\\\s]{6,20}$/'], 'alamat' => ['Alamat', 'max:500']],

  ROLE_PAMONG => ['jabatan' => ['Jabatan', 'max:100'], 'no_hp' => ['No. HP / WhatsApp', 'max:20|regex:/^[0-9+\\\\-\\\s]{6,20}$/'], 'alamat' => ['Alamat', 'max:500']],

  ROLE_MENTOR => ['no_hp' => ['No. HP / WhatsApp', 'max:20|regex:/^[0-9+\\\\-\\\s]{6,20}$/'], 'alamat' => ['Alamat', 'max:500']],

  default => [],

};

$errA = [];

$errB = [];

$mitraWajibGantiPassword = in_array($role, [ROLE_MITRA, ROLE_PAMONG, ROLE_MENTOR], true) &&
  (int) q_val('SELECT must_change_password FROM users WHERE id = ?', [$user['id']]) === 1;

if (is_post()) {

  csrf_check();

  $act = post('action');

  if ($mitraWajibGantiPassword && $act !== 'password') {
    flash('warning', 'Ganti password sementara terlebih dahulu untuk mengaktifkan akun.');
    redirect('profil.php?mode=password');
  }

  if ($role === ROLE_DPL && $act !== 'sync_portal') {

    flash('danger', 'Data profil dan password DPL hanya dapat dikelola melalui Portal Akademik.');

    redirect('profil.php');

  }



  // ── BLOK KEAMANAN: mahasiswa tidak boleh menjalankan aksi edit apapun ──────

  if ($role === ROLE_MAHASISWA && in_array($act, ['data', 'foto', 'hapus_foto', 'password'], true)) {

    flash('warning', 'Profil akademik mahasiswa dikelola terpusat oleh Portal Kampus UIN Siber Syekh Nurjati Cirebon. Gunakan tombol Sinkronkan Data Portal untuk memperbarui informasi.');

    redirect('profil.php');

  }



  // ── 0. Sinkronisasi Data Portal (Bridge API v2 GET /api/v2/profil) ──────────

  if ($act === 'sync_portal') {

    require_once __DIR__ . '/../api_client.php';

    $apiToken = $_SESSION['api_token'] ?? null;

    if (empty($apiToken)) {

      flash('warning', 'Sesi token Bridge API tidak aktif. Silakan logout lalu login kembali melalui portal kampus.');

      redirect('profil.php');

    }



    $profResp = bridge_api_get_profil($apiToken);

    if (!$profResp['success'] || !is_array($profResp['data'])) {

      flash('danger', 'Gagal menyinkronkan profil: ' . ($profResp['message'] ?? 'Respons API tidak valid.'));

      redirect('profil.php');

    }



    $dataApi = $profResp['data'];

    $pdo = db();

    $pdo->beginTransaction();



    if ($role === ROLE_MAHASISWA) {

      $nama = $dataApi['nama'] ?? $user['nama'];

      $email = (!empty($dataApi['email']) && $dataApi['email'] !== '-') ? $dataApi['email'] : $user['email'];



      // Sinkronkan foto hanya jika berupa URL valid resmi (bukan nama file semata)

      $fotoApi = $dataApi['foto'] ?? null;

      $fotoVal = (is_string($fotoApi) && filter_var($fotoApi, FILTER_VALIDATE_URL)) ? $fotoApi : null;



      if ($fotoVal !== null) {

        q("UPDATE users SET nama = ?, email = ?, foto = ? WHERE id = ?", [$nama, $email, $fotoVal, $user['id']]);

        $_SESSION['user']['foto'] = $fotoVal;

      } else {

        q("UPDATE users SET nama = ?, email = ? WHERE id = ?", [$nama, $email, $user['id']]);

      }



      $rawFak = trim((string)($dataApi['fakultas_nama'] ?? $dataApi['fakultas'] ?? ''));
      $rawProdi = trim((string)($dataApi['program_studi_nama'] ?? $dataApi['program_studi'] ?? ''));
      if ($rawFak !== '' && !is_fakultas_fitk($rawFak)) {
        flash('danger', 'Sinkronisasi profil gagal: Akun Anda bukan berasal dari Fakultas Ilmu Tarbiyah dan Keguruan (FITK).');
        redirect('profil.php');
      }
      $fakultasSync = ($rawFak !== '' && is_fakultas_fitk($rawFak)) ? FAKULTAS_FITK : null;
      $prodiSync = ($rawProdi !== '' && is_prodi_fitk($rawProdi)) ? $rawProdi : null;

      q("UPDATE mahasiswa SET
            program_studi  = COALESCE(NULLIF(?, ''), program_studi),
            fakultas       = COALESCE(NULLIF(?, ''), fakultas),
            no_hp          = COALESCE(NULLIF(?, ''), no_hp),
            alamat         = COALESCE(NULLIF(?, ''), alamat),
            tahun_masuk    = COALESCE(?, tahun_masuk),
            status_akademik= COALESCE(NULLIF(?, ''), status_akademik)
         WHERE user_id = ?", [
        $prodiSync,
        $fakultasSync,
        $dataApi['no_hp'] ?? null,
        $dataApi['alamat'] ?? null,
        !empty($dataApi['tahun_masuk']) ? (int) $dataApi['tahun_masuk'] : null,
        $dataApi['status'] ?? 'AKTIF',
        $user['id']
      ]);

      $_SESSION['user']['nama'] = $nama;

      $_SESSION['user']['email'] = $email;



    } elseif ($role === ROLE_DPL) {

      $nama = $dataApi['nama'] ?? $user['nama'];

      $email = (!empty($dataApi['email_kampus']) && $dataApi['email_kampus'] !== '-') ? $dataApi['email_kampus'] : $user['email'];

      q("UPDATE users SET nama = ?, email = ? WHERE id = ?", [$nama, $email, $user['id']]);

      q("UPDATE dpl SET

            nip               = COALESCE(NULLIF(?, ''), nip),

            nidn              = COALESCE(NULLIF(?, ''), nidn),

            gelar_depan       = COALESCE(NULLIF(?, ''), gelar_depan),

            gelar_belakang    = COALESCE(NULLIF(?, ''), gelar_belakang),

            program_studi     = COALESCE(NULLIF(?, ''), program_studi),

            fakultas          = COALESCE(NULLIF(?, ''), fakultas),

            no_hp             = COALESCE(NULLIF(?, ''), no_hp),

            alamat            = COALESCE(NULLIF(?, ''), alamat),

            email_kampus      = COALESCE(NULLIF(?, ''), email_kampus),

            status_kepegawaian= COALESCE(NULLIF(?, ''), status_kepegawaian)

         WHERE user_id = ?", [

        $dataApi['nip'] ?? null,

        $dataApi['nidn'] ?? null,

        $dataApi['gelar_depan'] ?? null,

        $dataApi['gelar_belakang'] ?? null,

        $dataApi['program_studi'] ?? null,

        $dataApi['fakultas'] ?? null,

        $dataApi['no_hp'] ?? null,

        $dataApi['alamat'] ?? null,

        $dataApi['email_kampus'] ?? null,

        $dataApi['status'] ?? null,

        $user['id']

      ]);

      $_SESSION['user']['nama'] = $nama;

      $_SESSION['user']['email'] = $email;

    }



    $pdo->commit();

    flash('success', 'Data profil berhasil disinkronkan langsung dari server Bridge API v2 UIN Siber Syekh Nurjati Cirebon.');

    redirect('profil.php');

  }



  // ── 1. Perbarui Data Diri (role selain mahasiswa) ────────────────────────────

  if ($act === 'data') {

    $d = ['nama' => post('nama'), 'email' => post('email')];

    $rules = ['nama' => ['label' => 'Nama', 'rules' => 'required|max:100'], 'email' => ['label' => 'Email', 'rules' => 'required|email|max:100']];

    foreach ($editable as $f => [$lb, $ru]) {

      $d[$f] = post($f);

      $rules[$f] = ['label' => $lb, 'rules' => $ru];

    }

    $errA = validate($d, $rules);

    if (!isset($errA['email']) && q_val("SELECT id FROM users WHERE email = ? AND id <> ?", [$d['email'], $user['id']]))

      $errA['email'] = 'Email sudah dipakai akun lain.';

    if (!$errA) {

      $pdo = db();

      $pdo->beginTransaction();

      q("UPDATE users SET nama = ?, email = ? WHERE id = ?", [$d['nama'], $d['email'], $user['id']]);

      if ($table && $prof && $editable) {
        $editableVals = array_map(fn($f) => $d[$f] === '' ? null : $d[$f], array_keys($editable));
        $setFields = array_keys($editable);
        if ($table === 'mentor') {
          $setFields[] = 'nama';
          $editableVals[] = $d['nama'];
        }
        $set = implode(', ', array_map(fn($f) => "{$f} = ?", $setFields));
        q("UPDATE {$table} SET {$set} WHERE user_id = ?", array_merge($editableVals, [$user['id']]));
      }

      $pdo->commit();

      $_SESSION['user']['nama'] = $d['nama'];

      $_SESSION['user']['email'] = $d['email'];

      flash('success', 'Data profil berhasil diperbarui.');

      redirect('profil.php');

    }

    old_set($d);

  }



  // ── 2. Unggah Foto Profil ─────────────────────────────────────────────────────
  elseif ($act === 'foto') {

    if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {

      $res = save_upload($_FILES['foto'], 'profil', FOTO_PROFIL_RULE, 'u' . $user['id']);

      if (!$res['ok']) {

        flash('danger', 'Gagal mengunggah foto profil: ' . $res['error']);

      } else {

        $oldFoto = q_val("SELECT foto FROM users WHERE id = ?", [$user['id']]);

        if ($oldFoto)

          delete_upload($oldFoto);

        q("UPDATE users SET foto = ? WHERE id = ?", [$res['path_file'], $user['id']]);

        $_SESSION['user']['foto'] = $res['path_file'];

        flash('success', 'Foto profil berhasil diperbarui.');

        redirect('profil.php');

      }

    } else {

      flash('danger', 'Pilih file foto terlebih dahulu.');

      redirect('profil.php');

    }

  }



  // ── 3. Hapus Foto Profil ──────────────────────────────────────────────────────
  elseif ($act === 'hapus_foto') {

    $oldFoto = q_val("SELECT foto FROM users WHERE id = ?", [$user['id']]);

    if ($oldFoto)

      delete_upload($oldFoto);

    q("UPDATE users SET foto = NULL WHERE id = ?", [$user['id']]);

    $_SESSION['user']['foto'] = null;

    flash('success', 'Foto profil telah dihapus (kembali ke avatar default).');

    redirect('profil.php');

  }



  // ── 4. Ganti Password ─────────────────────────────────────────────────────────
  elseif ($act === 'password') {

    $cur = $_POST['password_lama'] ?? '';

    $new = $_POST['password_baru'] ?? '';

    $conf = $_POST['password_konfirmasi'] ?? '';

    $hash = (string) q_val("SELECT password FROM users WHERE id = ?", [$user['id']]);

    if ($cur === '' || !password_verify($cur, $hash))

      $errB['password_lama'] = 'Password lama tidak sesuai.';

    if (mb_strlen($new) < 8 || mb_strlen($new) > 72)

      $errB['password_baru'] = 'Password baru harus 8–72 karakter.';
    elseif ($new !== $conf)

      $errB['password_konfirmasi'] = 'Konfirmasi password tidak sama.';

    if ($mitraWajibGantiPassword && $new === $cur) {
      $errB['password_baru'] = 'Password baru harus berbeda dari password sementara.';
    }

    if (!$errB) {
      if (in_array($role, [ROLE_MITRA, ROLE_PAMONG, ROLE_MENTOR], true)) {
        q('UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT), $user['id']]);
        $mitraWajibGantiPassword = false;
      } else {
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT), $user['id']]);
      }

      session_regenerate_id(true);

      flash('success', 'Password berhasil diganti.');

      redirect('profil.php');

    }

  }

}



// ── Data tampilan ─────────────────────────────────────────────────────────────

$u = q_one("SELECT nama, username, email, foto FROM users WHERE id = ?", [$user['id']]);

$v = fn($k, $fb = '') => $_SESSION['_old'][$k] ?? $fb;

$ident = match ($role) {

  ROLE_MAHASISWA => ['NIM', $prof['nim'] ?? '-'],

  ROLE_DPL => ['NIDN', $prof['nidn'] ?? '-'],

  ROLE_PAMONG => ['NIP', $prof['nip'] ?? '-'],

  ROLE_MENTOR => ['NIP', $prof['nip'] ?? '-'],

  ROLE_MITRA => ['NPSN', $prof['npsn'] ?? '-'],

  default => ['Role', 'Administrator Sistem']

};



$hasApiToken = !empty($_SESSION['api_token']);





// ══════════════════════════════════════════════════════════════════════════════

//  RENDER A — MAHASISWA: Read-Only Academic Profile

// ══════════════════════════════════════════════════════════════════════════════

if ($role === ROLE_MAHASISWA):



  page_start(['title' => 'Profil Akademik', 'active' => 'profil.php', 'desc' => 'Profil akademik Anda bersumber langsung dari Portal Kampus UIN Siber Syekh Nurjati Cirebon.']);



  $mhsNama = $u['nama'] ?? '-';

  $mhsUsername = $u['username'] ?? '-';

  $mhsEmail = $u['email'] ?? '-';

  $mhsNim = $prof['nim'] ?? '-';

  $mhsFakultas = $prof['fakultas'] ?? '-';

  $mhsProdi = $prof['program_studi'] ?? '-';

  $mhsTahun = $prof['tahun_masuk'] ?? '-';

  $mhsStatus = $prof['status_akademik'] ?? 'AKTIF';

  $mhsStatusUkt = $prof['status_ukt'] ?? null;

  $mhsNoHp = $prof['no_hp'] ?? '-';

  $mhsAlamat = $prof['alamat'] ?? '-';



  // Foto: tampilkan hanya jika tersimpan sebagai URL valid (bukan nama file saja)

  $fotoDb = $u['foto'] ?? null;

  $fotoIsUrl = $fotoDb && filter_var($fotoDb, FILTER_VALIDATE_URL);



  $statusOk = in_array(strtolower($mhsStatus), ['aktif', 'active'], true);

  ?>



  <?php /* ════ BAGIAN ATAS — Banner Status Integrasi Portal ════ */ ?>

  <div style="margin-bottom:20px;border-radius:12px;padding:16px 20px;

  background:<?= $hasApiToken ? 'linear-gradient(135deg,#e8f8f0 0%,#d4edda 100%)' : 'var(--gold-light)' ?>;

  border:1px solid <?= $hasApiToken ? 'var(--ok-border)' : 'rgba(210,162,59,.4)' ?>;

  display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">

    <div style="display:flex;gap:12px;align-items:flex-start">

      <span style="color:<?= $hasApiToken ? 'var(--ok)' : 'var(--gold-d)' ?>;flex-shrink:0;margin-top:1px">

        <?= icon($hasApiToken ? 'check-circle' : 'alert', 20) ?>

      </span>

      <div>

        <strong
          style="font-size:13.5px;color:<?= $hasApiToken ? 'var(--ok-d)' : 'var(--gold-d)' ?>;display:block;margin-bottom:3px">

          <?= $hasApiToken

            ? 'Akun Terintegrasi — Bridge API v2 Portal Akademik'

            : 'Akun Terdaftar di Sistem SICAGUR+ FITK' ?>

        </strong>

        <span style="font-size:12px;color:<?= $hasApiToken ? 'var(--ok)' : '#8a7030' ?>;line-height:1.5">

          <?= $hasApiToken

            ? 'Data identitas akademik Anda diselaraskan langsung dari server Portal UIN Siber Syekh Nurjati Cirebon. Profil ini bersifat <em>read-only</em> dan hanya dapat diperbarui melalui sinkronisasi portal.'

            : 'Masuk melalui akun portal kampus untuk mengaktifkan sinkronisasi data profil akademik secara otomatis.' ?>

        </span>

      </div>

    </div>

    <?php if ($hasApiToken): ?>

      <form method="post" style="margin:0;flex-shrink:0">

        <?= csrf_field() ?>

        <input type="hidden" name="action" value="sync_portal">

        <button class="btn btn-outline btn-sm" type="submit" style="white-space:nowrap">

          <?= icon('refresh', 14) ?> Sinkronkan Data Portal

        </button>

      </form>

    <?php endif; ?>

  </div>



  <?php /* ════ BAGIAN TENGAH — Kartu Profil Utama ════ */ ?>

  <div class="card" style="margin-bottom:20px;padding:28px 24px">

    <div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap">



      <?php /* Avatar / Foto profil */ ?>

      <div style="flex-shrink:0">

        <?php if ($fotoIsUrl): ?>

          <span class="avatar"
            style="width:88px;height:88px;padding:0;overflow:hidden;display:inline-grid;place-items:center;border:3px solid var(--primary-light);box-shadow:0 2px 14px rgba(11,93,68,.18)">

            <img src="<?= e($fotoDb) ?>" alt="<?= e($mhsNama) ?>"
              style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block"
              onerror="this.parentElement.innerHTML='<span style=\\'font-size:28px;font-weight:700;color:var(--primary)\\'><?= e(initials($mhsNama)) ?></span>'">

          </span>

        <?php else: ?>

          <span class="avatar"
            style="width:88px;height:88px;font-size:28px;font-weight:700;border:3px solid var(--primary-light);box-shadow:0 2px 14px rgba(11,93,68,.18)">

            <?= e(initials($mhsNama)) ?>

          </span>

        <?php endif; ?>

      </div>



      <?php /* Identitas utama */ ?>

      <div style="flex:1;min-width:200px">

        <h2 style="font-size:20px;font-weight:700;color:var(--text);margin:0 0 6px"><?= e($mhsNama) ?></h2>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:10px">

          <span
            style="display:inline-flex;align-items:center;gap:5px;background:var(--primary-tint);color:var(--primary);font-size:12px;font-weight:600;padding:3px 10px;border-radius:20px;border:1px solid var(--primary-glow)">

            <?= icon('grad', 13) ?> NIM <?= e($mhsNim) ?>

          </span>

          <span class="badge badge-<?= $statusOk ? 'ok' : 'muted' ?>">

            <?= e($mhsStatus) ?>

          </span>

        </div>

        <div style="font-size:13px;color:var(--muted);display:flex;flex-direction:column;gap:4px">

          <span style="display:flex;align-items:center;gap:5px"><?= icon('building', 14) ?>

            <?= e($mhsProdi ?: 'Program studi belum tersedia') ?></span>

          <span style="display:flex;align-items:center;gap:5px"><?= icon('school', 14) ?> Fakultas Ilmu Tarbiyah dan

            Keguruan — FITK</span>

        </div>

      </div>



      <?php /* Label read-only */ ?>

      <div style="flex-shrink:0;text-align:right">

        <span
          style="display:inline-flex;align-items:center;gap:5px;background:var(--gold-tint);color:var(--gold-d);font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;border:1px solid rgba(210,162,59,.3)">

          <?= icon('lock', 12) ?> Read-Only

        </span>

        <div style="font-size:11px;color:var(--muted-2);margin-top:4px">Portal Akademik</div>

      </div>



    </div>

  </div>



  <?php /* ════ BAGIAN BAWAH — Dua Card Detail ════ */ ?>

  <div class="grid g2">



    <?php /* Card 1: Informasi Akademik */ ?>

    <div class="card" style="align-self:start">

      <?= card_head('Informasi Akademik', 'Data dari Portal Kampus — tidak dapat diedit', 'book') ?>

      <dl class="kv">

        <dt>Username Portal</dt>

        <dd><?= e($mhsUsername) ?></dd>



        <dt>NIM</dt>

        <dd><?= e($mhsNim) ?></dd>



        <dt>Fakultas</dt>

        <dd><?= e($mhsFakultas !== '-' ? $mhsFakultas : (fakultas_dari_prodi($mhsProdi) ?: '-')) ?></dd>



        <dt>Program Studi</dt>

        <dd><?= e($mhsProdi ?: '-') ?></dd>



        <dt>Tahun Masuk</dt>

        <dd><?= e($mhsTahun ?: '-') ?></dd>



        <dt>Status Akademik</dt>

        <dd>

          <span class="badge badge-<?= $statusOk ? 'ok' : 'muted' ?>"><?= e($mhsStatus) ?></span>

        </dd>



        <?php if ($mhsStatusUkt): ?>

          <dt>Status UKT</dt>

          <dd>

            <?= badge($mhsStatusUkt) ?>

            <small style="display:block;color:var(--muted);font-size:11px;margin-top:2px">Verifikasi Administrasi

              FITK</small>

          </dd>

        <?php endif; ?>

      </dl>



      <div
        style="margin-top:16px;padding:10px 14px;border-radius:8px;background:var(--primary-subtle);border:1px solid var(--primary-light);font-size:12px;color:var(--ok-d);display:flex;gap:8px;align-items:flex-start;line-height:1.5">

        <?= icon('info', 14) ?>

        <span>Data akademik dikelola terpusat oleh Bagian Akademik UIN Siber Syekh Nurjati Cirebon. Untuk perubahan data,

          hubungi bagian akademik kampus Anda.</span>

      </div>

    </div>



    <?php /* Card 2: Informasi Kontak */ ?>

    <div class="card" style="align-self:start">

      <?= card_head('Informasi Kontak', 'Disinkronkan dari Portal Kampus', 'user') ?>

      <dl class="kv">

        <dt>Email</dt>

        <dd style="word-break:break-all"><?= e($mhsEmail ?: '-') ?></dd>



        <dt>Nomor HP</dt>

        <dd><?= e($mhsNoHp ?: '-') ?></dd>



        <dt>Alamat</dt>

        <dd style="line-height:1.6;white-space:pre-line"><?= e($mhsAlamat ?: '-') ?></dd>

      </dl>



      <div
        style="margin-top:16px;padding:10px 14px;border-radius:8px;background:var(--gold-light);border:1px solid rgba(210,162,59,.3);font-size:12px;color:#8a7030;display:flex;gap:8px;align-items:flex-start;line-height:1.5">

        <?= icon('alert', 14) ?>

        <span>Informasi kontak diambil dari data portal kampus. Jika nomor HP atau alamat berubah, perbarui melalui Portal

          Akademik kemudian klik <strong>Sinkronkan Data Portal</strong>.</span>

      </div>



      <?php if ($hasApiToken): ?>

        <form method="post" style="margin-top:14px">

          <?= csrf_field() ?>

          <input type="hidden" name="action" value="sync_portal">

          <button class="btn btn-outline btn-sm" type="submit" style="width:100%;justify-content:center;gap:6px">

            <?= icon('refresh', 14) ?> Sinkronkan Ulang Data dari Portal

          </button>

        </form>

      <?php endif; ?>

    </div>



  </div>



  <?php

  old_clear();

  page_end();





  // ══════════════════════════════════════════════════════════════════════════════

  //  RENDER B — ROLE LAIN: Profil Editable (DPL, Pamong, Mentor, Mitra, Admin)

  // ══════════════════════════════════════════════════════════════════════════════

else:



  page_start([

    'title' => 'Profil',

    'active' => 'profil.php',

    'desc' => $role === ROLE_DPL

      ? 'Informasi identitas dosen yang terintegrasi dengan Portal Akademik UINSSC.'

      : 'Kelola foto profil, data diri, dan keamanan akun Anda.'

  ]);

  ?>



  <?php if ($role === ROLE_DPL): ?>

    <div class="card"
      style="margin-bottom:18px;border-left:4px solid var(--primary);background:linear-gradient(to right,rgba(59,130,246,.06),transparent)">

      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">

        <div style="display:flex;gap:12px;align-items:center">

          <?= icon($hasApiToken ? 'check-circle' : 'info', 22) ?>

          <div>

            <strong style="font-size:14px;display:block">

              <?= $hasApiToken ? 'Akun Terintegrasi Bridge API v2 Portal Kampus' : 'Akun Terdaftar di Sistem SICAGUR+ FITK' ?>

            </strong>

            <span style="font-size:12.5px;color:var(--muted)">

              <?= $hasApiToken

                ? 'Data identitas akademik diselaraskan langsung dengan server portal UIN Siber Syekh Nurjati Cirebon.'

                : 'Masuk melalui portal kampus untuk menyinkronkan data profil akademik secara otomatis.' ?>

            </span>

          </div>

        </div>

        <?php if ($hasApiToken): ?>

          <form method="post" style="margin:0">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="sync_portal">

            <button class="btn btn-outline btn-sm" type="submit">

              <?= icon('refresh', 14) ?> Sinkronkan Data Portal

            </button>

          </form>

        <?php endif; ?>

      </div>

    </div>

  <?php endif; ?>



  <?php if ($role === ROLE_DPL): ?>



    <div class="card" style="margin-bottom:18px">

      <div style="display:flex;align-items:center;gap:22px;flex-wrap:wrap">

        <?= user_avatar_html($u + ['id' => $user['id'], 'foto' => null], 96) ?>



        <div style="flex:1;min-width:220px">

          <div class="hint" style="margin-bottom:6px">PROFIL DOSEN PEMBIMBING LAPANGAN</div>



          <h2 style="margin:0 0 8px">

            <?= e($u['nama']) ?>

          </h2>



          <div style="color:var(--muted);margin-bottom:12px">

            NIP: <?= e($prof['nip'] ?: '-') ?>

          </div>



          <span class="badge badge-success">

            <?= e($prof['status_kepegawaian'] ?: 'Status belum tersedia') ?>

          </span>

        </div>

      </div>



      <p class="hint" style="margin-top:16px">

        Identitas dosen mengikuti data Portal Akademik UINSSC dan tidak dapat diubah melalui SICAGUR+ FITK.

      </p>

    </div>



    <div class="grid g2">



      <div class="card">

        <?= card_head('Informasi Akademik dan Kepegawaian', 'Data identitas resmi dosen', 'user') ?>



        <dl class="kv">

          <dt>Username</dt>

          <dd><?= e($u['username'] ?: '-') ?></dd>



          <dt>NIP</dt>

          <dd><?= e($prof['nip'] ?: '-') ?></dd>



          <dt>NIDN</dt>

          <dd><?= e($prof['nidn'] ?: '-') ?></dd>



          <dt>Fakultas</dt>

          <dd><?= e($prof['fakultas'] ?: '-') ?></dd>



          <dt>Program Studi</dt>

          <dd><?= e($prof['program_studi'] ?: '-') ?></dd>



          <dt>Status Dosen</dt>

          <dd><?= e($prof['status_kepegawaian'] ?: '-') ?></dd>



          <dt>Status Penugasan</dt>

          <dd><span class="badge badge-primary">DPL FITK Aktif</span></dd>

        </dl>

      </div>



      <div class="card">

        <?= card_head('Informasi Kontak', 'Data kontak sesuai profil akademik', 'user') ?>



        <dl class="kv">

          <dt>Email</dt>

          <dd><?= e($prof['email_kampus'] ?: ($u['email'] ?: '-')) ?></dd>



          <dt>Nomor HP</dt>

          <dd><?= e($prof['no_hp'] ?: '-') ?></dd>



          <dt>Alamat</dt>

          <dd><?= e($prof['alamat'] ?: '-') ?></dd>

        </dl>



        <div class="alert alert-info" style="margin-top:18px">

          Untuk memperbarui data akademik dan password, silakan gunakan layanan resmi Portal Akademik kampus.

        </div>

      </div>



    </div>



  <?php else: ?>

    <?php if (in_array($role, [ROLE_PAMONG, ROLE_MENTOR, ROLE_MITRA], true)): ?>
      <?php $pamongMode = $_GET['mode'] ?? 'view'; ?>
      <?php $profilJenis = match ($role) {
        ROLE_PAMONG => 'Guru Pamong',
        ROLE_MENTOR => 'Mentor Pimpinan FITK',
        ROLE_MITRA => 'Mitra Sekolah',
      }; ?>
      <?php if (!in_array($pamongMode, ['view', 'edit', 'password', 'photo'], true))
        $pamongMode = 'view'; ?>
      <?php if ($mitraWajibGantiPassword)
        $pamongMode = 'password'; ?>
      <style>
        .pamong-page {
          display: grid;
          gap: 18px
        }

        .pamong-hero {
          display: flex;
          align-items: center;
          gap: 22px;
          flex-wrap: wrap
        }

        .pamong-hero-main {
          flex: 1;
          min-width: 220px
        }

        .pamong-hero h2 {
          font-size: 21px;
          margin: 5px 0 8px
        }

        .pamong-action-row {
          display: flex;
          align-items: center;
          gap: 9px;
          flex-wrap: wrap
        }

        .pamong-section-head {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 12px;
          flex-wrap: wrap;
          margin-bottom: 14px
        }

        .pamong-section-head h3 {
          font-size: 15px;
          margin: 0
        }

        .pamong-form-grid {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 15px 18px
        }

        .pamong-form-grid .field {
          margin: 0;
          min-width: 0
        }

        .pamong-form-grid .pamong-full {
          grid-column: 1/-1
        }

        .pamong-form-grid .form-actions {
          grid-column: 1/-1;
          display: flex;
          gap: 10px;
          flex-wrap: wrap;
          margin-top: 5px
        }

        .pamong-password-fields {
          display: grid;
          gap: 14px;
          max-width: 570px
        }

        .pamong-password-fields .field {
          margin: 0
        }

        .pamong-photo-preview {
          display: flex;
          gap: 18px;
          align-items: center;
          flex-wrap: wrap;
          margin-bottom: 20px
        }

        .pamong-profile-grid {
          align-items: stretch
        }

        .pamong-profile-grid .card {
          height: 100%
        }

        .pamong-page .kv dd {
          overflow-wrap: anywhere
        }

        @media(max-width:720px) {
          .pamong-form-grid {
            grid-template-columns: 1fr
          }

          .pamong-form-grid .pamong-full,
          .pamong-form-grid .form-actions {
            grid-column: 1
          }
        }
      </style>
      <div class="pamong-page">
        <?php if ($mitraWajibGantiPassword): ?>
          <div class="card" style="border-left:4px solid var(--gold);padding:18px 20px">
            <strong>Aktivasi Akun Mitra Sekolah</strong>
            <p class="hint" style="margin:7px 0 0">Akun sekolah menggunakan password sementara. Untuk keamanan data mahasiswa,
              buat password baru sebelum mengakses fitur lainnya.</p>
          </div>
        <?php endif; ?>
        <?php if ($pamongMode === 'view'): ?>
          <div class="card">
            <div class="pamong-hero">
              <?= user_avatar_html($u + ['id' => $user['id']], 96) ?>
              <div class="pamong-hero-main">
                <div class="hint">PROFIL <?= e(strtoupper($profilJenis)) ?></div>
                <h2><?= e($u['nama'] ?? '-') ?></h2>
                <div style="color:var(--muted);font-size:13px;margin-bottom:10px">
                  <?= e($ident[0]) ?>: <?= e($ident[1] ?: '-') ?> · <?= e($u['username'] ?? '-') ?>
                </div>
                <span class="badge badge-primary"><?= e($profilJenis) ?></span>
              </div>
              <div class="pamong-action-row">
                <a class="btn btn-primary btn-sm" href="profil.php?mode=edit"><?= icon('edit', 15) ?> Edit Profil</a>
                <a class="btn btn-outline btn-sm" href="profil.php?mode=photo"><?= icon('image', 15) ?> Ubah Foto</a>
              </div>
            </div>
          </div>

          <div class="grid g2 pamong-profile-grid">
            <div class="card">
              <?= card_head('Informasi Identitas', 'Data akun dan penugasan ' . $profilJenis, 'user') ?>
              <dl class="kv">
                <dt>Username</dt>
                <dd><?= e($u['username'] ?? '-') ?></dd>
                <dt><?= e($ident[0]) ?></dt>
                <dd><?= e($ident[1] ?: '-') ?></dd>
                <dt>Nama Lengkap</dt>
                <dd><?= e($u['nama'] ?? '-') ?></dd>
                <?php if ($role === ROLE_MITRA): ?>
                  <dt>Nama Sekolah / Instansi</dt>
                  <dd><?= e($prof['nama_lokasi'] ?? $prof['nama_instansi'] ?? $u['nama'] ?? '-') ?></dd>
                  <dt>Wilayah</dt>
                  <dd><?= e($prof['wilayah'] ?? '-') ?></dd>
                  <dt>Alamat Sekolah</dt>
                  <dd style="white-space:pre-line"><?= e($prof['alamat'] ?? '-') ?></dd>
                <?php else: ?>
                  <dt>Jabatan</dt>
                  <dd><?= e($prof['jabatan'] ?? '-') ?></dd>
                <?php endif; ?>
              </dl>
            </div>
            <div class="card">
              <?= card_head('Informasi Kontak', 'Data kontak ' . $profilJenis, 'user') ?>
              <dl class="kv">
                <dt>Email</dt>
                <dd><?= e($u['email'] ?? '-') ?></dd>
                <?php if ($role !== ROLE_MITRA): ?>
                  <dt>No. HP / WhatsApp</dt>
                  <dd><?= e($prof['no_hp'] ?? '-') ?></dd>
                <?php endif; ?>
                <?php if ($role !== ROLE_MITRA): ?>
                  <dt>Alamat</dt>
                  <dd style="white-space:pre-line"><?= e($prof['alamat'] ?? '-') ?></dd>
                <?php endif; ?>
              </dl>
            </div>
          </div>

          <div class="card">
            <div class="pamong-section-head">
              <div>
                <h3>Keamanan Akun</h3>
                <div class="hint" style="margin-top:5px">Password digunakan untuk masuk ke akun <?= e($profilJenis) ?>.</div>
              </div>
              <a class="btn btn-outline btn-sm" href="profil.php?mode=password"><?= icon('lock', 15) ?> Ubah Password</a>
            </div>
          </div>

        <?php elseif ($pamongMode === 'edit'): ?>
          <div class="card">
            <div class="pamong-section-head">
              <div>
                <h3>Edit Profil <?= e($profilJenis) ?></h3>
                <div class="hint" style="margin-top:5px">
                  <?= $role === ROLE_MITRA ? 'Perbarui nama akun dan email. Identitas sekolah dikelola Administrator.' : 'Perbarui data pribadi dan informasi kontak.' ?>
                </div>
              </div>
              <a href="profil.php" class="btn btn-outline btn-sm"><?= icon('arrow-left', 14) ?> Kembali ke Profil</a>
            </div>
            <form method="post" action="profil.php?mode=edit">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="data">
              <div class="pamong-form-grid">
                <div class="field">
                  <label for="pamong_nama">Nama Lengkap *</label>
                  <input class="input" id="pamong_nama" name="nama" maxlength="100" value="<?= e($v('nama', $u['nama'])) ?>"
                    required>
                  <?= field_err($errA, 'nama') ?>
                </div>
                <div class="field">
                  <label for="pamong_email">Email *</label>
                  <input class="input" id="pamong_email" type="email" name="email" maxlength="100"
                    value="<?= e($v('email', $u['email'])) ?>" required>
                  <?= field_err($errA, 'email') ?>
                </div>
                <?php foreach ($editable as $f => [$lb]): ?>
                  <div class="field <?= $f === 'alamat' ? 'pamong-full' : '' ?>">
                    <label for="pamong_<?= e($f) ?>"><?= e($lb) ?></label>
                    <?php if ($f === 'alamat'): ?>
                      <textarea class="textarea" id="pamong_alamat" name="alamat"
                        rows="3"><?= e($v($f, $prof[$f] ?? '')) ?></textarea>
                    <?php else: ?>
                      <input class="input" id="pamong_<?= e($f) ?>" name="<?= e($f) ?>" value="<?= e($v($f, $prof[$f] ?? '')) ?>">
                    <?php endif; ?>
                    <?= field_err($errA, $f) ?>
                  </div>
                <?php endforeach; ?>
                <div class="form-actions">
                  <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Perubahan</button>
                  <a class="btn btn-outline" href="profil.php">Batal</a>
                </div>
              </div>
            </form>
          </div>

        <?php elseif ($pamongMode === 'password'): ?>
          <div class="card">
            <div class="pamong-section-head">
              <div>
                <h3>Ubah Password</h3>
                <div class="hint" style="margin-top:5px">Masukkan password lama dan password baru minimal 8 karakter.</div>
              </div>
              <?php if (!$mitraWajibGantiPassword): ?>
                <a href="profil.php" class="btn btn-outline btn-sm"><?= icon('arrow-left', 14) ?> Kembali ke Profil</a>
              <?php endif; ?>
            </div>
            <form method="post" action="profil.php?mode=password" autocomplete="off" class="pamong-password-fields">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="password">
              <div class="field">
                <label for="pamong_pass_lama">Password Lama *</label>
                <input class="input" type="password" id="pamong_pass_lama" name="password_lama" autocomplete="current-password"
                  required>
                <?= field_err($errB, 'password_lama') ?>
              </div>
              <div class="field">
                <label for="pamong_pass_baru">Password Baru *</label>
                <input class="input" type="password" id="pamong_pass_baru" name="password_baru" autocomplete="new-password"
                  minlength="8" required>
                <?= field_err($errB, 'password_baru') ?>
              </div>
              <div class="field">
                <label for="pamong_pass_konfirmasi">Konfirmasi Password Baru *</label>
                <input class="input" type="password" id="pamong_pass_konfirmasi" name="password_konfirmasi"
                  autocomplete="new-password" minlength="8" required>
                <?= field_err($errB, 'password_konfirmasi') ?>
              </div>
              <div class="pamong-action-row">
                <button class="btn btn-primary" type="submit"><?= icon('lock', 16) ?> Simpan Password Baru</button>
                <?php if (!$mitraWajibGantiPassword): ?>
                  <a class="btn btn-outline" href="profil.php">Batal</a>
                <?php endif; ?>
              </div>
            </form>
          </div>

        <?php elseif ($pamongMode === 'photo'): ?>
          <div class="card">
            <div class="pamong-section-head">
              <div>
                <h3>Ubah Foto Profil</h3>
                <div class="hint" style="margin-top:5px">Unggah foto terbaru untuk akun <?= e($profilJenis) ?>.</div>
              </div>
              <a href="profil.php" class="btn btn-outline btn-sm"><?= icon('arrow-left', 14) ?> Kembali ke Profil</a>
            </div>
            <div class="pamong-photo-preview">
              <?= user_avatar_html($u + ['id' => $user['id']], 100) ?>
              <div>
                <strong><?= e($u['nama'] ?? '-') ?></strong>
                <div class="hint" style="margin-top:5px">
                  <?= !empty($u['foto']) ? 'Foto profil saat ini' : 'Belum ada foto profil' ?>
                </div>
                <?php if (!empty($u['foto'])): ?>
                  <form method="post" action="profil.php?mode=photo" data-confirm="Hapus foto profil dan gunakan avatar inisial?"
                    style="margin-top:10px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="hapus_foto">
                    <button class="btn btn-outline btn-sm" type="submit"><?= icon('trash', 14) ?> Hapus Foto</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
            <form method="post" action="profil.php?mode=photo" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="foto">
              <div class="field" style="margin-bottom:15px">
                <label for="pamong_foto">Pilih Foto Baru</label>
                <input id="pamong_foto" type="file" name="foto" accept=".jpg,.jpeg,.png" required
                  style="font-size:13px;width:100%">
                <span class="hint"><?= e(FOTO_PROFIL_RULE['hint']) ?></span>
              </div>
              <div class="pamong-action-row">
                <button class="btn btn-primary" type="submit"><?= icon('upload', 15) ?> Simpan Foto</button>
                <a class="btn btn-outline" href="profil.php">Batal</a>
              </div>
            </form>
          </div>
        <?php endif; ?>
      </div>

    <?php else: ?>
      <style>
        .profile-pamong-grid {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 20px;
          align-items: start;
        }

        .profile-pamong-grid>.profile-pamong-left {
          display: contents;
        }

        .profile-pamong-grid .profile-pamong-photo {
          order: 1;
          margin-bottom: 0 !important;
        }

        .profile-pamong-grid .profile-pamong-password {
          order: 2;
        }

        .profile-pamong-grid .profile-pamong-data {
          order: 3;
          grid-column: 1/-1;
        }

        .profile-pamong-grid .profile-pamong-data form {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 16px 20px;
        }

        .profile-pamong-grid .profile-pamong-data form>.form-actions {
          grid-column: 1/-1;
        }

        .profile-pamong-grid .profile-pamong-data form>input[type="hidden"] {
          display: none;
        }

        @media(max-width:800px) {
          .profile-pamong-grid {
            grid-template-columns: 1fr;
          }

          .profile-pamong-grid .profile-pamong-data {
            grid-column: auto;
          }

          .profile-pamong-grid .profile-pamong-data form {
            grid-template-columns: 1fr;
          }
        }
      </style>
      <div class="grid g2 <?= $role === ROLE_PAMONG ? 'profile-pamong-grid' : '' ?>">

        <!-- Kolom Kiri: Foto Profil & Data Diri -->
        <div class="profile-pamong-left">

          <!-- Kartu Foto Profil -->

          <div class="card profile-pamong-photo" style="margin-bottom:18px">

            <?= card_head(

              'Foto Profil',

              $role === ROLE_PAMONG

              ? 'Kelola foto profil akun Guru Pamong'

              : 'Identitas resmi akun portal akademik',

              'image'

            ) ?>

            <div style="display:flex;align-items:center;gap:20px;margin-bottom:18px;flex-wrap:wrap">

              <div>

                <?= user_avatar_html($u + ['id' => $user['id']], 90) ?>

              </div>

              <div style="flex:1;min-width:200px">

                <strong style="display:block;font-size:14px;margin-bottom:4px"><?= e($u['nama']) ?></strong>

                <span style="display:block;font-size:12px;color:var(--muted);margin-bottom:8px">

                  <?= $u['foto'] ? 'Foto profil kustom terpasang' : 'Menggunakan avatar inisial default' ?>

                </span>

                <?php if (!empty($u['foto'])): ?>

                  <form method="post" data-confirm="Hapus foto profil dan gunakan avatar inisial?">

                    <?= csrf_field() ?>

                    <input type="hidden" name="action" value="hapus_foto">

                    <button class="btn btn-outline btn-sm" type="submit"><?= icon('trash', 14) ?> Hapus Foto</button>

                  </form>

                <?php endif; ?>

              </div>

            </div>



            <form method="post" enctype="multipart/form-data">

              <?= csrf_field() ?>

              <input type="hidden" name="action" value="foto">

              <div class="field" style="margin-bottom:12px">

                <label>Pilih File Foto Baru</label>

                <input type="file" name="foto" accept=".jpg,.jpeg,.png" required style="font-size:12.5px;width:100%">

                <span class="hint"><?= e(FOTO_PROFIL_RULE['hint']) ?>. Foto disimpan lokal secara aman.</span>

              </div>

              <div class="form-actions">

                <button class="btn btn-primary btn-sm" type="submit"><?= icon('upload', 14) ?> Simpan Foto Profil</button>

              </div>

            </form>

          </div>



          <!-- Kartu Data Diri -->

          <div class="card profile-pamong-data">

            <?= card_head('Data diri', 'Username dan identitas akademik dikelola Administrator', 'user') ?>

            <dl class="kv" style="margin-bottom:16px">

              <dt>Username</dt>

              <dd><?= e($u['username']) ?></dd>

              <dt><?= e($ident[0]) ?></dt>

              <dd><?= e($ident[1]) ?></dd>

              <?php if ($prof && !empty($prof['program_studi'])): ?>

                <dt>Fakultas</dt>

                <dd><?= e($prof['fakultas'] ?: (fakultas_dari_prodi($prof['program_studi']) ?: '-')) ?></dd>

                <dt>Program studi</dt>

                <dd><?= e($prof['program_studi'] ?: '-') ?></dd>

              <?php endif; ?>

              <?php if ($prof && isset($prof['nama_instansi'])): ?>

                <dt>Instansi</dt>

                <dd><?= e($prof['nama_instansi'] ?: '-') ?></dd>

              <?php endif; ?>



              <?php if ($role === ROLE_DPL && $prof): ?>

                <?php if (!empty($prof['nip'])): ?>

                  <dt>NIP</dt>

                  <dd><?= e($prof['nip']) ?></dd>

                <?php endif; ?>

                <dt>Status Dosen</dt>

                <dd><?= e($prof['status_kepegawaian'] ?: 'Dosen Tetap') ?></dd>

                <dt>Status Penugasan</dt>

                <dd><span class="badge badge-primary">DPL FITK Aktif</span></dd>



              <?php elseif ($role === ROLE_MENTOR): ?>

                <dt>Jabatan</dt>

                <dd><?= e($prof['jabatan'] ?? '-') ?></dd>



              <?php elseif ($role === ROLE_MITRA): ?>

                <dt>Sekolah</dt>

                <dd><?= e($prof['nama_lokasi'] ?? 'Belum ditautkan') ?></dd>

                <dt>Wilayah</dt>

                <dd><?= e($prof['wilayah'] ?? '-') ?></dd>

                <dt>Alamat Sekolah</dt>

                <dd><?= e($prof['alamat'] ?? '-') ?></dd>



              <?php endif; ?>

            </dl>



            <form method="post">

              <?= csrf_field() ?>

              <input type="hidden" name="action" value="data">

              <div class="field">

                <label>Nama lengkap *</label>

                <input class="input" name="nama" maxlength="100" value="<?= e($v('nama', $u['nama'])) ?>">

                <?= field_err($errA, 'nama') ?>

              </div>

              <div class="field">

                <label>Email *</label>

                <input class="input" type="email" name="email" maxlength="100" value="<?= e($v('email', $u['email'])) ?>">

                <?= field_err($errA, 'email') ?>

              </div>

              <?php foreach ($editable as $f => [$lb]): ?>

                <div class="field">

                  <label><?= e($lb) ?></label>

                  <?php if ($f === 'alamat'): ?>

                    <textarea class="textarea" style="min-height:70px" name="alamat"><?= e($v($f, $prof[$f] ?? '')) ?></textarea>

                  <?php else: ?>

                    <input class="input" name="<?= e($f) ?>" value="<?= e($v($f, $prof[$f] ?? '')) ?>">

                  <?php endif; ?>

                  <?= field_err($errA, $f) ?>

                </div>

              <?php endforeach; ?>

              <div class="form-actions">

                <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Simpan Profil</button>

              </div>

            </form>

          </div>

        </div>



        <!-- Kolom Kanan: Ganti Password -->

        <div class="card profile-pamong-password" style="align-self:start">

          <?= card_head('Ganti password', 'Gunakan minimal 8 karakter', 'lock') ?>

          <form method="post" autocomplete="off">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="password">

            <div class="field">

              <label>Password lama *</label>

              <input class="input" type="password" name="password_lama" autocomplete="current-password">

              <?= field_err($errB, 'password_lama') ?>

            </div>

            <div class="field">

              <label>Password baru *</label>

              <input class="input" type="password" name="password_baru" autocomplete="new-password">

              <?= field_err($errB, 'password_baru') ?>

            </div>

            <div class="field">

              <label>Konfirmasi password baru *</label>

              <input class="input" type="password" name="password_konfirmasi" autocomplete="new-password">

              <?= field_err($errB, 'password_konfirmasi') ?>

            </div>

            <div class="form-actions">

              <button class="btn btn-primary" type="submit"><?= icon('lock', 16) ?> Ganti Password</button>

            </div>

          </form>

        </div>

      </div>



    <?php endif; ?>

  <?php endif; ?>

<?php endif; ?>



<?php

old_clear();

page_end();