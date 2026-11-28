<?php
/** Query rekap nilai (dipakai halaman rekap admin & ekspor CSV) */
function rekap_base_sql(): string
{
    return "SELECT pt.id AS pt_id, pt.nilai_akhir, pt.status_kelulusan, pt.is_published, pt.published_at, u.nama, m.nim, m.program_studi, l.nama_lokasi, pd.jenis_program,
        ud.nama AS dpl_nama, up.nama AS pamong_nama,
        (SELECT nilai FROM penilaian x WHERE x.penempatan_id = pt.id AND x.jenis_penilai = 'DPL' AND x.status = 'Final') AS nilai_dpl,
        (SELECT nilai FROM penilaian x WHERE x.penempatan_id = pt.id AND x.jenis_penilai = 'Guru Pamong' AND x.status = 'Final') AS nilai_pamong,
        s.id AS sert_id, s.status AS sert_status, s.nomor_sertifikat
      FROM penempatan pt
      JOIN mahasiswa m ON m.id = pt.mahasiswa_id JOIN users u ON u.id = m.user_id
      JOIN pendaftaran pd ON pd.id = pt.pendaftaran_id JOIN lokasi l ON l.id = pt.lokasi_id
      LEFT JOIN dpl d ON d.id = pt.dpl_id LEFT JOIN users ud ON ud.id = d.user_id
      LEFT JOIN pamong pm ON pm.id = pt.pamong_id LEFT JOIN users up ON up.id = pm.user_id
      LEFT JOIN sertifikat s ON s.penempatan_id = pt.id
      WHERE pt.status <> 'Dibatalkan' AND (m.fakultas LIKE '%Tarbiyah%' OR m.fakultas LIKE '%FITK%')";
}
