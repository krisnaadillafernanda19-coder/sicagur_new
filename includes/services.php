<?php
/**
 * Logika bisnis bersama: kuota, kelengkapan berkas, status pendaftaran,
 * plotting, penilaian, rekap nilai, dan sertifikat.
 */

/* ------------------------------------------------------------------ Lokasi & kuota */
const SQL_TERISI = "(SELECT COUNT(*) FROM penempatan pt WHERE pt.lokasi_id = l.id AND pt.status <> 'Dibatalkan')";

function lokasi_status_kuota(array $l): string
{
    if (($l['status'] ?? '') !== 'Aktif')
        return 'Tidak Aktif';
    return ((int) $l['terisi'] >= (int) $l['kuota']) ? 'Penuh' : 'Tersedia';
}

/** Perbarui status penempatan berdasarkan tanggal (Belum Mulai -> Berlangsung -> Selesai) */
function sync_penempatan_status(): void
{
    static $done = false;
    if ($done)
        return;
    $done = true;
    try {
        db()->exec("UPDATE penempatan SET status='Berlangsung' WHERE status='Belum Mulai' AND tanggal_mulai <= CURDATE() AND tanggal_selesai >= CURDATE()");
        db()->exec("UPDATE penempatan SET status='Selesai' WHERE status IN ('Belum Mulai','Berlangsung') AND tanggal_selesai < CURDATE()");
    } catch (Throwable $e) {
        error_log('[SYNC_PENEMPATAN] ' . $e->getMessage());
    }
}

/* ------------------------------------------------------------------ Pendaftaran & berkas */
function pendaftaran_aktif(int $mahasiswaId): ?array
{
    return q_one("SELECT pd.*, p.nama AS periode_nama, p.tanggal_mulai AS p_mulai, p.tanggal_selesai AS p_selesai
                  FROM pendaftaran pd LEFT JOIN periode p ON p.id = pd.periode_id
                  WHERE pd.mahasiswa_id = ? AND pd.status <> 'Dibatalkan'
                  ORDER BY pd.id DESC LIMIT 1", [$mahasiswaId]);
}

/** @return array<string,array> jenis_berkas => baris berkas */
function berkas_map(int $pendaftaranId): array
{
    $m = [];
    foreach (q_all("SELECT * FROM berkas WHERE pendaftaran_id = ? ORDER BY id", [$pendaftaranId]) as $b) {
        $m[$b['jenis_berkas']] = $b;
    }
    return $m;
}

function berkas_ringkasan(int $pendaftaranId): array
{
    $map = berkas_map($pendaftaranId);
    $r = ['wajib' => count(BERKAS_WAJIB), 'diunggah' => 0, 'valid' => 0, 'perlu' => 0, 'menunggu' => 0, 'belum' => 0];
    foreach (array_keys(BERKAS_WAJIB) as $j) {
        if (!isset($map[$j])) {
            $r['belum']++;
            continue;
        }
        $r['diunggah']++;
        $s = $map[$j]['status_verifikasi'];
        if ($s === 'Valid')
            $r['valid']++;
        elseif ($s === 'Menunggu')
            $r['menunggu']++;
        else
            $r['perlu']++;
    }
    $r['perlu'] += $r['belum'];
    $r['lengkap'] = ($r['valid'] === $r['wajib']);
    return $r;
}

/** Sinkronkan status pendaftaran dari hasil verifikasi berkas */
function sync_status_pendaftaran(int $pendaftaranId): void
{
    $pd = q_one("SELECT status FROM pendaftaran WHERE id = ?", [$pendaftaranId]);
    if (!$pd || !in_array($pd['status'], ['Menunggu', 'Diproses', 'Diterima'], true))
        return;
    // jika sudah ditempatkan, status tidak diubah lagi
    if (q_val("SELECT COUNT(*) FROM penempatan WHERE pendaftaran_id = ? AND status <> 'Dibatalkan'", [$pendaftaranId]) > 0)
        return;
    $r = berkas_ringkasan($pendaftaranId);
    $new = $r['lengkap'] ? 'Diterima' : ($r['diunggah'] > 0 ? 'Diproses' : 'Menunggu');
    if ($new !== $pd['status']) {
        q("UPDATE pendaftaran SET status = ? WHERE id = ?", [$new, $pendaftaranId]);
    }
}

/* ------------------------------------------------------------------ Plotting */
/**
 * Tetapkan penempatan. Transaksi + kunci baris lokasi agar kuota tidak terlampaui.
 * @return array{ok:bool,error:?string}
 */
function plot_mahasiswa(int $pendaftaranId, int $lokasiId, ?int $dplId, ?int $pamongId, string $mulai, string $selesai, int $adminUserId): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pd = q_one("SELECT * FROM pendaftaran WHERE id = ? FOR UPDATE", [$pendaftaranId]);
        if (!$pd)
            throw new RuntimeException('Pendaftaran tidak ditemukan.');
        if (q_val("SELECT COUNT(*) FROM penempatan WHERE pendaftaran_id = ?", [$pendaftaranId]) > 0) {
            throw new RuntimeException('Mahasiswa ini sudah memiliki penempatan.');
        }
        if (!in_array($pd['status'], ['Diterima'], true))
            throw new RuntimeException('Pendaftaran belum berstatus Diterima.');
        if (!berkas_ringkasan($pendaftaranId)['lengkap'])
            throw new RuntimeException('Seluruh berkas wajib harus berstatus Valid.');

        $lok = q_one("SELECT * FROM lokasi WHERE id = ? FOR UPDATE", [$lokasiId]);
        if (!$lok || $lok['status'] !== 'Aktif')
            throw new RuntimeException('Lokasi tidak tersedia / tidak aktif.');
        $terisi = (int) q_val("SELECT COUNT(*) FROM penempatan WHERE lokasi_id = ? AND status <> 'Dibatalkan'", [$lokasiId]);
        if ($terisi >= (int) $lok['kuota'])
            throw new RuntimeException('Kuota lokasi sudah penuh.');

        if ($dplId !== null && !q_val("SELECT id FROM dpl WHERE id = ?", [$dplId]))
            throw new RuntimeException('DPL tidak valid.');
        if ($pamongId !== null && !q_val("SELECT id FROM pamong WHERE id = ?", [$pamongId]))
            throw new RuntimeException('Guru Pamong tidak valid.');

        q("INSERT INTO penempatan (pendaftaran_id, mahasiswa_id, lokasi_id, dpl_id, pamong_id, tanggal_mulai, tanggal_selesai, status)
           VALUES (?,?,?,?,?,?,?, 'Belum Mulai')",
            [$pendaftaranId, $pd['mahasiswa_id'], $lokasiId, $dplId, $pamongId, $mulai, $selesai]
        );
        q("UPDATE pendaftaran SET lokasi_id = ? WHERE id = ?", [$lokasiId, $pendaftaranId]);
        // sinkron pengajuan lokasi: pilihan yang cocok disetujui, lainnya ditolak
        q("UPDATE pengajuan_lokasi SET status = IF(lokasi_id = ?, 'Disetujui', 'Ditolak') WHERE pendaftaran_id = ? AND status = 'Diajukan'", [$lokasiId, $pendaftaranId]);
        $pdo->commit();
        sync_penempatan_status();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        $msg = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan penempatan.';
        if (!($e instanceof RuntimeException))
            error_log('[PLOT] ' . $e->getMessage());
        return ['ok' => false, 'error' => $msg];
    }
}

/* ------------------------------------------------------------------ Penilaian & rekap */
function predikat_nilai(float $n): array
{
    if ($n >= 85)
        return ['A', 'Sangat Baik'];
    if ($n >= 75)
        return ['B', 'Baik'];
    if ($n >= 65)
        return ['C', 'Cukup'];
    return ['D', 'Kurang'];
}

/** Hitung total nilai dari array komponen => nilai. Mengembalikan null bila tidak lengkap. */
function hitung_rubrik(string $jenis, array $nilai): ?float
{
    $total = 0.0;
    foreach (RUBRIK[$jenis] as $komp => $bobot) {
        if (!isset($nilai[$komp]) || $nilai[$komp] === '' || $nilai[$komp] === null)
            return null;
        $total += (float) $nilai[$komp] * $bobot / 100;
    }
    return round($total, 2);
}

/** Simpan penilaian (Draf/Final) + detail rubrik. */
function simpan_penilaian(int $penempatanId, int $penilaiUserId, string $jenis, array $nilaiKomp, string $catatan, string $status): array
{
    $pdo = db();
    $total = hitung_rubrik($jenis, $nilaiKomp);
    if ($status === 'Final' && $total === null)
        return ['ok' => false, 'error' => 'Semua komponen rubrik harus terisi sebelum disimpan sebagai final.'];
    if ($total === null) { // draf parsial: hitung dari komponen yang terisi saja
        $total = 0.0;
        foreach (RUBRIK[$jenis] as $komp => $bobot)
            $total += (float) ($nilaiKomp[$komp] ?? 0) * $bobot / 100;
        $total = round($total, 2);
    }
    [$pred] = predikat_nilai($total);
    try {
        $pdo->beginTransaction();
        $ex = q_one("SELECT id, status FROM penilaian WHERE penempatan_id = ? AND jenis_penilai = ? FOR UPDATE", [$penempatanId, $jenis]);
        if ($ex && $ex['status'] === 'Final') {
            throw new RuntimeException('Penilaian sudah final dan tidak dapat diubah. Hubungi Administrator bila perlu koreksi.');
        }
        if ($ex) {
            $pid = (int) $ex['id'];
            q(
                "UPDATE penilaian SET penilai_id=?, nilai=?, predikat=?, catatan=?, tanggal_penilaian=CURDATE(), status=? WHERE id=?",
                [$penilaiUserId, $total, $pred, $catatan !== '' ? $catatan : null, $status, $pid]
            );
            q("DELETE FROM penilaian_detail WHERE penilaian_id = ?", [$pid]);
        } else {
            q(
                "INSERT INTO penilaian (penempatan_id, penilai_id, jenis_penilai, nilai, predikat, catatan, tanggal_penilaian, status) VALUES (?,?,?,?,?,?,CURDATE(),?)",
                [$penempatanId, $penilaiUserId, $jenis, $total, $pred, $catatan !== '' ? $catatan : null, $status]
            );
            $pid = (int) $pdo->lastInsertId();
        }
        foreach (RUBRIK[$jenis] as $komp => $bobot) {
            if (isset($nilaiKomp[$komp]) && $nilaiKomp[$komp] !== '') {
                q("INSERT INTO penilaian_detail (penilaian_id, komponen, bobot, nilai) VALUES (?,?,?,?)", [$pid, $komp, $bobot, (float) $nilaiKomp[$komp]]);
            }
        }
        $pdo->commit();
        if ($status === 'Final')
            hitung_ulang_rekap($penempatanId);
        return ['ok' => true, 'error' => null, 'total' => $total];
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        if (!($e instanceof RuntimeException))
            error_log('[NILAI] ' . $e->getMessage());
        return ['ok' => false, 'error' => $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan penilaian.'];
    }
}

/** Hitung nilai akhir bila nilai DPL dan Guru Pamong sama-sama Final */
function hitung_ulang_rekap(int $penempatanId): void
{
    // Nilai akhir tidak boleh dihitung dengan bobot bawaan 50:50 yang tidak dinyatakan juknis.
    // Hingga aturan resmi diterapkan konsisten pada semua form, simpan nilai penilai secara terpisah.
    q("UPDATE penempatan SET nilai_akhir=NULL, status_kelulusan='Belum Final', finalized_at=NULL WHERE id=? AND (is_published IS NULL OR is_published=0)", [$penempatanId]);
    return;
    $rows = q_all("SELECT jenis_penilai, nilai FROM penilaian WHERE penempatan_id = ? AND status = 'Final'", [$penempatanId]);
    $n = [];
    foreach ($rows as $r)
        $n[$r['jenis_penilai']] = (float) $r['nilai'];
    if (isset($n['DPL'], $n['Guru Pamong'])) {
        $akhir = 0.0;
        foreach (BOBOT_NILAI as $j => $w)
            $akhir += $n[$j] * $w;
        $akhir = round($akhir, 2);
        $st = $akhir >= NILAI_LULUS ? 'Lulus' : 'Tidak Lulus';
        q("UPDATE penempatan SET nilai_akhir=?, status_kelulusan=?, finalized_at=NOW() WHERE id=?", [$akhir, $st, $penempatanId]);
    } else {
        q("UPDATE penempatan SET nilai_akhir=NULL, status_kelulusan='Belum Final', finalized_at=NULL WHERE id=?", [$penempatanId]);
    }
}

/** Label status sertifikat di rekap */
function status_sertifikat_label(array $r): string
{
    if (($r['sert_status'] ?? null) === 'Terbit')
        return 'Sertifikat terbit';
    if (($r['status_kelulusan'] ?? '') === 'Lulus')
        return ($r['sert_status'] ?? null) === 'Dibatalkan' ? 'Sertifikat dibatalkan' : 'Sertifikat siap';
    if (($r['status_kelulusan'] ?? '') === 'Tidak Lulus')
        return 'Tidak memenuhi syarat';
    $d = $r['nilai_dpl'] !== null && $r['nilai_dpl'] !== '';
    $g = $r['nilai_pamong'] !== null && $r['nilai_pamong'] !== '';
    if (!$d && !$g)
        return 'Menunggu penilaian';
    if (!$d)
        return 'Menunggu DPL';
    if (!$g)
        return 'Menunggu Guru';
    return 'Menunggu';
}

/** Nomor sertifikat unik: SERT/{PLP|MGN}/{tahun}/{urut 4 digit} */
function generate_nomor_sertifikat(string $jenisProgram): string
{
    $kode = $jenisProgram === 'Magang' ? 'MGN' : 'PLP';
    $tahun = date('Y');
    $prefix = "SERT/{$kode}/{$tahun}/";
    $last = q_val("SELECT MAX(CAST(SUBSTRING_INDEX(nomor_sertifikat, '/', -1) AS UNSIGNED)) FROM sertifikat WHERE nomor_sertifikat LIKE ?", [$prefix . '%']);
    return $prefix . str_pad((string) ((int) $last + 1), 4, '0', STR_PAD_LEFT);
}

/* ------------------------------------------------------------------ Konteks mahasiswa */
function mhs_penempatan(int $mahasiswaId): ?array
{
    return q_one("SELECT pt.*, l.nama_lokasi, l.alamat AS lokasi_alamat, ud.nama AS dpl_nama, up.nama AS pamong_nama, pd.jenis_program
                  FROM penempatan pt JOIN lokasi l ON l.id = pt.lokasi_id JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id
                  LEFT JOIN dpl d ON d.id = pt.dpl_id LEFT JOIN users ud ON ud.id = d.user_id
                  LEFT JOIN pamong pm ON pm.id = pt.pamong_id LEFT JOIN users up ON up.id = pm.user_id
                  WHERE pt.mahasiswa_id = ? AND pt.status <> 'Dibatalkan' ORDER BY pt.id DESC LIMIT 1", [$mahasiswaId]);
}

/** Ringkasan logbook per penempatan */
function logbook_ringkasan(int $penempatanId): array
{
    $r = q_one("SELECT COUNT(*) total,
                SUM(status_validasi <> 'Draf') diajukan, SUM(status_validasi = 'Disetujui') disetujui,
                SUM(status_validasi = 'Menunggu') menunggu, SUM(status_validasi = 'Perlu Revisi') revisi,
                SUM(status_validasi = 'Ditolak') ditolak, SUM(status_validasi = 'Draf') draf
                FROM logbook WHERE penempatan_id = ?", [$penempatanId]);
    return array_map('intval', $r ?? []) + ['total' => 0];
}

/** Minggu ke-n dari total minggu pelaksanaan */
function minggu_ke(string $mulai, string $selesai): array
{
    $total = max(1, (int) ceil((strtotime($selesai) - strtotime($mulai)) / 604800 + 1 / 7));
    $now = max(strtotime($mulai), min(time(), strtotime($selesai)));
    $ke = min($total, max(1, (int) floor(($now - strtotime($mulai)) / 604800) + 1));
    return [$ke, $total];
}

/* ==================================================================
   LAYANAN BARU SICAGUR+ FITK (JUKNIS PLP 2026 & MENTORING)
   ================================================================== */

/** Validasi format URL Google Drive atau Google Docs */
function validasi_link_drive(?string $url): bool
{
    if (!$url)
        return false;
    $url = trim($url);
    if (!filter_var($url, FILTER_VALIDATE_URL))
        return false;
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return str_contains($host, 'drive.google.com')
        || str_contains($host, 'docs.google.com')
        || str_contains($host, 'sheets.google.com')
        || str_contains($host, 'photos.google.com');
}

/** Konversi Predikat Nilai Resmi Juknis PLP FITK 2026 (Tabel 2 Hal. 21 & Hal. 50-55) */
function predikat_juknis_2026(float $nilai): array
{
    // Konversi skala 100 ke predikat Juknis 2026
    if ($nilai >= 91.0)
        return ['A', '4.00', 'Sangat Baik (Lulus)'];
    if ($nilai >= 86.0)
        return ['A-', '3.75', 'Sangat Baik (Lulus)'];
    if ($nilai >= 81.0)
        return ['B+', '3.25', 'Baik (Lulus)'];
    if ($nilai >= 76.0)
        return ['B', '3.00', 'Baik (Lulus)']; // Ambang batas minimum kelulusan PLP
    if ($nilai >= 71.0)
        return ['B-', '2.75', 'Cukup Baik (Belum Memenuhi Ambang)'];
    if ($nilai >= 66.0)
        return ['C+', '2.25', 'Cukup (Belum Memenuhi Ambang)'];
    if ($nilai >= 61.0)
        return ['C', '2.00', 'Cukup (Belum Memenuhi Ambang)'];
    if ($nilai >= 50.0)
        return ['D', '1.00', 'Kurang (Tidak Lulus)'];
    return ['E', '0.00', 'Gagal (Tidak Lulus)'];
}

/** Ambil Profil Mentor */
function profil_mentor(?int $userId = null): ?array
{
    $uid = $userId ?? ($_SESSION['user']['id'] ?? 0);
    return q_one("SELECT m.*, u.nama AS user_nama, u.email AS user_email, u.foto
                  FROM mentor m JOIN users u ON u.id = m.user_id
                  WHERE m.user_id = ?", [$uid]);
}

/** Ambil Profil Mitra Sekolah */
function profil_mitra(?int $userId = null): ?array
{
    $uid = $userId ?? ($_SESSION['user']['id'] ?? 0);
    return q_one("SELECT l.*, u.nama AS akun_nama, u.email AS akun_email
                  FROM lokasi l JOIN users u ON u.id = l.mitra_user_id
                  WHERE l.mitra_user_id = ?", [$uid]);
}

/** Ambil Kelompok Mahasiswa */
function kelompok_mahasiswa(int $mahasiswaId): ?array
{
    return q_one("SELECT kp.*, ka.jabatan, l.nama_lokasi, l.alamat AS sekolah_alamat,
                         ud.nama AS dpl_nama, ud.email AS dpl_email, d.no_hp AS dpl_hp,
                         up.nama AS pamong_nama, pm.no_hp AS pamong_hp
                  FROM kelompok_anggota ka
                  JOIN kelompok_plp kp ON kp.id = ka.kelompok_id
                  JOIN lokasi l ON l.id = kp.lokasi_id
                  LEFT JOIN dpl d ON d.id = kp.dpl_id
                  LEFT JOIN users ud ON ud.id = d.user_id
                  LEFT JOIN pamong pm ON pm.id = kp.pamong_id
                  LEFT JOIN users up ON up.id = pm.user_id
                  WHERE ka.mahasiswa_id = ? LIMIT 1", [$mahasiswaId]);
}

/** Ambil Anggota Kelompok */
function anggota_kelompok(int $kelompokId): array
{
    return q_all("SELECT ka.*, m.nim, m.program_studi, u.nama, u.email, m.no_hp
                  FROM kelompok_anggota ka
                  JOIN mahasiswa m ON m.id = ka.mahasiswa_id
                  JOIN users u ON u.id = m.user_id
                  WHERE ka.kelompok_id = ?
                  ORDER BY (ka.jabatan = 'Ketua') DESC, u.nama ASC", [$kelompokId]);
}

/** Ambil Rubrik Penilaian Aktif Sesuai Program Studi (Reguler / Khusus MPI) */
function ambil_rubrik_aktif(?string $prodi = null): array
{
    if ($prodi && stripos($prodi, 'Manajemen Pendidikan Islam') !== false) {
        $r = q_one("SELECT * FROM rubrik_penilaian WHERE kode_rubrik = 'PLP_MPI_2026' AND is_active = 1 LIMIT 1");
        if ($r)
            return $r;
    }
    $r = q_one("SELECT * FROM rubrik_penilaian WHERE kode_rubrik = 'PLP_REGULER_2026' AND is_active = 1 LIMIT 1");
    if (!$r) {
        $r = q_one("SELECT * FROM rubrik_penilaian WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
    }
    if (!$r) {
        throw new RuntimeException('Rubrik PLP belum diaktifkan oleh Administrator. Bobot dan indikator resmi harus disahkan dahulu.');
    }
    return $r;
}

/** Ambil Struktur Lengkap Rubrik (Aspek -> Komponen -> Indikator) */
function ambil_struktur_rubrik(int $rubrikId): array
{
    $aspekRows = q_all("SELECT * FROM rubrik_aspek WHERE rubrik_id = ? ORDER BY urutan ASC", [$rubrikId]);
    $struktur = [];

    foreach ($aspekRows as $asp) {
        $aspekId = (int) $asp['id'];
        $komponenRows = q_all("SELECT * FROM rubrik_komponen WHERE aspek_id = ? ORDER BY urutan ASC", [$aspekId]);
        $kompList = [];

        if (!empty($komponenRows)) {
            foreach ($komponenRows as $komp) {
                $kompId = (int) $komp['id'];
                $indikatorRows = q_all("SELECT * FROM rubrik_indikator WHERE komponen_id = ? ORDER BY urutan ASC", [$kompId]);
                $komp['indikator'] = $indikatorRows;
                $kompList[] = $komp;
            }
        } else {
            // Aspek langsung memiliki indikator tanpa sub-komponen
            $indikatorRows = q_all("SELECT * FROM rubrik_indikator WHERE aspek_id = ? AND komponen_id IS NULL ORDER BY urutan ASC", [$aspekId]);
            $kompList[] = [
                'id' => null,
                'nama_komponen' => $asp['nama_aspek'],
                'indikator' => $indikatorRows
            ];
        }

        $asp['komponen'] = $kompList;
        $struktur[] = $asp;
    }

    return $struktur;
}

/** Simpan Penilaian Online Berdasarkan Juknis PLP 2026 */
function simpan_penilaian_juknis(int $penempatanId, int $penilaiUserId, string $jenisPenilai, array $nilaiInd, string $catatan, string $status): array
{
    $pdo = db();
    if (!in_array($jenisPenilai, ['DPL', 'Guru Pamong'], true) || !in_array($status, ['Draf', 'Final'], true)) {
        return ['ok' => false, 'error' => 'Jenis penilai atau status penilaian tidak valid.'];
    }
    $penempatan = q_one("SELECT pt.*, m.program_studi, u.nama AS mhs_nama
                         FROM penempatan pt
                         JOIN mahasiswa m ON m.id = pt.mahasiswa_id
                         JOIN users u ON u.id = m.user_id
                         WHERE pt.id = ?", [$penempatanId]);
    if (!$penempatan || $penempatan['status'] === 'Dibatalkan')
        return ['ok' => false, 'error' => 'Data penempatan mahasiswa tidak tersedia.'];
    if ((int) ($penempatan['is_published'] ?? 0) === 1)
        return ['ok' => false, 'error' => 'Nilai sudah dipublikasikan dan tidak dapat diubah.'];

    $kolomPenugasan = $jenisPenilai === 'DPL' ? 'dpl_id' : 'pamong_id';
    $tabelPenilai = $jenisPenilai === 'DPL' ? 'dpl' : 'pamong';
    $akunPenilai = q_one("SELECT u.id FROM users u JOIN {$tabelPenilai} p ON p.user_id = u.id WHERE u.id = ? AND u.role = ? AND u.is_active = 1 AND p.id = ? LIMIT 1", [
        $penilaiUserId,
        $jenisPenilai === 'DPL' ? 'dpl' : 'pamong',
        (int) ($penempatan[$kolomPenugasan] ?? 0)
    ]);
    if (!$akunPenilai)
        return ['ok' => false, 'error' => 'Anda tidak memiliki penugasan untuk menilai mahasiswa ini.'];

    $rubrik = ambil_rubrik_aktif($penempatan['program_studi']);
    $struktur = ambil_struktur_rubrik((int) $rubrik['id']);

    $indikatorSah = [];
    foreach ($struktur as $asp) {
        foreach ($asp['komponen'] as $komponen) {
            foreach ($komponen['indikator'] as $indikator) {
                $indikatorSah[(int) $indikator['id']] = true;
            }
        }
    }
    if (!$indikatorSah)
        return ['ok' => false, 'error' => 'Rubrik aktif belum memiliki indikator.'];
    foreach ($nilaiInd as $id => $skor) {
        if (!isset($indikatorSah[(int) $id]))
            return ['ok' => false, 'error' => 'Indikator penilaian tidak sesuai dengan rubrik aktif.'];
        if ($skor !== '' && (!is_numeric($skor) || (float) $skor < 1 || (float) $skor > 4))
            return ['ok' => false, 'error' => 'Skor indikator harus berada pada rentang 1 sampai 4.'];
    }
    if (mb_strlen($catatan) > 1000)
        return ['ok' => false, 'error' => 'Catatan maksimal 1000 karakter.'];

    // Hitung rata-rata per aspek
    $aspekSkor = [];
    $totalBobotAspek = 0.0;
    $totalNilaiTertimbang = 0.0;
    $totalIndikator = 0;
    $terisiIndikator = 0;

    foreach ($struktur as $asp) {
        $bobotAsp = (float) $asp['bobot_persen'];
        $totalBobotAspek += $bobotAsp;
        $indSkorList = [];

        foreach ($asp['komponen'] as $k) {
            foreach ($k['indikator'] as $ind) {
                $totalIndikator++;
                $iid = (int) $ind['id'];
                if (isset($nilaiInd[$iid]) && $nilaiInd[$iid] !== '' && is_numeric($nilaiInd[$iid])) {
                    $sk = (float) $nilaiInd[$iid];
                    $indSkorList[] = max(1.0, min(4.0, $sk));
                    $terisiIndikator++;
                }
            }
        }

        $rataAspek = !empty($indSkorList) ? (array_sum($indSkorList) / count($indSkorList)) : 0.0;
        // Konversi skala 1-4 ke skala 100: (skor / 4) * 100
        $skor100Aspek = round(($rataAspek / 4.0) * 100.0, 2);
        $aspekSkor[$asp['nama_aspek']] = [
            'skor_4' => round($rataAspek, 2),
            'skor_100' => $skor100Aspek,
            'bobot' => $bobotAsp
        ];
        $totalNilaiTertimbang += ($skor100Aspek * ($bobotAsp / 100.0));
    }

    if ($status === 'Final' && $terisiIndikator < $totalIndikator) {
        return ['ok' => false, 'error' => "Seluruh {$totalIndikator} indikator harus dinilai sebelum difinalisasi (saat ini terisi: {$terisiIndikator})."];
    }

    $nilaiAkhirPenilai = round($totalNilaiTertimbang, 2);
    [$predikat] = predikat_juknis_2026($nilaiAkhirPenilai);

    try {
        $pdo->beginTransaction();
        $terkunci = q_one("SELECT id, is_published, status, {$kolomPenugasan} AS penilai_profil_id FROM penempatan WHERE id = ? FOR UPDATE", [$penempatanId]);
        if (!$terkunci || $terkunci['status'] === 'Dibatalkan' || (int) ($terkunci['is_published'] ?? 0) === 1 || (int) ($terkunci['penilai_profil_id'] ?? 0) !== (int) ($penempatan[$kolomPenugasan] ?? 0)) {
            throw new RuntimeException('Penugasan atau status publikasi berubah. Muat ulang halaman sebelum menyimpan.');
        }
        $ex = q_one("SELECT id, status FROM penilaian WHERE penempatan_id = ? AND jenis_penilai = ? FOR UPDATE", [$penempatanId, $jenisPenilai]);
        if ($ex && $ex['status'] === 'Final') {
            throw new RuntimeException('Penilaian ini sudah berstatus Final dan terkunci. Hubungi Administrator bila perlu revisi.');
        }

        if ($ex) {
            $penilaianId = (int) $ex['id'];
            q(
                "UPDATE penilaian SET penilai_id = ?, nilai = ?, predikat = ?, catatan = ?, tanggal_penilaian = CURDATE(), status = ? WHERE id = ?",
                [$penilaiUserId, $nilaiAkhirPenilai, $predikat, $catatan !== '' ? $catatan : null, $status, $penilaianId]
            );
            q("DELETE FROM penilaian_nilai_indikator WHERE penilaian_id = ?", [$penilaianId]);
        } else {
            q(
                "INSERT INTO penilaian (penempatan_id, penilai_id, jenis_penilai, nilai, predikat, catatan, tanggal_penilaian, status) VALUES (?,?,?,?,?,?,CURDATE(),?)",
                [$penempatanId, $penilaiUserId, $jenisPenilai, $nilaiAkhirPenilai, $predikat, $catatan !== '' ? $catatan : null, $status]
            );
            $penilaianId = (int) $pdo->lastInsertId();
        }

        // Simpan nilai per indikator
        $insInd = $pdo->prepare("INSERT INTO penilaian_nilai_indikator (penilaian_id, indikator_id, skor, komentar) VALUES (?, ?, ?, NULL)");
        foreach ($nilaiInd as $iid => $val) {
            if ($val !== '' && is_numeric($val)) {
                $insInd->execute([$penilaianId, (int) $iid, (float) $val]);
            }
        }

        // Catat Audit Trail
        q(
            "INSERT INTO audit_penilaian (penempatan_id, user_id, aksi, keterangan) VALUES (?, ?, ?, ?)",
            [$penempatanId, $penilaiUserId, ($status === 'Final' ? "Finalisasi $jenisPenilai" : "Simpan Draf $jenisPenilai"), "Nilai: $nilaiAkhirPenilai, Terisi: $terisiIndikator/$totalIndikator"]
        );

        if ($jenisPenilai === 'DPL') {
            q("UPDATE penempatan SET nilai_dpl = ? WHERE id = ?", [$nilaiAkhirPenilai, $penempatanId]);
        } else {
            q("UPDATE penempatan SET nilai_pamong = ? WHERE id = ?", [$nilaiAkhirPenilai, $penempatanId]);
        }

        if ($status === 'Final') {
            hitung_nilai_akhir_plp($penempatanId);
        }
        $pdo->commit();

        return ['ok' => true, 'error' => null, 'nilai' => $nilaiAkhirPenilai, 'predikat' => $predikat];
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        error_log('[NILAI_JUKNIS] ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** Hitung Nilai Akhir PLP Berdasarkan Rubrik & Bobot Resmi (DPL + Pamong) */
function hitung_nilai_akhir_plp(int $penempatanId): void
{
    $pt = q_one("SELECT pt.id, pt.is_published, m.program_studi FROM penempatan pt JOIN mahasiswa m ON m.id = pt.mahasiswa_id WHERE pt.id = ? AND pt.status <> 'Dibatalkan'", [$penempatanId]);
    if (!$pt)
        return;
    if ((int) ($pt['is_published'] ?? 0) === 1)
        return;

    $rubrik = ambil_rubrik_aktif($pt['program_studi']);
    $bobotDpl = (float) $rubrik['bobot_dpl'];
    $bobotPamong = (float) $rubrik['bobot_pamong'];
    $ambang = (float) $rubrik['ambang_lulus'];
    $aspek = q_one("SELECT COUNT(*) jumlah, COALESCE(SUM(bobot_persen), 0) total FROM rubrik_aspek WHERE rubrik_id = ?", [(int) $rubrik['id']]);

    if ($bobotDpl < 0 || $bobotPamong < 0 || abs($bobotDpl + $bobotPamong - 100.0) > 0.01 || $ambang < 0 || $ambang > 100 || (int) ($aspek['jumlah'] ?? 0) === 0 || abs((float) ($aspek['total'] ?? 0) - 100.0) > 0.01) {
        throw new RuntimeException('Konfigurasi rubrik tidak valid. Periksa bobot DPL, Guru Pamong, bobot aspek, dan ambang kelulusan.');
    }

    $nilai = q_all("SELECT jenis_penilai, nilai FROM penilaian WHERE penempatan_id = ? AND status = 'Final' AND jenis_penilai IN ('DPL', 'Guru Pamong')", [$penempatanId]);
    $final = [];
    foreach ($nilai as $n) {
        $jenis = $n['jenis_penilai'];
        if (array_key_exists($jenis, $final) || $n['nilai'] === null || !is_numeric($n['nilai']) || (float) $n['nilai'] < 0 || (float) $n['nilai'] > 100) {
            throw new RuntimeException('Nilai final tidak valid atau duplikat. Periksa data penilaian.');
        }
        $final[$jenis] = (float) $n['nilai'];
    }

    if (!isset($final['DPL'], $final['Guru Pamong'])) {
        q("UPDATE penempatan SET nilai_akhir = NULL, status_kelulusan = 'Belum Final', finalized_at = NULL WHERE id = ? AND (is_published = 0 OR is_published IS NULL)", [$penempatanId]);
        return;
    }

    $akhir = round(($final['DPL'] * $bobotDpl + $final['Guru Pamong'] * $bobotPamong) / 100, 2);
    $status = $akhir >= $ambang ? 'Lulus' : 'Tidak Lulus';
    q("UPDATE penempatan SET nilai_dpl = ?, nilai_pamong = ?, nilai_akhir = ?, status_kelulusan = ?, finalized_at = NOW() WHERE id = ? AND (is_published = 0 OR is_published IS NULL)", [$final['DPL'], $final['Guru Pamong'], $akhir, $status, $penempatanId]);
}

/** Administrator Memublikasikan Nilai Akhir Mahasiswa */
function publikasi_nilai_plp(int $penempatanId, int $adminUserId, bool $publish): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pt = q_one("SELECT pt.id, pt.is_published, pt.nilai_akhir, pt.status_kelulusan, m.program_studi FROM penempatan pt JOIN mahasiswa m ON m.id = pt.mahasiswa_id WHERE pt.id = ? AND pt.status <> 'Dibatalkan' FOR UPDATE", [$penempatanId]);
        if (!$pt)
            throw new RuntimeException('Penempatan tidak ditemukan.');
        $sudah = (int) ($pt['is_published'] ?? 0) === 1;
        if ($sudah === $publish) {
            $pdo->commit();
            return false;
        }

        if ($publish) {
            $rubrik = ambil_rubrik_aktif($pt['program_studi']);
            $dpl = (float) $rubrik['bobot_dpl'];
            $pamong = (float) $rubrik['bobot_pamong'];
            $ambang = (float) $rubrik['ambang_lulus'];
            $aspek = q_one("SELECT COUNT(*) jumlah, COALESCE(SUM(bobot_persen), 0) total FROM rubrik_aspek WHERE rubrik_id = ?", [(int) $rubrik['id']]);
            if (abs($dpl + $pamong - 100) > 0.01 || $dpl < 0 || $pamong < 0 || $ambang < 0 || $ambang > 100 || (int) ($aspek['jumlah'] ?? 0) === 0 || abs((float) ($aspek['total'] ?? 0) - 100) > 0.01) {
                throw new RuntimeException('Rubrik aktif belum memiliki bobot yang valid.');
            }
            $rows = q_all("SELECT jenis_penilai, nilai FROM penilaian WHERE penempatan_id = ? AND status = 'Final' AND jenis_penilai IN ('DPL', 'Guru Pamong')", [$penempatanId]);
            $nilai = [];
            foreach ($rows as $row) {
                if (isset($nilai[$row['jenis_penilai']]) || $row['nilai'] === null || !is_numeric($row['nilai']) || (float) $row['nilai'] < 0 || (float) $row['nilai'] > 100) {
                    throw new RuntimeException('Nilai penilai tidak valid atau duplikat.');
                }
                $nilai[$row['jenis_penilai']] = (float) $row['nilai'];
            }
            if (!isset($nilai['DPL'], $nilai['Guru Pamong']))
                throw new RuntimeException('Nilai DPL dan Guru Pamong harus Final.');
            $hasil = round(($nilai['DPL'] * $dpl + $nilai['Guru Pamong'] * $pamong) / 100, 2);
            $kelulusan = $hasil >= $ambang ? 'Lulus' : 'Tidak Lulus';
            if ($pt['nilai_akhir'] === null || abs((float) $pt['nilai_akhir'] - $hasil) > 0.011 || $pt['status_kelulusan'] !== $kelulusan) {
                throw new RuntimeException('Rekap belum cocok dengan bobot rubrik. Perbarui penilaian/finalisasi sebelum publikasi.');
            }
        }

        $st = $publish ? 1 : 0;
        q("UPDATE penempatan SET is_published = ?, published_at = IF(?=1, NOW(), NULL), published_by = IF(?=1, ?, NULL) WHERE id = ?", [$st, $st, $st, $adminUserId, $penempatanId]);
        q("INSERT INTO audit_penilaian (penempatan_id, user_id, aksi, keterangan) VALUES (?, ?, ?, ?)", [$penempatanId, $adminUserId, $publish ? 'Publikasi Nilai' : 'Batal Publikasi Nilai', 'Oleh Administrator']);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        throw $e;
    }
}

