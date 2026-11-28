<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/api_client.php';

guard(ROLE_ADMIN);

$cfg = bridge_api_config();
$testResult = null;

if (is_post()) {
  csrf_check();

  if (post('action') === 'test_connection') {
    $resp = bridge_api_request('GET', '/api/v2/profil');

    $httpCode = (int) ($resp['http_code'] ?? 0);

    if (in_array($httpCode, [200, 401, 403], true)) {
      $testResult = [
        'ok' => true,
        'msg' => 'Server API merespons dengan HTTP ' . $httpCode .
          '. Konektivitas terdeteksi, tetapi autentikasi dan sinkronisasi profil belum diverifikasi.'
      ];
    } else {
      $testResult = [
        'ok' => false,
        'msg' => 'Belum berhasil memverifikasi koneksi ke endpoint profil. HTTP ' .
          $httpCode . '. ' .
          ($resp['message'] ?? 'Periksa URL dan konfigurasi API.')
      ];
    }
  }
}

$totSekolah = (int) q_val("SELECT COUNT(*) FROM lokasi");
$totMhs = (int) q_val("SELECT COUNT(*) FROM mahasiswa");
$totDpl = (int) q_val("SELECT COUNT(*) FROM dpl");

page_start([
  'title' => 'Sinkronisasi API',
  'active' => 'sinkronisasi.php',
  'desc' => 'Monitoring konfigurasi Bridge API v2 Portal Akademik UINSSC.'
]);
?>

<div class="card" style="margin-bottom:20px">
  <?= card_head(
    'Integrasi Bridge API v2',
    'Status konfigurasi dan konektivitas Portal Akademik',
    'refresh'
  ) ?>

  <dl class="kv">
    <dt>Alamat API</dt>
    <dd><?= e($cfg['base_url'] ?? '-') ?></dd>

    <dt>Versi Integrasi</dt>
    <dd>Bridge API v2</dd>

    <dt>Metode Autentikasi</dt>
    <dd>Bearer Token</dd>

    <dt>Mode Pengujian Lokal</dt>
    <dd>
      <?= !empty($cfg['mock_mode'])
        ? 'Aktif (Mock)'
        : 'Nonaktif (API Aktual)' ?>
    </dd>

    <dt>Status Konfigurasi</dt>
    <dd>
      <span class="badge badge-info">
        Konfigurasi tersedia
      </span>
    </dd>
  </dl>

  <div class="alert alert-info" style="margin-top:18px">
    Konfigurasi tersedia tidak berarti koneksi dan
    autentikasi API sudah berhasil. Pengujian dilakukan
    secara terpisah melalui endpoint resmi.
  </div>

  <form method="post" style="margin-top:18px">
    <?= csrf_field() ?>

    <input type="hidden" name="action" value="test_connection">

    <button class="btn btn-primary" type="submit">
      <?= icon('refresh', 16) ?>
      Uji Konektivitas API
    </button>
  </form>

  <?php if ($testResult): ?>
    <div class="alert <?= $testResult['ok'] ? 'alert-success' : 'alert-warning' ?>" style="margin-top:18px">
      <?= e($testResult['msg']) ?>
    </div>
  <?php endif; ?>
</div>

<div class="stats s4" style="margin-bottom:20px">
  <?= stat_card(
    'Mahasiswa Tercatat',
    (string) $totMhs,
    'Tersimpan di database SICAGUR+ FITK',
    'users',
    'green'
  ) ?>

  <?= stat_card(
    'DPL Tercatat',
    (string) $totDpl,
    'Tersimpan di database SICAGUR+ FITK',
    'user',
    'blue'
  ) ?>

  <?= stat_card(
    'Sekolah Mitra',
    (string) $totSekolah,
    'Dikelola Administrator',
    'pin',
    'gold'
  ) ?>
</div>

<div class="card" style="margin-bottom:20px">
  <?= card_head(
    'Endpoint Bridge API v2',
    'Daftar endpoint berdasarkan dokumentasi integrasi',
    'link'
  ) ?>

  <div class="tbl-wrap">
    <table class="tbl">
      <thead>
        <tr>
          <th>Fungsi</th>
          <th>Metode</th>
          <th>Endpoint</th>
        </tr>
      </thead>

      <tbody>
        <tr>
          <td>Login Portal</td>
          <td>POST</td>
          <td><code>/api/v2/portal/login</code></td>
        </tr>

        <tr>
          <td>Profil Akademik</td>
          <td>GET</td>
          <td><code>/api/v2/profil</code></td>
        </tr>

        <tr>
          <td>Informasi Pengguna</td>
          <td>GET</td>
          <td><code>/api/v2/whoami</code></td>
        </tr>

        <tr>
          <td>Validasi Token</td>
          <td>GET</td>
          <td><code>/api/v2/cek-token</code></td>
        </tr>

        <tr>
          <td>Logout Portal</td>
          <td>POST</td>
          <td><code>/api/v2/logout</code></td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <?= card_head(
    'Mekanisme Sinkronisasi Data',
    'Integrasi identitas Mahasiswa dan DPL',
    'database'
  ) ?>

  <div class="alert alert-info">
    Profil Mahasiswa dan DPL disinkronkan menggunakan
    token autentikasi masing-masing pengguna melalui
    endpoint GET /api/v2/profil.
  </div>

  <div style="margin-top:16px">
    <p>
      Data identitas yang berhasil diperoleh melalui
      Portal Akademik disimpan pada database lokal
      untuk mendukung kegiatan PLP.
    </p>

    <p>
      Administrator dapat memantau data yang telah
      tercatat melalui menu Data Master.
    </p>

    <p>
      Sinkronisasi seluruh mahasiswa atau dosen
      secara massal belum tersedia karena endpoint
      daftar pengguna belum tercantum dalam
      dokumentasi Bridge API v2 yang digunakan.
    </p>
  </div>

  <div class="form-actions" style="margin-top:20px">
    <a href="master.php?tab=mahasiswa" class="btn btn-outline">
      <?= icon('users', 16) ?>
      Lihat Data Mahasiswa
    </a>

    <a href="master.php?tab=dpl" class="btn btn-outline">
      <?= icon('user', 16) ?>
      Lihat Data DPL
    </a>
  </div>
</div>

<?php page_end(); ?>