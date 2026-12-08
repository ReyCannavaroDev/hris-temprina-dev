<?php

namespace App\Models\CustomModels;
use Carbon\Carbon;
use DB;

/**
 * Endpoint dashboard HC (dipisah dari m_kary supaya tidak tercampur dengan perubahan m_kary).
 * GET operation/dashboard/dashboard_hc dan GET operation/dashboard/struktur_cabang.
 * Operasi CRUD standar (list/read/create/update/delete) sengaja ditolak karena model ini tidak punya tabel sendiri.
 */
class dashboard extends \App\Models\BasicModels\dashboard
{
    public function __construct()
    {
        parent::__construct();
    }

    public function listRoleCheck() { return false; }
    public function readRoleCheck($id = null) { return false; }
    public function createRoleCheck() { return false; }
    public function updateRoleCheck($id = null) { return false; }
    public function deleteRoleCheck($id = null) { return false; }

    /**
     * Data untuk halaman dashboard_hc (GET operation/dashboard/dashboard_hc).
     * Lingkup data diambil dari respo aktif user di server (default_users_respo is_primary), bukan dari parameter frontend:
     * cabang respo -> SUB respo -> SBU respo -> semua (respo tanpa cabang/SUB/SBU, mis. HOLDING).
     * Parameter opsional: tanggal=YYYY-MM-DD (default hari ini), untuk melihat hari lain.
     */
    public function custom_dashboard_hc()
    {
        $req = app()->request;
        $today = Carbon::today();
        if ($req->tanggal && preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->tanggal)) {
            $today = Carbon::parse($req->tanggal)->startOfDay();
        }
        $tgl = $today->toDateString();
        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$today->dayOfWeek];

        // Lingkup dari respo aktif
        $respo = DB::table('default_users_respo as ur')
            ->join('m_respo as r', 'r.id', 'ur.m_respo_id')
            ->leftJoin('m_branch as b', 'b.id', 'r.m_branch_id')
            ->leftJoin('m_subcomp as s', 's.id', 'r.m_subcomp_id')
            ->leftJoin('m_comp as c', 'c.id', 'r.m_comp_id')
            ->where('ur.default_users_id', auth()->id() ?? 0)
            ->where('ur.is_primary', true)
            ->select('r.id', 'r.name', 'r.m_branch_id', 'r.m_subcomp_id', 'r.m_comp_id', 'b.name as branch_name', 's.name as subcomp_name', 'c.name as comp_name')
            ->first();

        // Hak lihat dashboard HC: respo yang namanya diawali "HC", respo HOLDING (tanpa cabang/SUB/SBU), atau user Admin.
        // Selain itu hanya mendapat data pribadi (sambutan + absensi sendiri).
        $isAdmin = strtolower((string) (auth()->user()->user_type ?? '')) === 'admin';
        $isHolding = $respo && !$respo->m_branch_id && !$respo->m_subcomp_id && !$respo->m_comp_id;
        $isHC = $respo && str_starts_with(strtoupper(trim((string) $respo->name)), 'HC');
        if (!$isAdmin && !$isHolding && !$isHC) {
            return response()->json($this->dashboardPribadi($today, $respo));
        }

        $scopeCol = null; $scopeVal = null; $scopeName = 'Semua cabang';
        if ($respo?->m_branch_id) { $scopeCol = 'm_branch_id'; $scopeVal = (int) $respo->m_branch_id; $scopeName = $respo->branch_name; }
        elseif ($respo?->m_subcomp_id) { $scopeCol = 'm_subcomp_id'; $scopeVal = (int) $respo->m_subcomp_id; $scopeName = $respo->subcomp_name; }
        elseif ($respo?->m_comp_id) { $scopeCol = 'm_comp_id'; $scopeVal = (int) $respo->m_comp_id; $scopeName = $respo->comp_name; }
        $isAll = $scopeCol === null;

        // Filter karyawan aktif dalam lingkup (alias k = m_kary)
        $w = $isAll ? 'k.is_active = true' : "k.is_active = true AND k.$scopeCol = $scopeVal";
        $q = fn($sql, $b = []) => DB::select($sql, $b);
        $one = fn($sql, $b = []) => (int) (DB::selectOne($sql, $b)->n ?? 0);

        // Jam masuk jadwal hari ini per karyawan (penugasan terakhir yang start_date <= tanggal)
        $jadwalMulai = "(SELECT h.waktu_mulai FROM t_jadwal_kerja_d_n j
                          JOIN t_jadwal_kerja_d_hari_n h ON h.t_jadwal_kerja_n_id = j.t_jadwal_kerja_n_id AND h.day = :hari
                         WHERE j.m_kary_id = k.id AND j.start_date <= :tgl1
                         ORDER BY j.start_date DESC, j.id DESC LIMIT 1)";

        // --- Ringkasan
        $aktif = $one("SELECT count(*) n FROM m_kary k WHERE $w");
        $perStatus = $q("SELECT CASE
                WHEN upper(g.value) LIKE '%TIDAK TETAP%' THEN 'Tidak tetap'
                WHEN upper(g.value) LIKE '%TETAP%' THEN 'Tetap'
                WHEN upper(g.value) LIKE '%HARIAN%' THEN 'Harian'
                WHEN upper(g.value) LIKE '%BORONGAN%' THEN 'Borongan'
                ELSE 'Lainnya' END AS label, count(*) AS n
            FROM m_kary k LEFT JOIN m_general g ON g.id = k.status_kary_id WHERE $w GROUP BY 1 ORDER BY 2 DESC");

        $hadir = $q("SELECT p.status, p.checkin_time, $jadwalMulai AS jam_jadwal
            FROM presensi_absensi p
            JOIN default_users u ON u.id = p.default_user_id
            JOIN m_kary k ON k.id = u.m_kary_id
            WHERE p.tanggal = :tgl AND $w", ['hari' => $hari, 'tgl1' => $tgl, 'tgl' => $tgl]);
        $jmlHadir = count($hadir);
        $sudahPulang = count(array_filter($hadir, fn($r) => $r->status === 'ATTEND'));
        $telat = count(array_filter($hadir, fn($r) => $r->checkin_time && $r->jam_jadwal && $r->checkin_time > $r->jam_jadwal));

        $cutiHariIni = $one("SELECT count(DISTINCT t.m_kary_id) n FROM t_cuti t JOIN m_kary k ON k.id = t.m_kary_id
            WHERE t.status = 'APPROVED' AND :tgl BETWEEN t.date_from AND t.date_to AND $w", ['tgl' => $tgl]);

        // --- Kehadiran 7 hari
        $tujuh = $q("SELECT p.tanggal::text AS tanggal, count(*) AS n FROM presensi_absensi p
            JOIN default_users u ON u.id = p.default_user_id JOIN m_kary k ON k.id = u.m_kary_id
            WHERE p.tanggal BETWEEN :dari AND :tgl AND $w GROUP BY 1", ['dari' => $today->copy()->subDays(6)->toDateString(), 'tgl' => $tgl]);
        $tujuhMap = collect($tujuh)->pluck('n', 'tanggal');
        $hariPendek = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $kehadiran7 = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $n = (int) ($tujuhMap[$d->toDateString()] ?? 0);
            $kehadiran7[] = ['tanggal' => $d->toDateString(), 'label' => $hariPendek[$d->dayOfWeek] . ' ' . $d->format('j/n'), 'hadir' => $n, 'tidak_hadir' => max($aktif - $n, 0)];
        }

        // --- Persetujuan tertunda (pengaju dalam lingkup)
        $approval = $q("SELECT g.trx_name AS label, count(*) AS n FROM generate_approval g
            JOIN default_users u ON u.id = g.trx_creator_id JOIN m_kary k ON k.id = u.m_kary_id
            WHERE g.status IN ('PROGRESS', 'HALF APPROVED') AND $w GROUP BY 1 ORDER BY 2 DESC");

        // --- Kelengkapan data
        $kelengkapan = [
            ['key' => 'tanpa_jadwal', 'label' => 'Belum punya jadwal kerja', 'desc' => 'dianggap libur di laporan absensi', 'level' => 'red',
             'n' => $one("SELECT count(*) n FROM m_kary k WHERE $w AND NOT EXISTS (SELECT 1 FROM t_jadwal_kerja_d_n j WHERE j.m_kary_id = k.id)"), 'path' => '/t_jadwal_kerja_kary'],
            ['key' => 'tanpa_jabatan', 'label' => 'Belum punya jabatan', 'desc' => 'atasan dan level tidak terbaca', 'level' => 'amber',
             'n' => $one("SELECT count(*) n FROM m_kary k WHERE $w AND k.m_posisi_id IS NULL"), 'path' => '/m_karyawan'],
            ['key' => 'jabatan_tanpa_level', 'label' => 'Jabatan belum punya level', 'desc' => 'atur di menu Level Jabatan', 'level' => 'amber',
             'n' => $one("SELECT count(*) n FROM m_kary k WHERE $w AND k.m_posisi_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM m_level_posisi_d d WHERE d.m_posisi_id = k.m_posisi_id)"), 'path' => '/m_level_posisi'],
            ['key' => 'tanpa_pulang', 'label' => 'Absen tanpa jam pulang', 'desc' => '7 hari terakhir, status masih bekerja', 'level' => 'amber',
             'n' => $one("SELECT count(*) n FROM presensi_absensi p JOIN default_users u ON u.id = p.default_user_id JOIN m_kary k ON k.id = u.m_kary_id
                    WHERE p.status = 'WORKING' AND p.tanggal BETWEEN :dari AND :kemarin AND $w",
                    ['dari' => $today->copy()->subDays(7)->toDateString(), 'kemarin' => $today->copy()->subDay()->toDateString()]), 'path' => '/presensi_absensi'],
        ];
        if ($isAll) {
            $kelengkapan[] = ['key' => 'tanpa_cabang', 'label' => 'Belum punya cabang', 'desc' => 'tidak terlihat oleh respo cabang mana pun', 'level' => 'red',
                'n' => $one("SELECT count(*) n FROM m_kary k WHERE k.is_active = true AND k.m_branch_id IS NULL"), 'path' => '/m_karyawan'];
        }

        // --- Ulang tahun 10 hari ke depan (termasuk hari ini), maksimal 10 nama
        $ultahSql = "WITH x AS (
                SELECT k.id, k.nama_lengkap, k.tgl_lahir, p.name AS jabatan, b.name AS cabang,
                       (k.tgl_lahir + make_interval(years => (extract(year FROM age((:tgl1)::date - 1, k.tgl_lahir))::int + 1)))::date AS ultah
                FROM m_kary k LEFT JOIN m_posisi p ON p.id = k.m_posisi_id LEFT JOIN m_branch b ON b.id = k.m_branch_id
                WHERE $w AND k.tgl_lahir IS NOT NULL)
            SELECT id, trim(nama_lengkap) AS nama, jabatan, cabang, ultah::text AS tanggal,
                   (ultah - (:tgl2)::date) AS sisa_hari, extract(year FROM age(ultah, tgl_lahir))::int AS umur
            FROM x WHERE ultah BETWEEN (:tgl3)::date AND (:tgl4)::date + 10";
        $ultahBind = ['tgl1' => $tgl, 'tgl2' => $tgl, 'tgl3' => $tgl, 'tgl4' => $tgl];
        $ultah = $q("$ultahSql ORDER BY ultah, nama LIMIT 10", $ultahBind);
        $ultahTotal = count($q($ultahSql, $ultahBind));

        // --- Pengingat lain
        $kontrak30 = $one("SELECT count(*) n FROM m_kary k WHERE $w AND k.lama_kontrak_akhir BETWEEN :tgl AND (:tgl2)::date + 30", ['tgl' => $tgl, 'tgl2' => $tgl]);
        $masuk90 = $one("SELECT count(*) n FROM m_kary k WHERE $w AND k.tgl_masuk >= (:tgl)::date - 90", ['tgl' => $tgl]);
        $wKeluar = $isAll ? 'true' : "k.$scopeCol = $scopeVal";
        $keluar90 = $one("SELECT count(*) n FROM m_kary k WHERE $wKeluar AND k.tgl_berhenti BETWEEN (:tgl)::date - 90 AND :tgl2", ['tgl' => $tgl, 'tgl2' => $tgl]);

        // --- Komposisi
        $divisi = $q("SELECT coalesce(g.value, dv.name_old, 'Tanpa divisi') AS label, count(*) AS n
            FROM m_kary k LEFT JOIN m_divisi dv ON dv.id = k.m_divisi_id LEFT JOIN m_general g ON g.id = dv.name
            WHERE $w GROUP BY 1 ORDER BY 2 DESC LIMIT 8");
        $gender = $q("SELECT coalesce(g.value, 'Tidak diisi') AS label, count(*) AS n FROM m_kary k LEFT JOIN m_general g ON g.id = k.jk_id WHERE $w GROUP BY 1 ORDER BY 2 DESC");
        $masaKerja = $q("SELECT b AS label, n FROM (
                SELECT CASE WHEN k.tgl_masuk IS NULL THEN 6
                            WHEN age((:tgl)::date, k.tgl_masuk) < interval '1 year' THEN 1
                            WHEN age((:tgl2)::date, k.tgl_masuk) < interval '3 year' THEN 2
                            WHEN age((:tgl3)::date, k.tgl_masuk) < interval '5 year' THEN 3
                            WHEN age((:tgl4)::date, k.tgl_masuk) < interval '10 year' THEN 4 ELSE 5 END AS urut, count(*) AS n
                FROM m_kary k WHERE $w GROUP BY 1) x
            JOIN (VALUES (1, '< 1 th'), (2, '1-3 th'), (3, '3-5 th'), (4, '5-10 th'), (5, '> 10 th'), (6, 'Tidak diisi')) v(urut, b) USING (urut)
            ORDER BY urut", ['tgl' => $tgl, 'tgl2' => $tgl, 'tgl3' => $tgl, 'tgl4' => $tgl]);

        // --- Per cabang (hanya untuk respo tanpa cabang/SUB/SBU, mis. HOLDING)
        $perCabang = [];
        if ($isAll) {
            $perCabang = $q("SELECT coalesce(b.name, 'Tanpa cabang') AS cabang, k.m_branch_id AS id, count(*) AS aktif,
                    count(*) FILTER (WHERE EXISTS (SELECT 1 FROM presensi_absensi p JOIN default_users u ON u.id = p.default_user_id
                                                   WHERE u.m_kary_id = k.id AND p.tanggal = :tgl)) AS hadir,
                    count(*) FILTER (WHERE NOT EXISTS (SELECT 1 FROM t_jadwal_kerja_d_n j WHERE j.m_kary_id = k.id)) AS tanpa_jadwal,
                    count(*) FILTER (WHERE k.m_posisi_id IS NULL) AS tanpa_jabatan
                FROM m_kary k LEFT JOIN m_branch b ON b.id = k.m_branch_id
                WHERE k.is_active = true GROUP BY 1, 2 ORDER BY (k.m_branch_id IS NULL), 3 DESC", ['tgl' => $tgl]);
        }

        return response()->json([
            'akses' => 'hc',
            'tanggal' => $tgl,
            'hari' => $hari,
            'lingkup' => [
                'semua' => $isAll,
                'nama' => $scopeName,
                'respo' => $respo ? trim($respo->name . ($respo->branch_name ? ' - ' . $respo->branch_name : '')) : null,
            ],
            'ringkasan' => [
                'aktif' => $aktif,
                'per_status' => $perStatus,
                'hadir' => $jmlHadir,
                'sudah_pulang' => $sudahPulang,
                'masih_bekerja' => $jmlHadir - $sudahPulang,
                'telat' => $telat,
                'cuti_hari_ini' => $cutiHariIni,
                'belum_absen' => max($aktif - $jmlHadir, 0),
                'approval_tertunda' => array_sum(array_map(fn($r) => (int) $r->n, $approval)),
            ],
            'kehadiran_7_hari' => $kehadiran7,
            'approval' => $approval,
            'kelengkapan' => $kelengkapan,
            'ulang_tahun' => ['total' => $ultahTotal, 'list' => $ultah],
            'pengingat' => ['kontrak_30_hari' => $kontrak30, 'masuk_90_hari' => $masuk90, 'keluar_90_hari' => $keluar90],
            'komposisi' => ['divisi' => $divisi, 'gender' => $gender, 'masa_kerja' => $masaKerja],
            'per_cabang' => $perCabang,
        ]);
    }

    /**
     * Bagan struktur per cabang untuk dashboard HC (GET operation/dashboard/struktur_cabang?m_branch_id=).
     * Hak lihat sama dengan dashboard HC. Cabang yang boleh dipilih mengikuti respo aktif:
     * respo cabang -> cabang itu saja; respo SUB/SBU -> cabang di bawahnya; HOLDING/Admin -> semua cabang.
     * Level jabatan = m_level_posisi.sequence (makin besar makin tinggi). Pengelompokan per divisi dilakukan di frontend.
     */
    public function custom_struktur_cabang()
    {
        $respo = DB::table('default_users_respo as ur')
            ->join('m_respo as r', 'r.id', 'ur.m_respo_id')
            ->where('ur.default_users_id', auth()->id() ?? 0)
            ->where('ur.is_primary', true)
            ->select('r.name', 'r.m_branch_id', 'r.m_subcomp_id', 'r.m_comp_id')
            ->first();
        $isAdmin = strtolower((string) (auth()->user()->user_type ?? '')) === 'admin';
        $isHolding = $respo && !$respo->m_branch_id && !$respo->m_subcomp_id && !$respo->m_comp_id;
        $isHC = $respo && str_starts_with(strtoupper(trim((string) $respo->name)), 'HC');
        if (!$isAdmin && !$isHolding && !$isHC) {
            return response()->json(['message' => 'Tidak punya akses'], 403);
        }

        $cabang = DB::table('m_branch as b')
            ->leftJoin('m_kary as k', fn($j) => $j->on('k.m_branch_id', 'b.id')->where('k.is_active', true))
            ->where('b.is_active', true)
            ->when($respo?->m_branch_id, fn($q) => $q->where('b.id', $respo->m_branch_id))
            ->when(!$respo?->m_branch_id && $respo?->m_subcomp_id, fn($q) => $q->where('b.m_subcomp_id', $respo->m_subcomp_id))
            ->when(!$respo?->m_branch_id && !$respo?->m_subcomp_id && $respo?->m_comp_id, fn($q) => $q->where('b.m_comp_id', $respo->m_comp_id))
            ->groupBy('b.id', 'b.name')
            ->havingRaw('count(k.id) > 0')
            ->orderByRaw('count(k.id) DESC')
            ->select('b.id', 'b.name', DB::raw('count(k.id)::int as n'))
            ->get();

        $ids = $cabang->pluck('id')->map(fn($v) => (int) $v)->all();
        $pilih = (int) app()->request->m_branch_id;
        if (!in_array($pilih, $ids, true)) $pilih = $ids[0] ?? 0;

        // Penanda karyawan OS: punya PT outsourcing atau statusnya di grup STATUS KARYAWAN OUTSOURCE
        $os = "(k.m_company_outsourcing_id IS NOT NULL OR EXISTS (SELECT 1 FROM m_general st
                WHERE st.id = k.status_kary_id AND st.\"group\" = 'STATUS KARYAWAN OUTSOURCE')) AS os";

        $kary = DB::select("SELECT trim(k.nama_lengkap) AS nama, p.name AS jabatan,
                lv.sequence::int AS lvl, lv.level_name, coalesce(g.value, dv.name_old) AS divisi, k.m_divisi_id AS divisi_id, $os
            FROM m_kary k
            LEFT JOIN m_posisi p ON p.id = k.m_posisi_id
            LEFT JOIN LATERAL (SELECT l.sequence, l.level_name FROM m_level_posisi_d d
                               JOIN m_level_posisi l ON l.id = d.m_level_posisi_id
                               WHERE d.m_posisi_id = k.m_posisi_id ORDER BY l.sequence LIMIT 1) lv ON true
            LEFT JOIN m_divisi dv ON dv.id = k.m_divisi_id
            LEFT JOIN m_general g ON g.id = dv.name
            WHERE k.is_active = true AND k.m_branch_id = ?
            ORDER BY lv.sequence DESC NULLS LAST, k.nama_lengkap", [$pilih]);

        // Jabatan tambahan: riwayat jabatan non-primary yang masih berjalan di cabang ini, baik milik karyawan cabang lain
        // maupun cabang sendiri. Jabatan yang sama persis dengan jabatan utamanya di cabang yang sama dilewati (data dobel).
        // Hanya untuk tampilan bagan (kedua = true), tidak dihitung sebagai karyawan cabang.
        $kedua = DB::select("SELECT DISTINCT ON (k.nama_lengkap, k.id, d.m_posisi_id) trim(k.nama_lengkap) AS nama, p.name AS jabatan,
                lv.sequence::int AS lvl, lv.level_name, coalesce(g.value, dv.name_old) AS divisi, d.m_divisi_id AS divisi_id, true AS kedua, $os
            FROM m_kary_det_jabatan d
            JOIN m_kary k ON k.id = d.m_kary_id
            JOIN m_posisi p ON p.id = d.m_posisi_id
            LEFT JOIN LATERAL (SELECT l.sequence, l.level_name FROM m_level_posisi_d ld
                               JOIN m_level_posisi l ON l.id = ld.m_level_posisi_id
                               WHERE ld.m_posisi_id = d.m_posisi_id ORDER BY l.sequence LIMIT 1) lv ON true
            LEFT JOIN m_divisi dv ON dv.id = d.m_divisi_id
            LEFT JOIN m_general g ON g.id = dv.name
            WHERE k.is_active = true AND d.m_branch_id = ?
              AND (k.m_branch_id IS DISTINCT FROM d.m_branch_id OR k.m_posisi_id IS DISTINCT FROM d.m_posisi_id)
              AND d.is_active = true AND d.is_primary IS NOT TRUE
              AND d.start_time <= current_date AND (d.end_time IS NULL OR d.end_time >= current_date)
            ORDER BY k.nama_lengkap, k.id, d.m_posisi_id, d.start_time DESC", [$pilih]);
        $kary = array_merge($kary, $kedua);

        // Pohon divisi (m_divisi.parent_id) supaya sub divisi tampil di dalam kolom divisi induknya
        $divisi = DB::select("SELECT dv.id, coalesce(g.value, dv.name_old) AS nama, dv.parent_id
            FROM m_divisi dv LEFT JOIN m_general g ON g.id::text = dv.name::text
            WHERE dv.m_branch_id = ? OR dv.id IN (SELECT m_divisi_id FROM m_kary WHERE is_active AND m_branch_id = ?)", [$pilih, $pilih]);

        // Master level jabatan, supaya nama level di bagan mengikuti menu Level Jabatan
        $level = DB::select("SELECT sequence::int AS lvl, level_name AS nama FROM m_level_posisi
            WHERE is_active = true AND sequence IS NOT NULL ORDER BY sequence DESC");

        return response()->json(['cabang' => $cabang, 'm_branch_id' => $pilih, 'kary' => $kary, 'divisi' => $divisi, 'level' => $level]);
    }

    /**
     * Dashboard untuk karyawan selain HC: sambutan + absensi dirinya sendiri.
     * Periode absensi 20 s/d 19 (mengikuti periode gaji).
     */
    private function dashboardPribadi(Carbon $today, $respo)
    {
        $tgl = $today->toDateString();
        $namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $user = auth()->user();

        $kary = DB::table('m_kary as k')
            ->leftJoin('m_posisi as p', 'p.id', 'k.m_posisi_id')
            ->leftJoin('m_divisi as dv', 'dv.id', 'k.m_divisi_id')
            ->leftJoin('m_general as g', 'g.id', 'dv.name')
            ->leftJoin('m_branch as b', 'b.id', 'k.m_branch_id')
            ->where('k.id', $user->m_kary_id ?? 0)
            ->select('k.id', 'k.nama_lengkap', 'k.nama_panggilan', 'p.name as jabatan', DB::raw("coalesce(g.value, dv.name_old) as divisi"),
                'b.name as cabang', 'k.cuti_sisa_reguler', 'k.tgl_lahir')
            ->first();

        // Periode berjalan: tgl 20 bulan lalu s/d 19 bulan ini (atau 20 bulan ini s/d 19 bulan depan)
        $awal = $today->day >= 20 ? $today->copy()->day(20) : $today->copy()->subMonthNoOverflow()->day(20);
        $akhir = $awal->copy()->addMonthNoOverflow()->day(19);

        $data = [
            'akses' => 'pribadi',
            'tanggal' => $tgl,
            'hari' => $namaHari[$today->dayOfWeek],
            'karyawan' => [
                'nama' => trim((string) ($kary->nama_lengkap ?? $user->name ?? '')),
                'panggilan' => trim((string) ($kary->nama_panggilan ?? '')),
                'jabatan' => $kary->jabatan ?? null,
                'divisi' => $kary->divisi ?? null,
                'cabang' => $kary->cabang ?? null,
                'respo' => $respo ? trim($respo->name . ($respo->branch_name ? ' - ' . $respo->branch_name : '')) : null,
                'sisa_cuti' => $kary->cuti_sisa_reguler ?? null,
                'ulang_tahun_hari_ini' => $kary && $kary->tgl_lahir && Carbon::parse($kary->tgl_lahir)->format('m-d') === $today->format('m-d'),
            ],
            'periode' => ['awal' => $awal->toDateString(), 'akhir' => $akhir->toDateString()],
            'hari_ini' => null,
            'ringkasan' => ['hadir' => 0, 'telat' => 0, 'tanpa_pulang' => 0, 'cuti' => 0],
            'riwayat' => [],
        ];
        if (!$kary) return $data;

        // Presensi dalam periode + jam jadwal pada tanggal itu (penugasan terakhir yang start_date <= tanggal)
        $rows = DB::select("SELECT p.tanggal::text AS tanggal, p.checkin_time::text AS masuk, p.checkout_time::text AS pulang, p.status,
                    j.waktu_mulai::text AS jadwal_masuk, j.waktu_akhir::text AS jadwal_pulang
                FROM presensi_absensi p
                LEFT JOIN LATERAL (
                    SELECT h.waktu_mulai, h.waktu_akhir
                    FROM t_jadwal_kerja_d_n d
                    JOIN t_jadwal_kerja_d_hari_n h ON h.t_jadwal_kerja_n_id = d.t_jadwal_kerja_n_id
                     AND h.day = (ARRAY['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'])[extract(dow FROM p.tanggal)::int + 1]
                    WHERE d.m_kary_id = :kid AND d.start_date <= p.tanggal
                    ORDER BY d.start_date DESC, d.id DESC LIMIT 1) j ON true
                WHERE p.default_user_id = :uid AND p.tanggal BETWEEN :awal AND :akhir
                ORDER BY p.tanggal DESC",
            ['kid' => $kary->id, 'uid' => $user->id, 'awal' => $awal->toDateString(), 'akhir' => $tgl]);

        foreach ($rows as $r) {
            $r->telat = $r->masuk && $r->jadwal_masuk && $r->masuk > $r->jadwal_masuk;
        }
        $data['ringkasan']['hadir'] = count($rows);
        $data['ringkasan']['telat'] = count(array_filter($rows, fn($r) => $r->telat));
        $data['ringkasan']['tanpa_pulang'] = count(array_filter($rows, fn($r) => $r->status === 'WORKING' && $r->tanggal < $tgl));
        $data['ringkasan']['cuti'] = (int) (DB::selectOne("SELECT coalesce(sum(least(t.date_to, (:akhir)::date) - greatest(t.date_from, (:awal)::date) + 1), 0) AS n
                FROM t_cuti t WHERE t.m_kary_id = :kid AND t.status = 'APPROVED' AND t.date_from <= :akhir2 AND t.date_to >= :awal2",
            ['akhir' => $tgl, 'awal' => $awal->toDateString(), 'kid' => $kary->id, 'akhir2' => $tgl, 'awal2' => $awal->toDateString()])->n ?? 0);

        // Hari ini: presensi + jadwal
        $hariIni = collect($rows)->firstWhere('tanggal', $tgl);
        $jadwal = DB::selectOne("SELECT h.tipe_hari, h.waktu_mulai::text AS masuk, h.waktu_akhir::text AS pulang
                FROM t_jadwal_kerja_d_n d JOIN t_jadwal_kerja_d_hari_n h ON h.t_jadwal_kerja_n_id = d.t_jadwal_kerja_n_id AND h.day = :hari
                WHERE d.m_kary_id = :kid AND d.start_date <= :tgl ORDER BY d.start_date DESC, d.id DESC LIMIT 1",
            ['hari' => $namaHari[$today->dayOfWeek], 'kid' => $kary->id, 'tgl' => $tgl]);
        $libur = DB::table('m_libur_nasional')->where('tanggal', $tgl)->where('is_active', true)->value('desc');
        $data['hari_ini'] = [
            'masuk' => $hariIni->masuk ?? null,
            'pulang' => $hariIni->pulang ?? null,
            'telat' => (bool) ($hariIni->telat ?? false),
            'jadwal_masuk' => $jadwal->masuk ?? null,
            'jadwal_pulang' => $jadwal->pulang ?? null,
            'tipe_hari' => $libur ? 'LIBUR NASIONAL' : ($jadwal->tipe_hari ?? null),
            'keterangan_libur' => $libur,
        ];
        $data['riwayat'] = array_slice($rows, 0, 7);

        return $data;
    }
}
