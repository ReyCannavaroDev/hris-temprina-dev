<?php

namespace App\Models\CustomModels;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DB;

use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelType;

class m_kary extends \App\Models\BasicModels\m_kary
{
    private $helper;
    private $respo;
    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore("Helper");
        $this->respo = getCore("Respo");
        $this->joins = array_values(array_filter($this->joins, function ($join) {
            return $join !== "m_jam_kerja.id=m_kary.m_jam_kerja_id";
        }));

        if (app()->request->skip_m_kary_details) {
            $this->details = [];
        }
    }

    public $fileColumns = [
        /*file_column*/
    ];

    public $createAdditionalData = ["creator_id" => "auth:id"];
    public $updateAdditionalData = ["last_editor_id" => "auth:id"];

    public function default_users()
    {
        return $this->belongsTo(
            "App\Models\BasicModels\default_users",
            "id",
            "m_kary_id"
        );
    }

    public function m_standart_gaji_n()
    {
        return $this->hasMany(
            "App\Models\BasicModels\m_standart_gaji",
            "m_kary_id",
            "id"
        );
    }

    public function m_standart_gaji_latest()
    {
        return $this->hasOne(
            "App\Models\BasicModels\m_standart_gaji",
            "m_kary_id",
            "id"
        )->latestOfMany();
    }

    public function m_kary_det_jabatan(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\CustomModels\m_kary_det_jabatan::class, 'm_karyawan_id', 'id');
    }

    public function m_kary_det_jobdesc(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\CustomModels\m_kary_det_jobdesc::class, 'm_karyawan_id', 'id');
    }

    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        $kode = @$this->helper->generateNomor("KODE KARYAWAN");
        $nip = @$this->helper->generateNomor("KODE NIP KARYAWAN");
        @$arrayData['kode'] = null;

        $authUser = auth()->user();
        if (!$authUser) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if (strtolower((string) ($authUser->user_type ?? '')) !== 'admin') {
            $respoId = request('respo_id');
            if (empty($respoId)) {
                $respoId = \DB::table('default_users_respo')
                    ->where('default_users_id', $authUser->id)
                    ->where('is_active', true)
                    ->value('m_respo_id');
            }
            $menuIds = \DB::table('m_menu')
                ->whereIn('path', ['/m_os_kary', 'm_os_kary', '/m_karyawan', 'm_karyawan'])
                ->where('is_active', true)
                ->pluck('id');
            if ($menuIds->isNotEmpty()) {
                $roleIds = $respoId
                    ? \DB::table('m_respo_d')->where('m_respo_id', $respoId)->pluck('m_role_id')
                    : collect();
                $canCreate = $roleIds->isNotEmpty() && \DB::table('m_role_det')
                    ->whereIn('m_menu_id', $menuIds)
                    ->whereIn('m_role_id', $roleIds)
                    ->where('can_create', true)
                    ->exists();
                if (!$canCreate) {
                    return response()->json([
                        'message' => 'Anda tidak memiliki hak akses untuk mengunggah data karyawan OS.',
                    ], 403);
                }
            }
        }

        $userOsId = $authUser->m_os_id ?? null;
        if (!$userOsId && $authUser && !empty($authUser->m_kary_id)) {
            $userOsId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }
        if (!empty($userOsId)) {
            $arrayData['m_company_outsourcing_id'] = $userOsId;
        }

        if (empty($arrayData['atasan_id'])) {
            try {
                $divisiId = $arrayData['m_divisi_id'] ?? null;
                $branchId = $arrayData['m_branch_id'] ?? null;
                $subcompId = $arrayData['m_subcomp_id'] ?? null;
                $compId = $arrayData['m_comp_id'] ?? null;
                $posisiId = $arrayData['m_posisi_id'] ?? null;

                $mySeq = 0;
                if ($posisiId) {
                    $mySeq = \DB::table('m_level_posisi_d as ld')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where('ld.m_posisi_id', $posisiId)
                        ->value('l.sequence') ?? 0;
                }

                $findAtasan = function ($field, $val) use ($mySeq) {
                    if (!$val) return null;
                    return \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where("m_kary.{$field}", $val)
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>', $mySeq)
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                };

                // 1. Cek Divisi
                $atasan = $findAtasan('m_divisi_id', $divisiId);
                // 2. Jika di divisi tidak ada, cek Cabang (prioritas 1 divisi atau Pimpinan Cabang/OM)
                if (!$atasan && $branchId) {
                    $atasan = \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->join('m_posisi as p', 'p.id', '=', 'm_kary.m_posisi_id')
                        ->where('m_kary.m_branch_id', $branchId)
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>', $mySeq)
                        ->when($karyId, function ($q) use ($karyId) {
                            $q->where('m_kary.id', '!=', $karyId);
                        })
                        ->where(function($q) use ($divisiId) {
                            if ($divisiId) $q->where('m_kary.m_divisi_id', $divisiId);
                            $q->orWhereRaw("LOWER(p.name) ~* 'operational manager|\\bom\\b|kepala cabang'");
                        })
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                }
                // 3. Jika di cabang tidak ada, cek SUB
                if (!$atasan) $atasan = $findAtasan('m_subcomp_id', $subcompId);
                // 4. Jika di SUB tidak ada, cek SBU
                if (!$atasan) $atasan = $findAtasan('m_comp_id', $compId);
                // 5. Pejabat Holding level >= 5
                if (!$atasan) {
                    $atasan = \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>=', 5)
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                }

                if ($atasan) {
                    $arrayData['atasan_id'] = $atasan->id;
                }
            } catch (\Throwable $e) {
            }
        }

        if (isset($arrayData['sisa_cuti_reguler']) && !isset($arrayData['cuti_sisa_reguler'])) {
            $arrayData['cuti_sisa_reguler'] = $arrayData['sisa_cuti_reguler'];
        }
        if (!isset($arrayData['cuti_sisa_reguler']) && isset($arrayData['cuti_jatah_reguler'])) {
            $arrayData['cuti_sisa_reguler'] = $arrayData['cuti_jatah_reguler'];
        }
        if (empty($arrayData['exp_date_cuti'])) {
            $arrayData['exp_date_cuti'] = Carbon::now()->endOfYear()->toDateString();
        }

        $newArrayData = array_merge($arrayData, [
            "nip" => $arrayData["nip"] ?? '0' . $nip,
            "kode" => $kode,
            "no_registrasi" => $arrayData["no_registrasi"] ?? substr($kode, -10),
        ]);
        return [
            "model" => $model,
            "data" => $newArrayData,
            // "errors" => ['error1']
        ];
    }

    public function createAfter($model, $arrayData, $metaData, $id = null)
    {
        $karyId = $id ?? $model->id ?? null;
        $this->syncKaryawanJabatan($karyId);

        $refId = $model->ref_id ?? $arrayData['ref_id'] ?? null;
        if ($refId) {
            try {
                \DB::table('t_pelamar')->where('id', $refId)->update(['status' => 'DITERIMA']);
                $hasilTesList = \DB::table('t_hasil_tes')->where('t_pelamar_id', $refId)->get();
                foreach ($hasilTesList as $ht) {
                    \DB::table('t_hasil_tes')->where('id', $ht->id)->update(['status' => 'DITERIMA']);
                    if (!empty($ht->t_loker_id)) {
                        \App\Models\CustomModels\t_loker::updateStatusLoker($ht->t_loker_id);
                    }
                }
            } catch (\Throwable $e) {
                \Log::error("Error sync status pelamar/hasil_tes in createAfter: " . $e->getMessage());
            }
        }

        if ($karyId) {
            try {
                \DB::table('m_kary')->where('id', $karyId)->update(['is_sync' => false]);
                \DB::table('default_users')->where('m_kary_id', $karyId)->update(['is_sync' => false]);

                // Sinkronkan presensi_lokasi_default_id dengan m_kary_d_lokasi agar lokasi lama tidak nyangkut
                $detailLokasiIds = \DB::table('m_kary_d_lokasi')
                    ->where('m_kary_id', $karyId)
                    ->pluck('presensi_lokasi_id')
                    ->filter()
                    ->values()
                    ->toArray();
                if (!empty($detailLokasiIds)) {
                    $currentDefault = \DB::table('m_kary')->where('id', $karyId)->value('presensi_lokasi_default_id');
                    if (empty($currentDefault) || !in_array((int)$currentDefault, array_map('intval', $detailLokasiIds), true)) {
                        \DB::table('m_kary')->where('id', $karyId)->update([
                            'presensi_lokasi_default_id' => $detailLokasiIds[0],
                        ]);
                    }
                } elseif (array_key_exists('m_kary_d_lokasi', $arrayData) || request()->has('m_kary_d_lokasi')) {
                    \DB::table('m_kary')->where('id', $karyId)->update([
                        'presensi_lokasi_default_id' => null,
                    ]);
                }
            } catch (\Throwable $e) {}
            self::syncSisaCuti($karyId);
        }

        return [
            "model" => $model,
            "data" => $arrayData,
        ];
    }

    public function updateBefore($model, $arrayData, $metaData, $id = null)
    {
        $arrayData['is_sync'] = false;
        if (isset($arrayData['sisa_cuti_reguler']) && !isset($arrayData['cuti_sisa_reguler'])) {
            $arrayData['cuti_sisa_reguler'] = $arrayData['sisa_cuti_reguler'];
        }
        $karyIdForFix = $id ?? $arrayData['id'] ?? null;
        if ($karyIdForFix) {
            try {
                \DB::table('m_kary')->where('id', $karyIdForFix)->update(['is_sync' => false]);
                \DB::table('default_users')->where('m_kary_id', $karyIdForFix)->update(['is_sync' => false]);
            } catch (\Throwable $e) {}
        }

        $authUser = auth()->user();
        if (!$authUser) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if (strtolower((string) ($authUser->user_type ?? '')) !== 'admin') {
            $respoId = request('respo_id');
            if (empty($respoId)) {
                $respoId = \DB::table('default_users_respo')
                    ->where('default_users_id', $authUser->id)
                    ->where('is_active', true)
                    ->value('m_respo_id');
            }
            $menuIds = \DB::table('m_menu')
                ->whereIn('path', ['/m_os_kary', 'm_os_kary', '/m_karyawan', 'm_karyawan'])
                ->where('is_active', true)
                ->pluck('id');
            if ($menuIds->isNotEmpty()) {
                $roleIds = $respoId
                    ? \DB::table('m_respo_d')->where('m_respo_id', $respoId)->pluck('m_role_id')
                    : collect();
                $canCreate = $roleIds->isNotEmpty() && \DB::table('m_role_det')
                    ->whereIn('m_menu_id', $menuIds)
                    ->whereIn('m_role_id', $roleIds)
                    ->where('can_create', true)
                    ->exists();
                if (!$canCreate) {
                    return response()->json([
                        'message' => 'Anda tidak memiliki hak akses untuk mengunggah data karyawan OS.',
                    ], 403);
                }
            }
        }

        $userOsId = $authUser->m_os_id ?? null;
        if (!$userOsId && $authUser && !empty($authUser->m_kary_id)) {
            $userOsId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }
        if (!empty($userOsId)) {
            $currentKary = $karyIdForFix ? \DB::table('m_kary')->where('id', $karyIdForFix)->first() : null;
            if ($currentKary && !empty($currentKary->m_company_outsourcing_id) && $currentKary->m_company_outsourcing_id != $userOsId) {
                return ["errors" => ["Anda tidak memiliki izin mengubah data karyawan milik PT Outsource lain."]];
            }
            $arrayData['m_company_outsourcing_id'] = $userOsId;
        }

        if (empty($arrayData['atasan_id'])) {
            try {
                $divisiId = $arrayData['m_divisi_id'] ?? null;
                $branchId = $arrayData['m_branch_id'] ?? null;
                $subcompId = $arrayData['m_subcomp_id'] ?? null;
                $compId = $arrayData['m_comp_id'] ?? null;
                $karyId = $id ?? $arrayData['id'] ?? null;
                $posisiId = $arrayData['m_posisi_id'] ?? null;

                $mySeq = 0;
                if ($posisiId) {
                    $mySeq = \DB::table('m_level_posisi_d as ld')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where('ld.m_posisi_id', $posisiId)
                        ->value('l.sequence') ?? 0;
                }

                $findAtasan = function ($field, $val) use ($mySeq, $karyId) {
                    if (!$val) return null;
                    return \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where("m_kary.{$field}", $val)
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>', $mySeq)
                        ->when($karyId, function ($q) use ($karyId) {
                            $q->where('m_kary.id', '!=', $karyId);
                        })
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                };

                // 1. Cek Divisi
                $atasan = $findAtasan('m_divisi_id', $divisiId);
                // 2. Jika di divisi tidak ada, cek Cabang (prioritas 1 divisi atau Pimpinan Cabang/OM)
                if (!$atasan && $branchId) {
                    $atasan = \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->join('m_posisi as p', 'p.id', '=', 'm_kary.m_posisi_id')
                        ->where('m_kary.m_branch_id', $branchId)
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>', $mySeq)
                        ->when($karyId, function ($q) use ($karyId) {
                            $q->where('m_kary.id', '!=', $karyId);
                        })
                        ->where(function($q) use ($divisiId) {
                            if ($divisiId) $q->where('m_kary.m_divisi_id', $divisiId);
                            $q->orWhereRaw("LOWER(p.name) ~* 'operational manager|\\bom\\b|kepala cabang'");
                        })
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                }
                // 3. Jika di cabang tidak ada, cek SUB
                if (!$atasan) $atasan = $findAtasan('m_subcomp_id', $subcompId);
                // 4. Jika di SUB tidak ada, cek SBU
                if (!$atasan) $atasan = $findAtasan('m_comp_id', $compId);
                // 5. Pejabat Holding level >= 5
                if (!$atasan) {
                    $atasan = \DB::table('m_kary')
                        ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                        ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                        ->where('m_kary.is_active', true)
                        ->where('l.sequence', '>=', 5)
                        ->when($karyId, function ($q) use ($karyId) {
                            $q->where('m_kary.id', '!=', $karyId);
                        })
                        ->orderBy('l.sequence', 'asc')
                        ->select('m_kary.id')
                        ->first();
                }

                if ($atasan) {
                    $arrayData['atasan_id'] = $atasan->id;
                }
            } catch (\Throwable $e) {
            }
        }

        // FIX: Pastikan is_active tidak pernah null (mencegah NOT NULL violation di PostgreSQL)
        $karyIdForFix = $id ?? $arrayData['id'] ?? null;
        if (array_key_exists('is_active', $arrayData)) {
            $rawIsActive = $arrayData['is_active'];
            $finalIsActive = true;
            
            if ($rawIsActive === null || $rawIsActive === '') {
                // Jika null/kosong, ambil nilai lama dari DB
                if ($karyIdForFix) {
                    $existing = \DB::table('m_kary')->where('id', $karyIdForFix)->value('is_active');
                    $finalIsActive = ($existing !== null) ? (bool) $existing : true;
                }
            } else {
                // Konversi apapun ke boolean murni
                if (is_string($rawIsActive)) {
                    $finalIsActive = filter_var($rawIsActive, FILTER_VALIDATE_BOOLEAN);
                } else {
                    $finalIsActive = (bool) $rawIsActive;
                }
            }

            // HACK: Update manual ke DB dan HAPUS dari arrayData
            // Ini untuk mencegah generator core me-reset false menjadi null!
            if ($karyIdForFix) {
                \DB::table('m_kary')->where('id', $karyIdForFix)->update(['is_active' => $finalIsActive]);

                // Sinkronisasi status akun user (default_users)
                // Jika status karyawan di-set Inactive (false), akun user terkait langsung dinonaktifkan
                // sehingga tidak bisa login ke dalam sistem HRIS.
                \DB::table('default_users')->where('m_kary_id', $karyIdForFix)->update(['is_active' => $finalIsActive]);
            }
            unset($arrayData['is_active']);
        }

        return [
            "model" => $model,
            "data" => $arrayData,
        ];
    }

    public function deleteBefore($model, $arrayData, $metaData, $id = null)
    {
        $delId = (is_object($model) ? ($model->id ?? null) : null)
              ?? (is_numeric($model) ? $model : null)
              ?? $id
              ?? app()->request->id
              ?? app()->request->route('id')
              ?? null;

        if ($delId) {
            $this->hapusAkunUserTerkait($delId);
        }
        return [
            "model" => $model,
            "data" => $arrayData
        ];
    }

    private function hapusAkunUserTerkait($karyId)
    {
        if (!$karyId)
            return;

        try {
            // Opsi 1 (Soft Delete / Inactive):
            // Saat karyawan dihapus, akun usernya hanya di-set is_active = false dan m_kary_id = null.
            // Akun otomatis terkunci tidak bisa login lagi, sedangkan seluruh riwayat historis
            // (presensi, approval, log, dll) tetap aman dan tidak melanggar foreign key constraint.
            \DB::table('default_users')->where('m_kary_id', $karyId)->update([
                'is_active' => false,
                'm_kary_id' => null,
            ]);
        } catch (\Throwable $e) {
            // Silently ignore agar proses delete karyawan tetap berjalan lancar
        }
    }

    public function updateAfter($model, $arrayData, $metaData, $id = null)
    {
        $karyId = $id ?? $model->id ?? null;
        $this->syncKaryawanJabatan($karyId);

        if ($karyId) {
            try {
                \DB::table('m_kary')->where('id', $karyId)->update(['is_sync' => false]);
                \DB::table('default_users')->where('m_kary_id', $karyId)->update(['is_sync' => false]);

                // Sinkronkan presensi_lokasi_default_id dengan m_kary_d_lokasi agar lokasi lama tidak nyangkut
                $detailLokasiIds = \DB::table('m_kary_d_lokasi')
                    ->where('m_kary_id', $karyId)
                    ->pluck('presensi_lokasi_id')
                    ->filter()
                    ->values()
                    ->toArray();
                if (!empty($detailLokasiIds)) {
                    $currentDefault = \DB::table('m_kary')->where('id', $karyId)->value('presensi_lokasi_default_id');
                    if (empty($currentDefault) || !in_array((int)$currentDefault, array_map('intval', $detailLokasiIds), true)) {
                        \DB::table('m_kary')->where('id', $karyId)->update([
                            'presensi_lokasi_default_id' => $detailLokasiIds[0],
                        ]);
                    }
                } elseif (array_key_exists('m_kary_d_lokasi', $arrayData) || request()->has('m_kary_d_lokasi')) {
                    \DB::table('m_kary')->where('id', $karyId)->update([
                        'presensi_lokasi_default_id' => null,
                    ]);
                }
            } catch (\Throwable $e) {}
            self::syncSisaCuti($karyId);
        }

        if (@$arrayData["m_dir_id"]) {
            default_users::where("m_kary_id", $karyId)->update([
                "m_dir_id" => $arrayData["m_dir_id"],
            ]);
        }

        if (array_key_exists('is_active', $arrayData)) {
            $userActive = filter_var($arrayData['is_active'], FILTER_VALIDATE_BOOLEAN);
            default_users::where("m_kary_id", $karyId)->update([
                "is_active" => $userActive,
            ]);
        }

        return [
            "model" => $model,
            "data" => array_merge($arrayData, [
                "is_sync" => false,
            ]),
        ];
    }

    public function onRetrieved($model)
    {
        if (!empty($model->id)) {
            try {
                if (isset($model->m_kary_det_jabatan) && is_iterable($model->m_kary_det_jabatan)) {
                    foreach ($model->m_kary_det_jabatan as $jabatan) {
                        if (!empty($jabatan->m_posisi_id)) {
                            $lvl = \DB::table('m_level_posisi_d as lpd')
                                ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                                ->where('lpd.m_posisi_id', $jabatan->m_posisi_id)
                                ->select('lp.sequence', 'lp.level_name')
                                ->first();
                            if ($lvl) {
                                $jabatan->level_name = $lvl->level_name;
                                $jabatan->sequence = $lvl->sequence;
                            }
                            $posName = \DB::table('m_posisi')->where('id', $jabatan->m_posisi_id)->value('name');
                            if ($posName) {
                                $jabatan->posisi_name = $posName;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {}
        }
    }

    // Public: dipanggil juga dari m_kary_det_jabatan setelah baris detail disimpan/dihapus,
    // karena core menyimpan detail SETELAH updateAfter m_kary (kalau hanya dari sini, yang terbaca masih jabatan lama).
    public function syncKaryawanJabatan($karyId)
    {
        if (!$karyId)
            return;

        // 1. Sinkronkan foreign key m_kary_id dan m_karyawan_id di detail jabatan & jobdesc
        \DB::table('m_kary_det_jabatan')
            ->where('m_karyawan_id', $karyId)
            ->whereNull('m_kary_id')
            ->update(['m_kary_id' => $karyId]);

        \DB::table('m_kary_det_jabatan')
            ->where('m_kary_id', $karyId)
            ->whereNull('m_karyawan_id')
            ->update(['m_karyawan_id' => $karyId]);

        \DB::table('m_kary_det_jobdesc')
            ->where('m_karyawan_id', $karyId)
            ->whereNull('m_kary_id')
            ->update(['m_kary_id' => $karyId]);

        \DB::table('m_kary_det_jobdesc')
            ->where('m_kary_id', $karyId)
            ->whereNull('m_karyawan_id')
            ->update(['m_karyawan_id' => $karyId]);

        // 2. Sinkronkan ke tabel induk m_kary (posisi, comp, subcomp, branch, divisi)
        $primaryJabatan = \DB::table('m_kary_det_jabatan')
            ->where(function ($q) use ($karyId) {
                $q->where('m_kary_id', $karyId)->orWhere('m_karyawan_id', $karyId);
            })
            ->where('is_active', true)
            ->orderByRaw('COALESCE(is_primary, false) DESC')
            ->orderBy('id', 'desc')
            ->first();

        if ($primaryJabatan && !empty($primaryJabatan->m_posisi_id)) {
            \DB::table('m_kary')->where('id', $karyId)->update([
                'm_posisi_id' => $primaryJabatan->m_posisi_id,
                'm_comp_id' => $primaryJabatan->m_comp_id ?? \DB::raw('m_comp_id'),
                'm_subcomp_id' => $primaryJabatan->m_subcomp_id ?? \DB::raw('m_subcomp_id'),
                'm_branch_id' => $primaryJabatan->m_branch_id ?? \DB::raw('m_branch_id'),
                'm_divisi_id' => $primaryJabatan->m_divisi_id ?? \DB::raw('m_divisi_id'),
            ]);
        }
    }

    public function transformRowData(array $row)
    {
        $object = [];
        $karyId = $row['id'] ?? null;

        if ($karyId) {
            // 1. Auto-heal foreign keys di database agar m_kary_id dan m_karyawan_id terisi
            try {
                \DB::table('m_kary_det_jabatan')
                    ->where('m_karyawan_id', $karyId)
                    ->whereNull('m_kary_id')
                    ->update(['m_kary_id' => $karyId]);

                \DB::table('m_kary_det_jabatan')
                    ->where('m_kary_id', $karyId)
                    ->whereNull('m_karyawan_id')
                    ->update(['m_karyawan_id' => $karyId]);
            } catch (\Throwable $e) {
            }

            // 2. Selalu pastikan m_kary_det_jabatan terisi jika ada data di database
            try {
                $detJabatan = \DB::table('m_kary_det_jabatan')
                    ->where(function ($q) use ($karyId) {
                        $q->where('m_kary_id', $karyId)
                            ->orWhere('m_karyawan_id', $karyId);
                    })
                    ->get();

                if ($detJabatan->isNotEmpty()) {
                    $jabatanList = json_decode(json_encode($detJabatan), true);
                    foreach ($jabatanList as &$jab) {
                        if (empty($jab['m_company_id']) && !empty($jab['m_subcomp_id'])) {
                            try {
                                $subcomp = \DB::table('m_subcomp')->where('id', $jab['m_subcomp_id'])->first();
                                $jab['m_company_id'] = $subcomp ? ($subcomp->m_company_id ?? $subcomp->company_id ?? null) : null;
                            } catch (\Throwable $e) {
                            }
                        }

                        if (!empty($jab['m_posisi_id'])) {
                            try {
                                $pos = \DB::table('m_posisi')->where('id', $jab['m_posisi_id'])->first();
                                $jab['jabatan'] = $pos->name ?? $pos->posisi_name ?? null;

                                $lvl = \DB::table('m_level_posisi_d as lpd')
                                    ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                                    ->where('lpd.m_posisi_id', $jab['m_posisi_id'])
                                    ->select('lp.sequence', 'lp.level_name')
                                    ->first();
                                if ($lvl) {
                                    $jab['level'] = $lvl->sequence ?? 1;
                                    $jab['level_name'] = $lvl->level_name ?? null;
                                } else {
                                    $jab['level'] = 1;
                                }
                            } catch (\Throwable $e) {
                            }
                        }

                        if (!empty($jab['m_divisi_id'])) {
                            try {
                                $div = \DB::table('m_divisi')->where('id', $jab['m_divisi_id'])->first();
                                $jab['nama_divisi'] = $div->name ?? null;
                                $jab['parent_id'] = $div->parent_id ?? null;
                            } catch (\Throwable $e) {
                            }
                        }
                    }
                    unset($jab);
                    $row['m_kary_det_jabatan'] = $jabatanList;
                    $object['m_kary_det_jabatan'] = $row['m_kary_det_jabatan'];
                }
            } catch (\Throwable $e) {
            }

            // 3. Hal yang sama untuk jobdesc
            try {
                $detJobdesc = \DB::table('m_kary_det_jobdesc')
                    ->where(function ($q) use ($karyId) {
                        $q->where('m_kary_id', $karyId)
                            ->orWhere('m_karyawan_id', $karyId);
                    })
                    ->get();

                if ($detJobdesc->isNotEmpty()) {
                    $row['m_kary_det_jobdesc'] = json_decode(json_encode($detJobdesc), true);
                    $object['m_kary_det_jobdesc'] = $row['m_kary_det_jobdesc'];
                }
            } catch (\Throwable $e) {
            }
        }

        if (app()->request->detail) {
            // $data = \DB::select("select public.employee_attendance(?,?)",[Date('Y-m-d'),$row['id'] ??0]);
            // $data = json_decode($data[0]->employee_attendance);
            $data = $this->infoCuti($row["id"]);
            $object["info_cuti"] = $data;
            if (isset($data["sisa_cuti_reguler"])) {
                $object["cuti_sisa_reguler"] = $data["sisa_cuti_reguler"];
                $object["sisa_cuti_reguler"] = $data["sisa_cuti_reguler"];
                $object["sisa_cuti_tahun_lalu"] = $data["sisa_cuti_tahun_lalu"];
            }

            $jadwal_kerja = \DB::table("t_jadwal_kerja as t")
                ->selectRaw("t.*")
                ->join("m_general as g", "g.id", "t.tipe_jam_kerja_id")
                ->where("t.tipe_jam_kerja_id", $row["tipe_jam_kerja_id"])
                ->where("status", "POSTED")
                ->first();
            $object["jadwal_kerja"] = $jadwal_kerja;
        } else {
            if (!isset($row['cuti_sisa_reguler']) || $row['cuti_sisa_reguler'] === null) {
                $object['cuti_sisa_reguler'] = $row['cuti_jatah_reguler'] ?? 12;
            }
            $object['sisa_cuti_reguler'] = $object['cuti_sisa_reguler'] ?? ($row['cuti_sisa_reguler'] ?? 12);
        }
        $jadwalStatus = $karyId ? $this->resolveJadwalKerjaStatus($karyId) : [
            'has_jadwal' => false,
            'label' => null,
            'nomor' => null,
            'start_date' => null,
            'jadwal_d_id' => null,
            'jadwal_n_id' => null,
        ];
        $object["has_jadwal_kerja"] = $jadwalStatus['has_jadwal'];
        $object["jadwal_kerja_label"] = $jadwalStatus['label'];
        $object["jadwal_kerja_nomor"] = $jadwalStatus['nomor'];
        $object["jadwal_kerja_start_date"] = $jadwalStatus['start_date'];

        $object["nomor_ktp"] =
            \DB::table("m_kary_det_kartu")
                ->where("m_kary_id", $row["id"] ?? 0)
                ->value("ktp_no") ?? null;

        return array_merge($row, $object);
    }

    /**
     * Ambil status jadwal kerja aktif karyawan dari t_jadwal_kerja_d_n (sumber menu t_jadwal_kerja_kary).
     */
    private function resolveJadwalKerjaStatus($karyId)
    {
        $empty = [
            'has_jadwal' => false,
            'label' => null,
            'nomor' => null,
            'start_date' => null,
            'jadwal_d_id' => null,
            'jadwal_n_id' => null,
        ];

        if (!$karyId) {
            return $empty;
        }

        try {
            $today = Carbon::now()->toDateString();
            $jadwal = \DB::table('t_jadwal_kerja_d_n as d')
                ->join('t_jadwal_kerja_n as n', 'n.id', '=', 'd.t_jadwal_kerja_n_id')
                ->where('d.m_kary_id', $karyId)
                ->whereRaw("UPPER(COALESCE(d.status, '')) IN ('AKTIF', 'ACTIVE')")
                ->orderByRaw("CASE WHEN d.start_date IS NULL OR DATE(d.start_date) <= ? THEN 0 ELSE 1 END ASC", [$today])
                ->orderByDesc('d.start_date')
                ->orderByDesc('d.id')
                ->select(
                    'd.id as jadwal_d_id',
                    'd.t_jadwal_kerja_n_id as jadwal_n_id',
                    'd.start_date',
                    'n.nomor',
                    'n.keterangan'
                )
                ->first();

            if (!$jadwal) {
                return $empty;
            }

            $label = trim((string)($jadwal->keterangan ?: $jadwal->nomor ?: 'Terjadwal'));
            return [
                'has_jadwal' => true,
                'label' => $label,
                'nomor' => $jadwal->nomor ?? null,
                'start_date' => $jadwal->start_date ?? null,
                'jadwal_d_id' => $jadwal->jadwal_d_id ?? null,
                'jadwal_n_id' => $jadwal->jadwal_n_id ?? null,
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /**
     * Endpoint status jadwal kerja aktif untuk Form Karyawan.
     */
    public function custom_jadwal_status()
    {
        $kary_id = app()->request->m_kary_id;
        if (!$kary_id) {
            return $this->helper->customResponse("Data karyawan tidak ditemukan", 404);
        }

        return $this->helper->customResponse("OK", 200, $this->resolveJadwalKerjaStatus($kary_id));
    }

    /**
     * Download template Excel untuk import massal karyawan OS (m_os_kary).
     */
    public function public_download_template_os($req = null)
    {
        $headers = [
            "No. KTP (NIK)",
            "NIP",
            "Nama Depan",
            "Nama Belakang",
            "Jenis Kelamin",
            "Tempat Lahir",
            "Tanggal Lahir",
            "No. Telepon",
            "Alamat Asli",
            "Cabang",
            "Status Karyawan OS",
            "PT Outsourcing",
            "Tanggal Masuk",
            "Posisi",
        ];

        $sampleGender = 'Laki-Laki';
        $sampleCabang = '';
        $sampleStatusOs = '';
        $samplePtOs = '';
        $samplePosisi = '';
        try {
            $sampleGender = \DB::table('m_general')
                ->where('group', 'JENIS KELAMIN')
                ->where('is_active', true)
                ->orderBy('id')
                ->value('value') ?: 'Laki-Laki';
            $sampleCabang = \DB::table('m_branch')
                ->where('is_active', true)
                ->orderBy('id')
                ->value('name') ?: '';
            $sampleStatusOs = \DB::table('m_general')
                ->where('group', 'STATUS KARYAWAN OUTSOURCE')
                ->where('is_active', true)
                ->orderBy('id')
                ->value('value') ?: '';
            $samplePtOs = \DB::table('m_company_outsourcing')
                ->where('is_active', true)
                ->orderBy('id')
                ->value('name') ?: '';
            $samplePosisi = \DB::table('m_posisi')
                ->where('is_active', true)
                ->orderBy('id')
                ->value('name') ?: '';
        } catch (\Throwable $e) {
        }

        $sampleRows = [
            [
                "3515010101990001",
                "",
                "Budi",
                "Santoso",
                $sampleGender,
                "Sidoarjo",
                "1999-01-01",
                "081234567890",
                "Jl. Contoh No. 1",
                $sampleCabang,
                $sampleStatusOs,
                $samplePtOs,
                date('Y-m-d'),
                $samplePosisi,
            ],
        ];

        $fileName = "Format_Import_Karyawan_OS.xlsx";

        if (class_exists('\Maatwebsite\Excel\Facades\Excel')) {
            return Excel::download(
                new class (collect($sampleRows), $headers) implements
                    FromCollection,
                    WithHeadings,
                    \Maatwebsite\Excel\Concerns\ShouldAutoSize {
                    protected $data;
                    protected $headings;

                    public function __construct($data, $headings)
                    {
                        $this->data = $data;
                        $this->headings = $headings;
                    }

                    public function collection()
                    {
                        return $this->data;
                    }

                    public function headings(): array
                    {
                        return $this->headings;
                    }
                },
                $fileName,
                ExcelType::XLSX
            );
        }

        $callback = function () use ($sampleRows, $headers) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $headers);
            foreach ($sampleRows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=Format_Import_Karyawan_OS.csv",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0",
        ]);
    }

    public function custom_download_template_os($req = null)
    {
        return $this->public_download_template_os($req);
    }

    private function parseExcelDateValue($val)
    {
        if ($val === null || $val === '') {
            return ['ok' => true, 'value' => null];
        }

        try {
            if (is_numeric($val) && class_exists('\PhpOffice\PhpSpreadsheet\Shared\Date')) {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val);
                return ['ok' => true, 'value' => $dt->format('Y-m-d')];
            }

            $raw = trim((string) $val);
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
                try {
                    $dt = Carbon::createFromFormat($fmt, $raw);
                    if ($dt && $dt->format($fmt) === $raw) {
                        return ['ok' => true, 'value' => $dt->format('Y-m-d')];
                    }
                } catch (\Throwable $e) {
                }
            }

            return ['ok' => true, 'value' => Carbon::parse($raw)->format('Y-m-d')];
        } catch (\Throwable $e) {
            return ['ok' => false, 'value' => null];
        }
    }

    /**
     * Upload & import massal karyawan OS dari file Excel/CSV (validasi duplikat NIK & multi-tenant PT OS).
     */
    public function custom_upload_os_excel($req)
    {
        $validator = \Validator::make($req->all(), [
            "file" => "required|mimes:xls,xlsx,csv,txt",
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Format file tidak valid. Gunakan file .xlsx, .xls, atau .csv.',
            ], 422);
        }

        try {
            $collection = Excel::toCollection(null, $req->file('file'));
            $sheetRows = $collection[0] ?? collect();
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
            ], 422);
        }

        $authUser = auth()->user();
        if (!$authUser) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if (strtolower((string) ($authUser->user_type ?? '')) !== 'admin') {
            $respoId = request('respo_id');
            if (empty($respoId)) {
                $respoId = \DB::table('default_users_respo')
                    ->where('default_users_id', $authUser->id)
                    ->where('is_active', true)
                    ->value('m_respo_id');
            }
            $menuIds = \DB::table('m_menu')
                ->whereIn('path', ['/m_os_kary', 'm_os_kary', '/m_karyawan', 'm_karyawan'])
                ->where('is_active', true)
                ->pluck('id');
            if ($menuIds->isNotEmpty()) {
                $roleIds = $respoId
                    ? \DB::table('m_respo_d')->where('m_respo_id', $respoId)->pluck('m_role_id')
                    : collect();
                $canCreate = $roleIds->isNotEmpty() && \DB::table('m_role_det')
                    ->whereIn('m_menu_id', $menuIds)
                    ->whereIn('m_role_id', $roleIds)
                    ->where('can_create', true)
                    ->exists();
                if (!$canCreate) {
                    return response()->json([
                        'message' => 'Anda tidak memiliki hak akses untuk mengunggah data karyawan OS.',
                    ], 403);
                }
            }
        }

        $userOsId = $authUser->m_os_id ?? null;
        if (!$userOsId && $authUser && !empty($authUser->m_kary_id)) {
            $userOsId = \DB::table('m_kary')
                ->where('id', $authUser->m_kary_id)
                ->value('m_company_outsourcing_id');
        }

        $branches = \DB::table('m_branch as b')
            ->leftJoin('m_subcomp as sc', 'sc.id', '=', 'b.m_subcomp_id')
            ->where('b.is_active', true)
            ->select('b.id', 'b.name', 'b.m_subcomp_id', 'sc.m_comp_id')
            ->get();
        $branchByName = [];
        $branchById = [];
        foreach ($branches as $b) {
            $branchByName[strtolower(trim((string) $b->name))] = $b;
            $branchById[(int) $b->id] = $b;
        }

        $genderRows = \DB::table('m_general')
            ->where('group', 'JENIS KELAMIN')
            ->where('is_active', true)
            ->select('id', 'value')
            ->get();
        $genderMap = [];
        foreach ($genderRows as $g) {
            $val = strtolower(trim((string) $g->value));
            $genderMap[$val] = $g->id;
            if (str_contains($val, 'laki')) {
                $genderMap['l'] = $g->id;
            } elseif (str_contains($val, 'perempuan') || str_contains($val, 'wanita')) {
                $genderMap['p'] = $g->id;
            }
        }

        $statusOsRows = \DB::table('m_general')
            ->where('group', 'STATUS KARYAWAN OUTSOURCE')
            ->where('is_active', true)
            ->orderBy('id')
            ->select('id', 'value')
            ->get();
        $statusOsMap = [];
        $defaultStatusOsId = null;
        foreach ($statusOsRows as $st) {
            if ($defaultStatusOsId === null) {
                $defaultStatusOsId = $st->id;
            }
            $statusOsMap[strtolower(trim((string) $st->value))] = $st->id;
        }

        $ptOsRows = \DB::table('m_company_outsourcing')
            ->where('is_active', true)
            ->select('id', 'name')
            ->get();
        $ptOsMap = [];
        foreach ($ptOsRows as $pt) {
            $ptOsMap[strtolower(trim((string) $pt->name))] = $pt->id;
        }

        $posisiRows = \DB::table('m_posisi')
            ->where('is_active', true)
            ->select('id', 'name')
            ->get();
        $posisiMap = [];
        foreach ($posisiRows as $pos) {
            $posisiMap[strtolower(trim((string) $pos->name))] = $pos;
        }
        $posisiLevelMap = [];
        try {
            $lvlRows = \DB::table('m_level_posisi_d as ld')
                ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                ->select('ld.m_posisi_id', 'l.level_name', 'l.sequence')
                ->get();
            foreach ($lvlRows as $lr) {
                $posisiLevelMap[(int) $lr->m_posisi_id] = $lr;
            }
        } catch (\Throwable $e) {
        }

        $existingNiks = [];
        foreach (\DB::table('m_kary')->whereNotNull('nik')->pluck('nik') as $n) {
            $key = trim((string) $n);
            if ($key !== '') {
                $existingNiks[$key] = true;
            }
        }
        foreach (\DB::table('m_kary_det_kartu')->whereNotNull('ktp_no')->pluck('ktp_no') as $n) {
            $key = trim((string) $n);
            if ($key !== '') {
                $existingNiks[$key] = true;
            }
        }

        $reqBranchId = request('m_branch_id');
        $fallbackBranch = (!empty($reqBranchId) && is_numeric($reqBranchId)) ? ($branchById[(int) $reqBranchId] ?? null) : null;
        $reqSubcompId = request('m_subcomp_id');
        $fallbackSubcompId = (!empty($reqSubcompId) && is_numeric($reqSubcompId)) ? (int) $reqSubcompId : null;

        $seenInFile = [];
        $preparedRows = [];
        $errors = [];

        foreach ($sheetRows as $index => $rawRow) {
            if ($index === 0) {
                continue;
            }
            $row = is_array($rawRow) ? $rawRow : $rawRow->toArray();
            $nonEmpty = array_filter($row, fn($cell) => trim((string) $cell) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $excelRow = $index + 1;
            $nik = preg_replace('/\s+/', '', trim((string) ($row[0] ?? '')));
            $nipInput = trim((string) ($row[1] ?? ''));
            $namaDepan = trim((string) ($row[2] ?? ''));
            $namaBelakang = trim((string) ($row[3] ?? ''));
            $jkText = strtolower(trim((string) ($row[4] ?? '')));
            $tempatLahir = trim((string) ($row[5] ?? ''));
            $tglLahirParsed = $this->parseExcelDateValue($row[6] ?? null);
            $noTlp = trim((string) ($row[7] ?? ''));
            $alamatAsli = trim((string) ($row[8] ?? ''));
            $cabangText = strtolower(trim((string) ($row[9] ?? '')));
            $statusOsText = strtolower(trim((string) ($row[10] ?? '')));
            $ptOsText = strtolower(trim((string) ($row[11] ?? '')));
            $tglMasukParsed = $this->parseExcelDateValue($row[12] ?? null);
            $posisiText = strtolower(trim((string) ($row[13] ?? '')));

            if ($nik === '') {
                $errors[] = "Baris {$excelRow}: No. KTP (NIK) wajib diisi.";
                continue;
            }
            if (isset($seenInFile[$nik])) {
                $errors[] = "Baris {$excelRow}: No. KTP ({$nik}) duplikat dengan baris {$seenInFile[$nik]} di file Excel.";
                continue;
            }
            $seenInFile[$nik] = $excelRow;

            if (isset($existingNiks[$nik])) {
                $errors[] = "Baris {$excelRow}: No. KTP ({$nik}) sudah terdaftar di sistem.";
                continue;
            }
            if ($namaDepan === '') {
                $errors[] = "Baris {$excelRow}: Nama Depan wajib diisi.";
                continue;
            }
            if (!$tglLahirParsed['ok']) {
                $errors[] = "Baris {$excelRow}: Format Tanggal Lahir tidak valid (gunakan YYYY-MM-DD).";
                continue;
            }
            if (!$tglMasukParsed['ok']) {
                $errors[] = "Baris {$excelRow}: Format Tanggal Masuk tidak valid (gunakan YYYY-MM-DD).";
                continue;
            }

            $branchObj = null;
            if ($cabangText !== '') {
                $branchObj = $branchByName[$cabangText] ?? null;
                if (!$branchObj) {
                    $errors[] = "Baris {$excelRow}: Cabang '{$row[9]}' tidak ditemukan.";
                    continue;
                }
            } elseif ($fallbackBranch) {
                $branchObj = $fallbackBranch;
            }

            $statusKaryId = $defaultStatusOsId;
            if ($statusOsText !== '') {
                if (!isset($statusOsMap[$statusOsText])) {
                    $errors[] = "Baris {$excelRow}: Status Karyawan OS '{$row[10]}' tidak ditemukan.";
                    continue;
                }
                $statusKaryId = $statusOsMap[$statusOsText];
            }

            $ptOsId = $userOsId ?: null;
            if (!$ptOsId && $ptOsText !== '') {
                if (!isset($ptOsMap[$ptOsText])) {
                    $errors[] = "Baris {$excelRow}: PT Outsourcing '{$row[11]}' tidak ditemukan.";
                    continue;
                }
                $ptOsId = $ptOsMap[$ptOsText];
            }

            $jkId = null;
            if ($jkText !== '') {
                if (!isset($genderMap[$jkText])) {
                    $errors[] = "Baris {$excelRow}: Jenis Kelamin '{$row[4]}' tidak dikenali.";
                    continue;
                }
                $jkId = $genderMap[$jkText];
            }

            $posisiObj = null;
            if ($posisiText !== '') {
                if (!isset($posisiMap[$posisiText])) {
                    $errors[] = "Baris {$excelRow}: Posisi '{$row[13]}' tidak ditemukan.";
                    continue;
                }
                $posisiObj = $posisiMap[$posisiText];
            }

            $namaLengkap = trim($namaDepan . ' ' . $namaBelakang);
            $preparedRows[] = [
                'nik' => $nik,
                'nip' => $nipInput,
                'nama_depan' => $namaDepan,
                'nama_belakang' => $namaBelakang ?: null,
                'nama_lengkap' => $namaLengkap,
                'jk_id' => $jkId,
                'tempat_lahir' => $tempatLahir ?: null,
                'tgl_lahir' => $tglLahirParsed['value'],
                'no_tlp' => $noTlp ?: null,
                'alamat_asli' => $alamatAsli ?: null,
                'm_branch_id' => $branchObj->id ?? null,
                'm_subcomp_id' => $branchObj->m_subcomp_id ?? $fallbackSubcompId,
                'm_comp_id' => $branchObj->m_comp_id ?? null,
                'status_kary_id' => $statusKaryId,
                'm_company_outsourcing_id' => $ptOsId,
                'tgl_masuk' => $tglMasukParsed['value'] ?: date('Y-m-d'),
                'm_posisi_id' => $posisiObj->id ?? null,
                'posisi_name' => $posisiObj->name ?? null,
            ];
        }

        if (!empty($errors)) {
            return response()->json([
                'message' => 'Terdapat ' . count($errors) . ' baris bermasalah. Tidak ada data yang disimpan.',
                'errors' => array_slice($errors, 0, 20),
                'total_errors' => count($errors),
            ], 422);
        }

        if (empty($preparedRows)) {
            return response()->json([
                'message' => 'File tidak berisi data karyawan untuk diunggah.',
            ], 422);
        }

        $now = Carbon::now();
        $expDateCuti = Carbon::now()->endOfYear()->toDateString();
        $creatorId = $authUser->id ?? null;

        try {
            \DB::transaction(function () use ($preparedRows, $now, $expDateCuti, $creatorId, $posisiLevelMap) {
                foreach ($preparedRows as $item) {
                    $kode = @$this->helper->generateNomor("KODE KARYAWAN");
                    $nipGen = @$this->helper->generateNomor("KODE NIP KARYAWAN");
                    $nipFinal = $item['nip'] !== '' ? $item['nip'] : ('0' . $nipGen);
                    $atasanId = $this->resolveDefaultAtasanForImport(
                        $item['m_comp_id'],
                        $item['m_subcomp_id'],
                        $item['m_branch_id'],
                        $item['m_posisi_id']
                    );

                    $karyId = \DB::table('m_kary')->insertGetId([
                        'kode' => $kode,
                        'nip' => $nipFinal,
                        'no_registrasi' => substr((string) $kode, -10),
                        'nik' => $item['nik'],
                        'nama_depan' => $item['nama_depan'],
                        'nama_belakang' => $item['nama_belakang'],
                        'nama_lengkap' => $item['nama_lengkap'],
                        'jk_id' => $item['jk_id'],
                        'tempat_lahir' => $item['tempat_lahir'],
                        'tgl_lahir' => $item['tgl_lahir'],
                        'no_tlp' => $item['no_tlp'],
                        'alamat_asli' => $item['alamat_asli'],
                        'm_branch_id' => $item['m_branch_id'],
                        'm_subcomp_id' => $item['m_subcomp_id'],
                        'm_comp_id' => $item['m_comp_id'],
                        'status_kary_id' => $item['status_kary_id'],
                        'm_company_outsourcing_id' => $item['m_company_outsourcing_id'],
                        'tgl_masuk' => $item['tgl_masuk'],
                        'm_posisi_id' => $item['m_posisi_id'],
                        'atasan_id' => $atasanId,
                        'exp_date_cuti' => $expDateCuti,
                        'is_active' => true,
                        'is_sync' => false,
                        'creator_id' => $creatorId,
                        'last_editor_id' => $creatorId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    \DB::table('m_kary_det_kartu')->insert([
                        'm_kary_id' => $karyId,
                        'm_comp_id' => $item['m_comp_id'],
                        'ktp_no' => $item['nik'],
                        'creator_id' => $creatorId,
                        'last_editor_id' => $creatorId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if (!empty($item['m_posisi_id']) || !empty($item['m_branch_id']) || !empty($item['m_subcomp_id'])) {
                        $lvlInfo = !empty($item['m_posisi_id']) ? ($posisiLevelMap[(int) $item['m_posisi_id']] ?? null) : null;
                        \DB::table('m_kary_det_jabatan')->insert([
                            'm_kary_id' => $karyId,
                            'm_karyawan_id' => $karyId,
                            'm_comp_id' => $item['m_comp_id'],
                            'm_subcomp_id' => $item['m_subcomp_id'],
                            'm_branch_id' => $item['m_branch_id'],
                            'm_posisi_id' => $item['m_posisi_id'],
                            'posisi_name' => $item['posisi_name'],
                            'level_name' => $lvlInfo->level_name ?? null,
                            'sequence' => $lvlInfo->sequence ?? null,
                            'start_time' => $item['tgl_masuk'],
                            'is_primary' => true,
                            'is_active' => true,
                            'creator_id' => $creatorId,
                            'last_editor_id' => $creatorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            });

            $inserted = count($preparedRows);
            return response()->json([
                'message' => "Berhasil mengimpor {$inserted} data karyawan OS.",
                'inserted' => $inserted,
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal menyimpan data import: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function resolveDefaultAtasanForImport($compId, $subcompId, $branchId, $posisiId)
    {
        try {
            $mySeq = 0;
            if ($posisiId) {
                $lvl = \DB::table('m_level_posisi_d as ld')
                    ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                    ->where('ld.m_posisi_id', $posisiId)
                    ->select('l.sequence')
                    ->first();
                $mySeq = $lvl ? (int) $lvl->sequence : 0;
            }

            $findBy = function ($field, $val) use ($mySeq) {
                if (!$val) {
                    return null;
                }
                return \DB::table('m_kary')
                    ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                    ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                    ->where('m_kary.' . $field, $val)
                    ->where('m_kary.is_active', true)
                    ->where('l.sequence', '>', $mySeq)
                    ->orderBy('l.sequence', 'asc')
                    ->select('m_kary.id')
                    ->first();
            };

            $atasan = $findBy('m_branch_id', $branchId);
            if (!$atasan) {
                $atasan = $findBy('m_subcomp_id', $subcompId);
            }
            if (!$atasan) {
                $atasan = $findBy('m_comp_id', $compId);
            }
            if (!$atasan) {
                $atasan = \DB::table('m_kary')
                    ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'm_kary.m_posisi_id')
                    ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                    ->where('m_kary.is_active', true)
                    ->where('l.sequence', '>=', 5)
                    ->orderBy('l.sequence', 'asc')
                    ->select('m_kary.id')
                    ->first();
            }

            return $atasan->id ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Ringkasan jumlah karyawan aktif yang belum terhubung ke jadwal kerja aktif di t_jadwal_kerja_d_n.
     * Parameter type=os menghitung karyawan OS (kary_os + respo_os), default menghitung reguler (nonos + respo).
     */
    public function custom_summary_tanpa_jadwal()
    {
        try {
            $m_divisi_id = request('m_divisi_id');
            $isOs = strtolower((string) request('type')) === 'os';

            $query = self::query();
            if ($isOs) {
                $query->kary_os()->respo_os();
            } else {
                $query->nonos()->respo();
            }

            $count = $query
                ->tanpa_jadwal()
                ->where('m_kary.is_active', true)
                ->when(!empty($m_divisi_id) && is_numeric($m_divisi_id), function ($q) use ($m_divisi_id) {
                    $q->where('m_kary.m_divisi_id', $m_divisi_id);
                })
                ->count();

            return $this->helper->customResponse("OK", 200, ['count' => (int) $count]);
        } catch (\Throwable $e) {
            return $this->helper->customResponse("Gagal memuat ringkasan jadwal karyawan", 500);
        }
    }

    public function custom_infoCuti()
    {
        $kary_id = app()->request->m_kary_id;
        if (!$kary_id) {
            return $this->helper->customResponse(
                "Data karyawan tidak ditemukan",
                404
            );
        }
        $info = self::syncSisaCuti($kary_id);
        if (!$info) {
            $info = $this->infoCuti($kary_id);
        }
        return $this->helper->customResponse("OK", 200, $info);
    }

    // public function infoCuti($id)
    // {
    //     $m_kary = m_kary::findOrFail($id);

    //     $jatah_cuti_reguler = $m_kary->cuti_jatah_reguler ?? 0;
    //     $sisa_cuti_tahun_lalu = $m_kary->cuti_jatah_tahun_lalu ?? 0;
    //     $sisa_cuti_reguler = $jatah_cuti_reguler ?? 0;

    //     $adj_cuti = t_cuti_adjustment::where('m_kary_id', $m_kary->id)->sum('value') ?? 0;

    //     $t_cuti = t_cuti::where('m_kary_id', $id)
    //     ->where('status', 'APPROVED')
    //     ->whereYear('date_from', Carbon::now()->year)
    //     ->whereHas('tipe_cuti', function($q){
    //         $q->where('key', '02');
    //     })->whereHas('alasan', function($q2){
    //         $q2->where('value_2', 'true');
    //     })->sum('interval') ?? 0;
    //     // dd($t_cuti);

    //     $sisa_cuti_reguler += $adj_cuti;

    //     $pakai_dari_tahun_lalu = min($t_cuti, $sisa_cuti_tahun_lalu);
    //     $sisa_cuti_tahun_lalu -= $pakai_dari_tahun_lalu;

    //     $sisa_pemakaian = $t_cuti - $pakai_dari_tahun_lalu;
    //     if ($sisa_pemakaian > 0) {
    //         $sisa_cuti_reguler -= $sisa_pemakaian;
    //     }

    //     $sisa_cuti_tahun_lalu = max($sisa_cuti_tahun_lalu, 0);
    //     $sisa_cuti_reguler = max($sisa_cuti_reguler, 0);

    //     return [
    //         'cuti_reguler' => $jatah_cuti_reguler,
    //         'sisa_cuti_tahun_lalu' => $sisa_cuti_tahun_lalu,
    //         'sisa_cuti_reguler' => $sisa_cuti_reguler,
    //     ];
    // }
    public function infoCuti($id, $year = null)
    {
        $m_kary = m_kary::find($id);
        if (!$m_kary) {
            return [
                "cuti_reguler" => 0,
                "sisa_cuti_reguler" => 0,
                "cuti_sisa_reguler" => 0,
                "cuti_tahun_lalu" => 0,
                "sisa_cuti_tahun_lalu" => 0,
                "cuti_terpakai" => 0,
                "pakai_tahun_lalu" => 0,
                "pakai_reguler" => 0,
            ];
        }

        $calcYear = $year ?: Carbon::now()->year;

        $cuti_reguler = (int)($m_kary->cuti_jatah_reguler ?? ($m_kary->cuti_sisa_reguler ?: 12));
        $cuti_tahun_lalu = (int)($m_kary->cuti_jatah_tahun_lalu ?? 0);

        // $adj_cuti = t_cuti_adjustment::where('m_kary_id', $id)
        //     ->sum('value') ?? 0;
        $adj_cuti = 0;
        $cuti_reguler += $adj_cuti;

        $cuti_terpakai = (int)(
            t_cuti::where("m_kary_id", $id)
                ->where("status", "APPROVED")
                ->whereYear("date_from", $calcYear)
                ->where(function($q) {
                    $q->whereHas("tipe_cuti", function($tc) {
                        $tc->where("key", "02")
                           ->orWhere("value", "ILIKE", "%TAHUNAN%");
                    })
                    ->orWhereNull("tipe_cuti_id");
                })
                ->where(function($q) {
                    $q->whereHas("alasan", function($al) {
                        $al->where("value_2", "true")
                           ->orWhere("value_2", "1");
                    })
                    ->orWhereDoesntHave("alasan")
                    ->orWhereNull("alasan_id");
                })
                ->selectRaw("COALESCE(SUM(COALESCE(interval, CASE WHEN date_to IS NOT NULL AND date_from IS NOT NULL THEN (date_to - date_from + 1) ELSE 0 END, 0)), 0) as total")
                ->value("total") ?? 0
        );

        $pakai_tahun_lalu = min($cuti_terpakai, $cuti_tahun_lalu);
        $sisa_cuti_tahun_lalu = max($cuti_tahun_lalu - $pakai_tahun_lalu, 0);

        $pakai_reguler = $cuti_terpakai - $pakai_tahun_lalu;
        $sisa_cuti_reguler = max($cuti_reguler - $pakai_reguler, 0);

        return [
            "cuti_reguler" => $cuti_reguler,
            "sisa_cuti_reguler" => $sisa_cuti_reguler,
            "cuti_sisa_reguler" => $sisa_cuti_reguler,
            "cuti_tahun_lalu" => $cuti_tahun_lalu,
            "sisa_cuti_tahun_lalu" => $sisa_cuti_tahun_lalu,
            "cuti_terpakai" => $cuti_terpakai,
            "pakai_tahun_lalu" => $pakai_tahun_lalu,
            "pakai_reguler" => $pakai_reguler,
        ];
    }

    public static function syncSisaCuti($m_kary_id)
    {
        if (!$m_kary_id) return null;
        try {
            self::checkAndRollOverCuti($m_kary_id);

            $instance = new self();
            $info = $instance->infoCuti($m_kary_id);
            \DB::table('m_kary')->where('id', $m_kary_id)->update([
                'cuti_sisa_reguler' => $info['sisa_cuti_reguler'],
                'updated_at' => Carbon::now()
            ]);
            return $info;
        } catch (\Throwable $e) {
            \Log::error("Error syncSisaCuti for kary_id {$m_kary_id}: " . $e->getMessage());
            return null;
        }
    }

    public static function checkAndRollOverCuti($m_kary_id, $targetYear = null)
    {
        if (!$m_kary_id) return null;

        try {
            $kary = \DB::table('m_kary')->where('id', $m_kary_id)->first();
            if (!$kary) return null;

            $currentYear = (int)($targetYear ?: Carbon::now()->year);
            $expYear = $kary->exp_date_cuti ? (int)(Carbon::parse($kary->exp_date_cuti)->year) : null;
            $newExpDate = Carbon::create($currentYear, 12, 31)->toDateString();

            // 1. Jika exp_date_cuti masih null: inisialisasi untuk tahun berjalan
            if ($expYear === null) {
                \DB::table('m_kary')->where('id', $m_kary_id)->update([
                    'exp_date_cuti' => $newExpDate,
                    'cuti_jatah_reguler' => $kary->cuti_jatah_reguler ?? 12,
                    'updated_at' => Carbon::now()
                ]);
                return;
            }

            // 2. Jika tahun exp_date_cuti lebih kecil dari currentYear -> Pergantian Tahun (Roll-Over)!
            if ($expYear < $currentYear) {
                $sisaCarryOver = 0;
                // Sesuai aturan Temprina: Hanya sisa tahun (N-1) yang berhak di-carry over ke tahun N
                if ($expYear === ($currentYear - 1)) {
                    $instance = new self();
                    $prevInfo = $instance->infoCuti($m_kary_id, $expYear);
                    $sisaCarryOver = max((int)($prevInfo['sisa_cuti_reguler'] ?? 0), 0);
                }

                // Update kuota tahun baru (12 hari baru + sisa tahun lalu):
                \DB::table('m_kary')->where('id', $m_kary_id)->update([
                    'cuti_jatah_tahun_lalu' => $sisaCarryOver,
                    'cuti_jatah_reguler' => 12,
                    'cuti_sisa_reguler' => 12,
                    'exp_date_cuti' => $newExpDate,
                    'updated_at' => Carbon::now()
                ]);

                \Log::info("Roll-over cuti tahunan berhasil untuk kary_id {$m_kary_id}: carry_over={$sisaCarryOver}, jatah_baru=12, tahun={$currentYear}");
            }
        } catch (\Throwable $e) {
            \Log::error("Error checkAndRollOverCuti for kary_id {$m_kary_id}: " . $e->getMessage());
        }
    }

    public function rollOverAllKaryawan($targetYear = null)
    {
        $currentYear = (int)($targetYear ?: Carbon::now()->year);
        $employees = m_kary::where('is_active', true)->get();
        $count = 0;
        foreach ($employees as $emp) {
            self::checkAndRollOverCuti($emp->id, $currentYear);
            self::syncSisaCuti($emp->id);
            $count++;
        }
        return $count;
    }

    public function custom_rollOverCuti()
    {
        $year = app()->request->year;
        $count = $this->rollOverAllKaryawan($year);
        return $this->helper->customResponse("Berhasil memperbarui roll-over kuota cuti tahunan {$count} karyawan", 200);
    }

    public function syncAllSisaCuti()
    {
        $all_kary = m_kary::where('is_active', true)->get();
        $count = 0;
        foreach ($all_kary as $kary) {
            self::syncSisaCuti($kary->id);
            $count++;
        }
        return $count;
    }

    public function custom_syncAllSisaCuti()
    {
        $count = $this->syncAllSisaCuti();
        return $this->helper->customResponse("Berhasil memperbarui sisa cuti {$count} karyawan", 200);
    }

    public function resetCuti()
    {
        return $this->rollOverAllKaryawan();
    }

    private function generateNik($compId, $dirId, $divisiId, $posisiId)
    {
        $currentDateTime = \Carbon\Carbon::now();

        $year = $currentDateTime->format("Y");
        $month = $currentDateTime->format("m");
        $day = $currentDateTime->format("d");

        $lastInsertedId = m_kary::max("id");

        $newId = $lastInsertedId + 1;

        // Create a formatted nik
        $formattedNik = sprintf(
            "%s%s%s%s%s%04d",
            $year,
            $month,
            $day,
            $compId,
            $dirId,
            $newId
        );

        return $formattedNik;
    }

    public function custom_resetCuti($request = null)
    {
        try {
            $year = is_object($request) ? ($request->year ?? null) : null;
            $count = $this->rollOverAllKaryawan($year);
            return response()->json([
                "status" => true,
                "message" => "Berhasil melakukan roll-over kuota cuti tahunan untuk {$count} karyawan",
                "count" => $count,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                "status" => false,
                "errors" => $e->getMessage(),
            ], 500);
        }
    }

    public function custom_postKaryawan($request)
    {
        try {
            \DB::beginTransaction();

            $idPelamar = $request->id;
            $status = $request->status;
            $data = t_pelamar::where("id", $idPelamar)->first();
            $dataBlacklist = m_blacklist::all();
            if ($status === "TOLAK") {
                $data->update([
                    "status" => "rejected",
                ]);

                return response()->json([
                    "message" => "Akun Ini Terblacklis",
                ]);
            }
            foreach ($dataBlacklist as $blacklist) {
                if ($blacklist->no_ktp === $data->ktp_no) {
                    $data->update([
                        "status" => "blacklist",
                    ]);

                    return response()->json([
                        "message" => "Akun Ini Terblacklis",
                    ]);
                }
            }

            $karyawan = m_kary::create([
                "ref_id" => $data["id"],
                "m_comp_id" => $data["m_comp_id"] ?? null,
                "m_dir_id" => $data["m_dir_id"] ?? null,
                "m_divisi_id" => $data["m_divisi_id"] ?? null,
                "m_dept_id" => $data["m_dept_id"] ?? null,
                "m_zona_id" => $data["m_zona_id"] ?? 0,
                "grading_id" => $data["grading_id"] ?? 0,
                "costcontre_id" => $data["costcontre_id"] ?? 0,
                "kode" => $this->helper->generateNomor("KODE KARYAWAN"),
                "m_posisi_id" => $data["m_posisi_id"] ?? null,
                "m_jam_kerja_id" => $data["m_jam_kerja_id"] ?? 0,
                "kode_presensi" => $data["kode_presensi"] ?? "",
                "nik" =>
                    $this->generateNik(
                        $data["m_comp_id"],
                        $data["m_dir_id"],
                        $data["m_divisi_id"],
                        $data["m_posisi_id"]
                    ) ?? null,
                "nama_depan" => $data["nama_depan"] ?? "",
                "nama_belakang" => $data["nama_belakang"] ?? "",
                "nama_lengkap" => $data["nama_pelamar"] ?? "",
                "nama_panggilan" => $data["nama_pelamar"] ?? "",
                "jk_id" => $data["jk_id"] ?? null,
                "tempat_lahir" => $data["tempat_lahir"] ?? null,
                "tgl_lahir" => $data["tgl_lahir"] ?? null,
                "provinsi_id" => $data["provinsi_id"] ?? 0,
                "kota_id" => $data["kota_id"] ?? 0,
                "kecamatan_id" => $data["kecamatan_id"] ?? 0,
                "kode_pos" => $data["kode_pos"] ?? 0,
                "alamat_asli" => $data["alamat_asli"] ?? "",
                "alamat_domisili" => $data["alamat_domisili"] ?? "",
                "no_tlp" => $data["telp"] ?? "",
                "no_tlp_lainnya" => $data["no_tlp_lainnya"] ?? "",
                "no_darurat" => $data["no_darurat"] ?? "",
                "nama_kontak_darurat" => $data["nama_kontak_darurat"] ?? "",
                "agama_id" => $data["agama_id"] ?? 0,
                "gol_darah_id" => $data["gol_darah_id"] ?? 0,
                "status_nikah_id" => $data["status_nikah_id"] ?? 0,
                "tanggungan_id" => $data["tanggungan_id"] ?? 0,
                "hub_dgn_karyawan" => $data["hub_dgn_karyawan"] ?? "",
                "cuti_jatah_reguler" => $data["cuti_jatah_reguler"] ?? 12,
                "cuti_sisa_reguler" => $data["cuti_sisa_reguler"] ?? 12,
                "cuti_panjang" => $data["cuti_panjang"] ?? 20,
                "cuti_sisa_panjang" => $data["cuti_sisa_panjang"] ?? 20,
                "status_kary_id" => $data["status_kary_id"] ?? null,
                "lama_kontrak_awal" => $data["lama_kontrak_awal"] ?? null,
                "lama_kontrak_akhir" => $data["lama_kontrak_akhir"] ?? null,
                "tgl_masuk" => $data["tgl_masuk"] ?? null,
                "tgl_berhenti" => $data["tgl_berhenti"] ?? null,
                "alasan_berhenti" => $data["alasan_berhenti"] ?? null,
                "uk_baju" => $data["uk_baju"] ?? "",
                "uk_celana" => $data["uk_celana"] ?? "",
                "uk_sepatu" => $data["uk_sepatu"] ?? "",
                "desc" => $data["desc"] ?? null,
                "is_active" => $data["is_active"] ?? true,
                "m_standart_gaji_id" => $data["m_standart_gaji_id"] ?? 0,
                "periode_gaji_id" => $data["periode_gaji_id"] ?? 0,
            ]);

            \DB::commit();

            return response()->json([
                "message" => "Registrasi Karyawan Berhasil",
            ]);
        } catch (\Exception $e) {
            \DB::rollBack();

            return response()->json([
                "errors" => $e->getMessage(),
            ]);
        }
    }

    public function custom_prefillFromPelamar($request)
    {
        try {
            $pelamarId = $request->pelamar_id ?? $request->id ?? null;
            $hasilTesId = $request->hasil_tes_id ?? null;

            if ($hasilTesId && !$pelamarId) {
                $hasil = \DB::table('t_hasil_tes')->where('id', $hasilTesId)->first();
                if ($hasil) {
                    $pelamarId = $hasil->t_pelamar_id;
                }
            }

            if (!$pelamarId) {
                return response()->json(['error' => 'Pelamar ID tidak ditemukan.'], 404);
            }

            $pelamar = \App\Models\BasicModels\t_pelamar::find($pelamarId);
            if (!$pelamar) {
                return response()->json(['error' => 'Data pelamar tidak ditemukan.'], 404);
            }

            $lokerId = $pelamar->t_loker_id;
            if (!$lokerId && $hasilTesId) {
                $hasil = \DB::table('t_hasil_tes')->where('id', $hasilTesId)->first();
                $lokerId = $hasil->t_loker_id ?? null;
            }

            $loker = $lokerId ? \App\Models\BasicModels\t_loker::find($lokerId) : null;

            $kode = $this->helper->generateNomor("KODE KARYAWAN");

            $posisiName = '';
            if ($loker && $loker->m_posisi_id) {
                $posisi = \DB::table('m_posisi')->where('id', $loker->m_posisi_id)->first();
                $posisiName = $posisi ? $posisi->name : '';
            }

            $pPend = \DB::table('t_pelamar_det_pend')->where('t_pelamar_id', $pelamar->id)->get();
            $pPel  = \DB::table('t_pelamar_det_pel')->where('t_pelamar_id', $pelamar->id)->get();
            $pOrg  = \DB::table('t_pelamar_det_org')->where('t_pelamar_id', $pelamar->id)->get();
            $pPk   = \DB::table('t_pelamar_det_pk')->where('t_pelamar_id', $pelamar->id)->get();
            $pPres = \DB::table('t_pelamar_det_pres')->where('t_pelamar_id', $pelamar->id)->get();
            $pBhs  = \DB::table('t_pelamar_det_bhs')->where('t_pelamar_id', $pelamar->id)->get();
            $pKartu = \DB::table('t_pelamar_det_kartu')->where('t_pelamar_id', $pelamar->id)->get();

            $detailPend = [];
            foreach ($pPend as $row) {
                $detailPend[] = [
                    'tingkat_id'       => $row->tingkat_id ?? null,
                    'nama_sekolah'     => $row->nama_sekolah ?? null,
                    'thn_masuk'        => $row->tahun_masuk ?? null,
                    'thn_lulus'        => $row->tahun_lulus ?? null,
                    'tahun_masuk'      => $row->tahun_masuk ?? null,
                    'tahun_lulus'      => $row->tahun_lulus ?? null,
                    'kota_id'          => $row->kota_id ?? null,
                    'nilai'            => $row->nilai ?? null,
                    'jurusan'          => $row->jurusan ?? null,
                    'is_pend_terakhir' => $row->is_pend_terakhir ? 1 : 0,
                    'ijazah_no'        => $row->ijazah_no ?? null,
                    'ijazah_foto'      => $row->ijazah_foto ?? null,
                ];
            }

            $detailPel = [];
            foreach ($pPel as $row) {
                $detailPel[] = [
                    'nama_pel'   => $row->nama_pel ?? null,
                    'tahun'      => $row->tahun ?? null,
                    'nama_lem'   => $row->nama_lem ?? null,
                    'kota_id'    => $row->kota_id ?? null,
                ];
            }

            $detailOrg = [];
            foreach ($pOrg as $row) {
                $detailOrg[] = [
                    'nama'         => $row->nama ?? null,
                    'tahun'        => $row->tahun ?? null,
                    'jenis_org_id' => $row->jenis_org_id ?? null,
                    'kota_id'      => $row->kota_id ?? null,
                    'posisi'       => $row->posisi ?? null,
                    'desc'         => $row->desc ?? null,
                ];
            }

            $detailPk = [];
            foreach ($pPk as $row) {
                $detailPk[] = [
                    'instansi'        => $row->instansi ?? null,
                    'bidang_usaha'    => $row->bidang_usaha ?? null,
                    'no_tlp'          => $row->no_tlp ?? null,
                    'posisi'          => $row->posisi ?? null,
                    'thn_masuk'       => $row->thn_masuk ?? null,
                    'thn_keluar'      => $row->thn_keluar ?? null,
                    'alamat_kantor'   => $row->alamat_kantor ?? null,
                    'kota_id'         => $row->kota_id ?? null,
                    'surat_referensi' => $row->surat_referensi ?? null,
                ];
            }

            $detailPres = [];
            foreach ($pPres as $row) {
                $detailPres[] = [
                    'nama_pres'       => $row->nama_pres ?? null,
                    'tahun'           => $row->tahun ?? null,
                    'tingkat_pres_id' => $row->tingkat_pres_id ?? null,
                    'desc'            => $row->desc ?? null,
                ];
            }

            $detailBhs = [];
            foreach ($pBhs as $row) {
                $detailBhs[] = [
                    'bhs_dikuasai'   => $row->bhs_dikuasai ?? null,
                    'nilai_lisan'    => $row->nilai_lisan ?? null,
                    'level_lisan'    => $row->level_lisan ?? null,
                    'nilai_tertulis' => $row->nilai_tertulis ?? null,
                    'level_tertulis' => $row->level_tertulis ?? null,
                    'desc'           => $row->desc ?? null,
                ];
            }

            $detailKartu = [];
            foreach ($pKartu as $row) {
                $detailKartu[] = [
                    'ktp_no'                  => $row->ktp_no ?? $pelamar->ktp_no,
                    'ktp_foto'                => $row->ktp_foto ?? null,
                    'pas_foto'                => $row->pas_foto ?? null,
                    'kk_no'                   => $row->kk_no ?? null,
                    'kk_foto'                 => $row->kk_foto ?? null,
                    'npwp_no'                 => $row->npwp_no ?? null,
                    'npwp_foto'               => $row->npwp_foto ?? null,
                    'npwp_tgl_berlaku'        => $row->npwp_tgl_berlaku ?? null,
                    'bpjs_tipe_id'            => $row->bpjs_tipe_id ?? null,
                    'bpjs_no'                 => $row->bpjs_no ?? null,
                    'bpjs_no_kesehatan'       => $row->bpjs_no ?? null,
                    'bpjs_no_ketenagakerjaan' => null,
                    'bpjs_foto'               => $row->bpjs_foto ?? null,
                    'berkas_lain'             => $row->berkas_lain ?? null,
                    'desc_file'               => $row->desc_file ?? null,
                ];
            }

            $jabatanItem = [
                'm_comp_id'    => $loker->m_comp_id ?? null,
                'm_company_id' => $loker->m_comp_id ?? null,
                'm_subcomp_id' => $loker->m_subcomp_id ?? null,
                'm_branch_id'  => $loker->m_branch_id ?? null,
                'm_divisi_id'  => $loker->m_divisi_id ?? null,
                'm_posisi_id'  => $loker->m_posisi_id ?? null,
                'posisi_name'  => $posisiName,
                'desc'         => 'Jabatan awal dari seleksi loker: ' . ($loker->nomor ?? ($loker->title ?? '')),
                'is_primary'   => true,
                'is_active'    => true,
                'primary'      => true,
                'subDetails'   => [
                    [
                        'm_posisi_id' => $loker->m_posisi_id ?? null,
                        'm_divisi_id' => $loker->m_divisi_id ?? null,
                        'jobdesc'     => '',
                        'is_active'   => true
                    ]
                ]
            ];

            $prefill = [
                'ref_id'             => $pelamar->id,
                'kode'               => $kode,
                'nik'                => $pelamar->ktp_no,
                'ktp_no'             => $pelamar->ktp_no,
                'nama_depan'         => $pelamar->nama_depan,
                'nama_belakang'      => $pelamar->nama_belakang,
                'nama_lengkap'       => $pelamar->nama_lengkap ?? trim(($pelamar->nama_depan ?? '') . ' ' . ($pelamar->nama_belakang ?? '')),
                'nama_panggilan'     => $pelamar->nama_panggilan ?? $pelamar->nama_depan,
                'jk_id'              => $pelamar->jk_id,
                'tempat_lahir'       => $pelamar->tempat_lahir,
                'tgl_lahir'          => $pelamar->tgl_lahir,
                'email'              => $pelamar->email,
                'no_tlp'             => $pelamar->telp,
                'telp'               => $pelamar->telp,
                'ig'                 => $pelamar->ig,
                'x'                  => $pelamar->x,
                'facebook'           => $pelamar->facebook,
                'linkedin'           => $pelamar->linkedin,
                'tgl_masuk'          => date('Y-m-d'),
                'is_active'          => true,
                'can_outscope'       => true,
                'status_kary_id'     => $loker->status_kary_id ?? null,
                'm_comp_id'          => $loker->m_comp_id ?? null,
                'm_company_id'       => $loker->m_comp_id ?? null,
                'm_subcomp_id'       => $loker->m_subcomp_id ?? null,
                'm_branch_id'        => $loker->m_branch_id ?? null,
                'm_divisi_id'        => $loker->m_divisi_id ?? null,
                'm_posisi_id'        => $loker->m_posisi_id ?? null,
                'm_kary_det_jabatan' => [$jabatanItem],
                'm_kary_det_jobdesc' => [],
                'm_kary_d_lokasi'    => [],
                'm_kary_det_pend'    => $detailPend,
                'm_kary_det_pel'     => $detailPel,
                'm_kary_det_org'     => $detailOrg,
                'm_kary_det_pk'      => $detailPk,
                'm_kary_det_pres'    => $detailPres,
                'm_kary_det_bhs'     => $detailBhs,
                'm_kary_det_kel'     => [],
                'm_kary_det_kartu'   => $detailKartu,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Data pelamar berhasil dimuat',
                'data'    => $prefill
            ], 200);

        } catch (\Exception $e) {
            \Log::error("Error custom_prefillFromPelamar: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * collection data diri karyawan
     * for mobile profile
     */

    private function defaultDataDiri()
    {
        return [
            "id" => null,
            "m_comp_id" => null,
            "m_dir_id" => null,
            "m_divisi_id" => null,
            "m_dept_id" => null,
            "m_zona_id" => null,
            "grading_id" => null,
            "costcontre_id" => null,
            "kode" => null,
            "m_posisi_id" => null,
            "m_jam_kerja_id" => null,
            "kode_presensi" => null,
            "nik" => null,
            "nama_depan" => null,
            "nama_belakang" => null,
            "nama_lengkap" => null,
            "nama_panggilan" => null,
            "jk_id" => null,
            "tempat_lahir" => null,
            "tgl_lahir" => null,
            "provinsi_id" => null,
            "kota_id" => null,
            "kecamatan_id" => null,
            "kode_pos" => null,
            "alamat_asli" => null,
            "alamat_domisili" => null,
            "no_tlp" => null,
            "no_tlp_lainnya" => null,
            "no_darurat" => null,
            "nama_kontak_darurat" => null,
            "agama_id" => null,
            "gol_darah_id" => null,
            "status_nikah_id" => null,
            "tanggungan_id" => null,
            "hub_dgn_karyawan" => null,
            "cuti_jatah_reguler" => null,
            "cuti_sisa_reguler" => null,
            "cuti_panjang" => null,
            "cuti_sisa_panjang" => null,
            "status_kary_id" => null,
            "lama_kontrak_awal" => null,
            "lama_kontrak_akhir" => null,
            "tgl_masuk" => null,
            "tgl_berhenti" => null,
            "alasan_berhenti" => null,
            "uk_baju" => null,
            "uk_celana" => null,
            "uk_sepatu" => null,
            "desc" => null,
            "is_active" => null,
            "creator_id" => null,
            "last_editor_id" => null,
            "created_at" => null,
            "updated_at" => null,
            "m_standart_gaji_id" => null,
            "periode_gaji_id" => null,
            "ref_id" => null,
            "presensi_lokasi_default_id" => null,
            "exp_date_cuti" => null,
            "limit_potong" => null,
            "atasan_id" => null,
            "cuti_p24" => null,
            "cuti_sisa_p24" => null,
            "dir" => null,
            "div" => null,
            "dept" => null,
            "zona" => null,
            "grading" => null,
            "posisi" => null,
            "jam_kerja" => null,
            "jk" => null,
            "provinsi" => null,
            "kota" => null,
            "kecamatan" => null,
            "agama" => null,
            "gol_darah" => null,
            "tanggungan" => null,
            "costcontre" => null,
            "status_nikah" => null,
            "ktp_no" => null,
            "ktp_foto" => null,
            "pas_foto" => null,
            "kk_no" => null,
            "kk_foto" => null,
            "npwp_no" => null,
            "npwp_foto" => null,
            "npwp_tgl_berlaku" => null,
            "bpjs_tipe_id" => null,
            "bpjs_no" => null,
            "bpjs_no_kesehatan" => null,
            "bpjs_no_ketenagakerjaan" => null,
            "bpjs_foto" => null,
            "berkas_lain" => null,
            "desc_file" => null,
        ];
    }

    public function custom_data_diri($req)
    {
        $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
        $data = [];
        $data = m_kary::selectRaw(
            "
                m_kary.*,
                dir.nama dir,
                d.name div,
                dp.nama dept,
                z.nama zona,
                g.value grading,
                z.nama zona,
                p.name posisi,
                jk.value jk,
                prov.value provinsi,
                kota.value kota,
                kec.value kecamatan,
                agama.value agama,
                gol_darah.value gol_darah,
                tanggungan.value tanggungan,
                costcontre.value costcontre,
                status_nikah.value status_nikah,
                sbu.name nama_sbu,
                sub.name nama_sub,
                branch.name nama_branch,
                default_users.username,
                atasan.nama_lengkap nama_atasan
            "
        )
            ->leftJoin("m_dir as dir", "dir.id", "m_kary.m_dir_id")
            ->leftJoin("m_divisi as d", "d.id", "m_kary.m_divisi_id")
            ->leftJoin("m_dept as dp", "dp.id", "m_kary.m_dept_id")
            ->leftJoin("m_zona as z", "z.id", "m_kary.m_zona_id")
            ->leftJoin("m_general as g", "g.id", "m_kary.grading_id")
            ->leftJoin("m_general as c", "c.id", "m_kary.costcontre_id")
            ->leftJoin("m_posisi as p", "p.id", "m_kary.m_posisi_id")
            // ->leftJoin('m_jam_kerja as j','j.id','m_kary.m_jam_kerja_id')
            ->leftJoin("m_general as jk", "jk.id", "m_kary.jk_id")
            ->leftJoin("m_general as prov", "prov.id", "m_kary.provinsi_id")
            ->leftJoin("m_general as kota", "kota.id", "m_kary.kota_id")
            ->leftJoin("m_general as kec", "kec.id", "m_kary.kecamatan_id")
            ->leftJoin("m_general as agama", "agama.id", "m_kary.agama_id")
            ->leftJoin(
                "m_general as gol_darah",
                "gol_darah.id",
                "m_kary.gol_darah_id"
            )
            ->leftJoin(
                "m_general as status_nikah",
                "status_nikah.id",
                "m_kary.status_nikah_id"
            )
            ->leftJoin(
                "m_general as tanggungan",
                "tanggungan.id",
                "m_kary.tanggungan_id"
            )
            ->leftJoin(
                "m_general as costcontre",
                "costcontre.id",
                "m_kary.costcontre_id"
            )
            ->leftJoin("m_comp as sbu", "sbu.id", "m_kary.m_comp_id")
            ->leftJoin("m_subcomp as sub", "sub.id", "m_kary.m_subcomp_id")
            ->leftJoin("m_branch as branch", "branch.id", "m_kary.m_branch_id")
            ->leftJoin("default_users", "default_users.m_kary_id", "m_kary.id")
            ->leftJoin("m_kary as atasan", "m_kary.atasan_id", "atasan.id")
            ->where("m_kary.id", $id_kary)
            ->first();
        if (!$data) {
            $data = $this->defaultDataDiri();
        } else {
            $det_kartu = m_kary_det_kartu::with(["bpjs_tipe"])
                ->where("m_kary_id", @$id_kary ?? 0)
                ->first();
            $det_pemb = m_kary_det_pemb::with([
                "periode_gaji",
                "metode",
                "tipe",
                "bank",
            ])
                ->where("m_kary_id", @$id_kary ?? 0)
                ->first();
            if ($det_kartu) {
                $data["ktp_no"] = $det_kartu->ktp_no ?? null;
                $data["ktp_foto"] = $det_kartu->ktp_foto ?? null;
                $data["pas_foto"] = $det_kartu->pas_foto ?? null;
                $data["kk_no"] = $det_kartu->kk_no ?? null;
                $data["kk_foto"] = $det_kartu->kk_foto ?? null;
                $data["npwp_no"] = $det_kartu->npwp_no ?? null;
                $data["npwp_foto"] = $det_kartu->npwp_foto ?? null;
                $data["npwp_tgl_berlaku"] =
                    $det_kartu->npwp_tgl_berlaku ?? null;
                $data["bpjs_tipe"] = $det_kartu->bpjs_tipe->value ?? null;
                $data["bpjs_tipe_id"] = $det_kartu->bpjs_tipe_id ?? null;
                $data["bpjs_no"] = $det_kartu->bpjs_no ?? null;
                $data["bpjs_no_kesehatan"] =
                    $det_kartu->bpjs_no_kesehatan ?? null;
                $data["bpjs_no_ketenagakerjaan"] =
                    $det_kartu->bpjs_no_ketenagakerjaan ?? null;
                $data["bpjs_foto"] = $det_kartu->bpjs_foto ?? null;
                $data["berkas_lain"] = $det_kartu->berkas_lain ?? null;
                $data["desc_file"] = $det_kartu->desc_file ?? null;
                $data["periode_gaji_id"] = $det_pemb->periode_gaji->id ?? null;
                $data["periode_gaji"] = $det_pemb->periode_gaji->value ?? null;
                $data["metode"] = $det_pemb->metode->value ?? null;
                $data["metode_id"] = $det_pemb->metode->id ?? null;
                $data["tipe"] = $det_pemb->tipe->value ?? null;
                $data["tipe_id"] = $det_pemb->tipe->id ?? null;
                $data["bank"] = $det_pemb->bank->value ?? null;
                $data["bank_id"] = $det_pemb->bank->id ?? null;
                $data["no_rek"] = $det_pemb->no_rek ?? null;
                $data["atas_nama_rek"] = $det_pemb->atas_nama_rek ?? null;
            }
        }
        return $this->helper->customResponse("OK", 200, $data);
    }

    private function uploadFile($file)
    {
        if ($file) {
            $fileName =
                md5(time()) .
                ":::" .
                $file->getClientOriginalName() .
                "." .
                $file->getClientOriginalExtension();
            $file->move(public_path("uploads/m_kary_det_kartu"), $fileName);
            return $fileName;
        }
        return null;
    }

    public function custom_data_diri_update($req)
    {
        try {
            \DB::beginTransaction();
            $id_kary = default_users::where("id", auth()->user()->id)
                ->pluck("m_kary_id")
                ->first();
            $kar = m_kary::where("id", $id_kary)->first();
            if (!$kar) {
                // buat karyawan jika tidak ditemukan kary
                $createHeader = $this->create([
                    "m_comp_id" => $req->m_comp_id,
                    "m_dir_id" => $req->m_dir_id,
                    "m_divisi_id" => $req->m_divisi_id,
                    "m_dept_id" => $req->m_dept_id,
                    "m_zona_id" => $req->m_zona_id,
                    "grading_id" => $req->grading_id ?? null,
                    "costcontre_id" => $req->costcontre_id,
                    "kode" => $req->kode ?? null,
                    "m_posisi_id" => $req->m_posisi_id,
                    "m_jam_kerja_id" => $req->m_jam_kerja_id,
                    "kode_presensi" => $req->kode_presensi ?? null,
                    "nik" => $req->nik,
                    "nama_depan" => $req->nama_depan,
                    "nama_belakang" => $req->nama_belakang,
                    "nama_lengkap" => $req->nama_lengkap,
                    "nama_panggilan" => $req->nama_panggilan,
                    "jk_id" => $req->jk_id,
                    "tempat_lahir" => $req->tempat_lahir,
                    "tgl_lahir" => $req->tgl_lahir,
                    "provinsi_id" => $req->provinsi_id,
                    "kota_id" => $req->kota_id,
                    "kecamatan_id" => $req->kecamatan_id,
                    "kode_pos" => $req->kode_pos,
                    "alamat_asli" => $req->alamat_asli,
                    "alamat_domisili" => $req->alamat_domisili,
                    "no_tlp" => $req->no_tlp,
                    "no_tlp_lainnya" => $req->no_tlp_lainnya,
                    "no_darurat" => $req->no_darurat,
                    "nama_kontak_darurat" => $req->nama_kontak_darurat,
                    "agama_id" => $req->agama_id,
                    "gol_darah_id" => $req->gol_darah_id,
                    "status_nikah_id" => $req->status_nikah_id,
                    "tanggungan_id" => $req->tanggungan_id,
                    "hub_dgn_karyawan" => $req->hub_dgn_karyawan,
                    "cuti_jatah_reguler" => $req->cuti_jatah_reguler,
                    "cuti_sisa_reguler" => $req->cuti_sisa_reguler,
                    "cuti_panjang" => $req->cuti_panjang,
                    "cuti_sisa_panjang" => $req->cuti_sisa_panjang,
                    "status_kary_id" => $req->status_kary_id ?? null,
                    "lama_kontrak_awal" => $req->lama_kontrak_awal ?? null,
                    "lama_kontrak_akhir" => $req->lama_kontrak_akhir ?? null,
                    "tgl_masuk" => $req->tgl_masuk,
                    "tgl_berhenti" => $req->tgl_berhenti ?? null,
                    "alasan_berhenti" => $req->alasan_berhenti ?? null,
                    "uk_baju" => $req->uk_baju,
                    "uk_celana" => $req->uk_celana,
                    "uk_sepatu" => $req->uk_sepatu,
                    "desc" => $req->desc ?? null,
                ]);
                // update user -> isikan m_kary_id
                default_users::where("id", auth()->user()->id)->update([
                    "m_kary_id" => $createHeader->id,
                ]);
            } else {
                $createHeader = m_kary::where("id", $id_kary)->update([
                    "m_comp_id" => $req->m_comp_id ?? $kar->m_comp_id,
                    "m_dir_id" => $req->m_dir_id ?? $kar->m_dir_id,
                    "m_divisi_id" => $req->m_divisi_id ?? $kar->m_divisi_id,
                    "m_dept_id" => $req->m_dept_id ?? $kar->m_dept_id,
                    "m_zona_id" => $req->m_zona_id ?? $kar->m_zona_id,
                    "grading_id" =>
                        $req->grading_id ?? ($kar->grading_id ?? null),
                    "costcontre_id" =>
                        $req->costcontre_id ?? $kar->costcontre_id,
                    "kode" => $req->kode ?? ($kar->kode ?? null),
                    "m_posisi_id" => $req->m_posisi_id ?? $kar->m_posisi_id,
                    "m_jam_kerja_id" =>
                        $req->m_jam_kerja_id ?? $kar->m_jam_kerja_id,
                    "kode_presensi" =>
                        $req->kode_presensi ?? ($kar->kode_presensi ?? null),
                    "nik" => $req->nik ?? $kar->nik,
                    "nama_depan" => $req->nama_depan ?? $kar->nama_depan,
                    "nama_belakang" =>
                        $req->nama_belakang ?? $kar->nama_belakang,
                    "nama_lengkap" => $req->nama_lengkap ?? $kar->nama_lengkap,
                    "nama_panggilan" =>
                        $req->nama_panggilan ?? $kar->nama_panggilan,
                    "jk_id" => $req->jk_id ?? $kar->jk_id,
                    "tempat_lahir" => $req->tempat_lahir ?? $kar->tempat_lahir,
                    "tgl_lahir" => $req->tgl_lahir ?? $kar->tgl_lahir,
                    "provinsi_id" => $req->provinsi_id ?? $kar->provinsi_id,
                    "kota_id" => $req->kota_id ?? $kar->kota_id,
                    "kecamatan_id" => $req->kecamatan_id ?? $kar->kecamatan_id,
                    "kode_pos" => $req->kode_pos ?? $kar->kode_pos,
                    "alamat_asli" => $req->alamat_asli ?? $kar->alamat_asli,
                    "alamat_domisili" =>
                        $req->alamat_domisili ?? $kar->alamat_domisili,
                    "no_tlp" => $req->no_tlp ?? $kar->no_tlp,
                    "no_tlp_lainnya" =>
                        $req->no_tlp_lainnya ?? $kar->no_tlp_lainnya,
                    "no_darurat" => $req->no_darurat ?? $kar->no_darurat,
                    "nama_kontak_darurat" =>
                        $req->nama_kontak_darurat ?? $kar->nama_kontak_darurat,
                    "agama_id" => $req->agama_id ?? $kar->agama_id,
                    "gol_darah_id" => $req->gol_darah_id ?? $kar->gol_darah_id,
                    "status_nikah_id" =>
                        $req->status_nikah_id ?? $kar->status_nikah_id,
                    "tanggungan_id" =>
                        $req->tanggungan_id ?? $kar->tanggungan_id,
                    "hub_dgn_karyawan" =>
                        $req->hub_dgn_karyawan ?? $kar->hub_dgn_karyawan,
                    "cuti_jatah_reguler" =>
                        $req->cuti_jatah_reguler ?? $kar->cuti_jatah_reguler,
                    "cuti_sisa_reguler" =>
                        $req->cuti_sisa_reguler ?? $req->sisa_cuti_reguler ?? $kar->cuti_sisa_reguler,
                    "cuti_panjang" => $req->cuti_panjang ?? $kar->cuti_panjang,
                    "cuti_sisa_panjang" =>
                        $req->cuti_sisa_panjang ?? $kar->cuti_sisa_panjang,
                    "status_kary_id" =>
                        $req->status_kary_id ?? ($kar->status_kary_id ?? null),
                    "lama_kontrak_awal" =>
                        $req->lama_kontrak_awal ??
                        ($kar->lama_kontrak_awal ?? null),
                    "lama_kontrak_akhir" =>
                        $req->lama_kontrak_akhir ??
                        ($kar->lama_kontrak_akhir ?? null),
                    "tgl_masuk" => $req->tgl_masuk ?? $kar->tgl_masuk,
                    "tgl_berhenti" =>
                        $req->tgl_berhenti ?? ($kar->tgl_berhenti ?? null),
                    "alasan_berhenti" =>
                        $req->alasan_berhenti ??
                        ($kar->alasan_berhenti ?? null),
                    "uk_baju" => $req->uk_baju ?? $kar->uk_baju,
                    "uk_celana" => $req->uk_celana ?? $kar->uk_celana,
                    "uk_sepatu" => $req->uk_sepatu ?? $kar->uk_sepatu,
                    "desc" => $req->desc ?? ($kar->desc ?? null),
                ]);
            }
            \DB::commit();

            if ($createHeader) {
                $check = m_kary_det_kartu::where(
                    "m_kary_id",
                    $id_kary
                )->first();
                $check_pemb = m_kary_det_pemb::where(
                    "m_kary_id",
                    $id_kary
                )->first();

                $file = $req->file("ktp_foto");
                $fileName_ktp = $this->uploadFile($file);
                // if(!$fileName_ktp) return $this->helper->customResponse('Foto KTP tidak valid, silahkan melakukan upload ulang file', 422);

                $file = $req->file("pas_foto");
                $fileName_pas = $this->uploadFile($file);
                // if(!$fileName_pas) return $this->helper->customResponse('Pas foto tidak valid, silahkan melakukan upload ulang file', 422);

                $file = $req->file("kk_foto");
                $fileName_kk = $this->uploadFile($file);
                // if(!$fileName_kk) return $this->helper->customResponse('Foto KK tidak valid, silahkan melakukan upload ulang file', 422);

                $file = $req->file("npwp_foto");
                $fileName_npwp = $this->uploadFile($file);
                // if(!$fileName_npwp) return $this->helper->customResponse('Foto NPWP tidak valid, silahkan melakukan upload ulang file', 422);

                $file = $req->file("bpjs_foto");
                $fileName_bpjs = $this->uploadFile($file);
                // if(!$fileName_bpjs) return $this->helper->customResponse('Foto BPJS tidak valid, silahkan melakukan upload ulang file', 422);

                $file = $req->file("berkas_lain");
                $fileName_berkas = $this->uploadFile($file);
                // if(!$fileName_berkas) return $this->helper->customResponse('Upload berkas lain tidak valid, silahkan melakukan upload ulang file', 422);
                \DB::beginTransaction();
                if ($check) {
                    \DB::table("m_kary_det_kartu")
                        ->where("m_kary_id", $id_kary)
                        ->update([
                            "m_kary_id" => $id_kary,
                            "ktp_no" => $req->ktp_no ?? @$check->ktp_no,
                            "ktp_foto" => $fileName_ktp ?? @$check->ktp_foto,
                            "pas_foto" => $fileName_pas ?? @$check->pas_foto,
                            "kk_no" => $req->kk_no ?? @$check->kk_no,
                            "kk_foto" => $fileName_kk ?? @$check->kk_foto,
                            "npwp_no" => $req->npwp_no ?? @$check->npwp_no,
                            "npwp_foto" => $fileName_npwp ?? @$check->npwp_foto,
                            "npwp_tgl_berlaku" =>
                                $req->npwp_tgl_berlaku ??
                                @$check->npwp_tgl_berlaku,
                            "bpjs_tipe_id" =>
                                $req->bpjs_tipe_id ?? @$check->bpjs_tipe_id,
                            "bpjs_no" => $req->bpjs_no ?? @$check->bpjs_no,
                            "bpjs_no_kesehatan" =>
                                $req->bpjs_no_kesehatan ??
                                @$check->bpjs_no_kesehatan,
                            "bpjs_no_ketenagakerjaan" =>
                                $req->bpjs_no_ketenagakerjaan ??
                                @$check->bpjs_no_ketenagakerjaan,
                            "bpjs_foto" => $fileName_bpjs ?? @$check->bpjs_foto,
                            "berkas_lain" =>
                                $fileName_berkas ?? @$check->berkas_lain,
                            "desc_file" =>
                                $req->desc_file ?? @$check->desc_file,
                        ]);
                } else {
                    \DB::table("m_kary_det_kartu")->insert([
                        "m_kary_id" => $id_kary,
                        "ktp_no" => @$req->ktp_no,
                        "ktp_foto" => @$fileName_ktp,
                        "pas_foto" => @$fileName_pas,
                        "kk_no" => @$req->kk_no,
                        "kk_foto" => @$fileName_kk,
                        "npwp_no" => @$req->npwp_no,
                        "npwp_foto" => @$fileName_npwp,
                        "npwp_tgl_berlaku" => @$req->npwp_tgl_berlaku,
                        "bpjs_tipe_id" => @$req->bpjs_tipe_id,
                        "bpjs_no" => @$req->bpjs_no,
                        "bpjs_no_kesehatan" => @$req->bpjs_no_kesehatan,
                        "bpjs_no_ketenagakerjaan" => @$req->bpjs_no_ketenagakerjaan,
                        "bpjs_foto" => @$fileName_bpjs,
                        "berkas_lain" => @$fileName_berkas,
                        "desc_file" => @$req->desc_file,
                    ]);
                }
                \DB::commit();

                \DB::beginTransaction();
                if ($check_pemb) {
                    \DB::table("m_kary_det_pemb")
                        ->where("m_kary_id", $id_kary)
                        ->update([
                            "bank_id" =>
                                @$req->bank_id ?? @$check_pemb->bank_id,
                            "no_rek" => @$req->no_rek ?? @$check_pemb->no_rek,
                            "atas_nama_rek" =>
                                @$req->atas_nama_rek ??
                                @$check_pemb->atas_nama_rek,
                        ]);
                } else {
                    \DB::table("m_kary_det_pemb")->insert([
                        "m_kary_id" => $id_kary,
                        "m_comp_id" => @$req->m_comp_id,
                        "m_dir_id" => @$req->m_dir_id,
                        "periode_gaji_id" => @$req->periode_gaji_id ?? 362,
                        "metode_id" => @$req->metode_id ?? 0,
                        "tipe_id" => @$req->tipe_id ?? 956,
                        "bank_id" => @$req->bank_id ?? 0,
                        "no_rek" => @$req->no_rek ?? 0,
                        "atas_nama_rek" => @$req->atas_nama_rek ?? 0,
                        "desc" => @$req->desc,
                    ]);
                }
                \DB::commit();
            }
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }
        return $this->helper->customResponse("Data diri berhasil diupdate");
    }

    /**
     * collection data pendidikan karyawan
     * for mobile profile
     */

    public function custom_pendidikan($req)
    {
        $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
        $tbl = "m_kary_det_pend";
        $data = m_kary_det_pend::query()
            ->selectRaw(
                "
                k.nama_lengkap karyawan,
                tingkat.value as tingkat,
                kota.value as kota,
                $tbl.*
            "
            )
            ->leftJoin("m_general as tingkat", "tingkat.id", "$tbl.tingkat_id")
            ->leftJoin("m_general as kota", "kota.id", "$tbl.kota_id")
            ->join("m_kary as k", "k.id", "$tbl.m_kary_id")
            ->orderBy("$tbl.created_at", "desc")
            ->where("$tbl.m_kary_id", $id_kary)
            ->get();
        return $this->helper->customResponse("OK", 200, $data);
    }

    public function custom_pendidikan_create($req)
    {
        \DB::beginTransaction();
        $fileName = null;

        if ($req->hasFile("ijazah_foto")) {
            $file = $req->file("ijazah_foto");
            $fileName =
                md5(time()) .
                ":::" .
                $file->getClientOriginalName() .
                "." .
                $file->getClientOriginalExtension();
            $file->move(public_path("uploads/m_kary_det_pend"), $fileName);
        }

        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_pend")->insert([
                "m_kary_id" => $id_kary,
                "tingkat_id" => $req->tingkat_id,
                "nama_sekolah" => $req->nama_sekolah,
                "thn_masuk" => $req->thn_masuk,
                "thn_lulus" => $req->thn_lulus,
                "kota_id" => $req->kota_id,
                "nilai" => $req->nilai,
                "jurusan" => $req->jurusan,
                "is_pend_terakhir" => $req->is_pend_terakhir,
                "ijazah_no" => $req->ijazah_no,
                "ijazah_foto" => $fileName,
                "desc" => $req->desc,
                "creator_id" => auth()->user()->id,
                "created_at" => date("Y-m-d H:i:s"),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pendidikan berhasil ditambahkan"
        );
    }

    public function custom_pendidikan_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $pendidikan = \DB::table("m_kary_det_pend")->find($id);

            if (!$pendidikan) {
                return $this->helper->customResponse(
                    "Data pendidikan tidak ditemukan",
                    404
                );
            }

            $fileName = $pendidikan->ijazah_foto;

            if ($req->hasFile("ijazah_foto")) {
                $oldFilePath = public_path(
                    "uploads/m_kary_det_pend/{$fileName}"
                );
                if ($fileName && file_exists($oldFilePath)) {
                    unlink($oldFilePath);
                }

                $file = $req->file("ijazah_foto");
                $fileName =
                    md5(time()) .
                    ":::" .
                    $file->getClientOriginalName() .
                    "." .
                    $file->getClientOriginalExtension();
                $file->move(public_path("uploads/m_kary_det_pend"), $fileName);
            } else {
                $fileName = $pendidikan->ijazah_foto;
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_pend")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "tingkat_id" => $req->tingkat_id ?? $pendidikan->tingkat_id,
                    "nama_sekolah" =>
                        $req->nama_sekolah ?? $pendidikan->nama_sekolah,
                    "thn_masuk" => $req->thn_masuk ?? $pendidikan->thn_masuk,
                    "thn_lulus" => $req->thn_lulus ?? $pendidikan->thn_lulus,
                    "kota_id" => $req->kota_id ?? $pendidikan->kota_id,
                    "nilai" => $req->nilai ?? $pendidikan->nilai,
                    "jurusan" => $req->jurusan ?? $pendidikan->jurusan,
                    "is_pend_terakhir" =>
                        $req->is_pend_terakhir ?? $pendidikan->is_pend_terakhir,
                    "ijazah_no" => $req->ijazah_no ?? $pendidikan->ijazah_no,
                    "ijazah_foto" => $fileName,
                    "desc" => $req->desc ?? $pendidikan->desc,
                    "creator_id" => auth()->user()->id,
                    "updated_at" => date("Y-m-d H:i:s"),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pendidikan berhasil diperbarui"
        );
    }

    public function custom_pendidikan_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_pend::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pendidikan berhasil dihapus"
        );
    }

    public function custom_keluarga($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_kel::where("m_kary_id", $id_kary)
                ->select(
                    "m_kary_det_kel.*",
                    "keluarga.value AS keluarga",
                    "pend_terakhir.value AS pendidikan",
                    "jk.value AS jenis_kelamin",
                    "pekerjaan.value AS pekerjaan"
                )
                ->leftJoin(
                    "m_general AS keluarga",
                    "m_kary_det_kel.keluarga_id",
                    "=",
                    "keluarga.id"
                )
                ->leftJoin(
                    "m_general AS pend_terakhir",
                    "m_kary_det_kel.pend_terakhir_id",
                    "=",
                    "pend_terakhir.id"
                )
                ->leftJoin(
                    "m_general AS jk",
                    "m_kary_det_kel.jk_id",
                    "=",
                    "jk.id"
                )
                ->leftJoin(
                    "m_general AS pekerjaan",
                    "m_kary_det_kel.pekerjaan_id",
                    "=",
                    "pekerjaan.id"
                )
                ->orderBy("m_kary_det_kel.created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_keluarga_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_kel")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "keluarga_id" => $req->keluarga_id,
                "nama" => $req->nama,
                "pend_terakhir_id" => $req->pend_terakhir_id,
                "jk_id" => $req->jk_id,
                "pekerjaan_id" => $req->pekerjaan_id,
                "usia" => $req->usia,
                "desc" => $req->desc,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data keluarga berhasil ditambahkan"
        );
    }

    public function custom_keluarga_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $keluarga = \DB::table("m_kary_det_kel")->find($id);

            if (!$keluarga) {
                return $this->helper->customResponse(
                    "Data keluarga tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            \DB::table("m_kary_det_kel")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input(
                        "m_comp_id",
                        $keluarga->m_comp_id
                    ),
                    "m_dir_id" => $req->input("m_dir_id", $keluarga->m_dir_id),
                    "keluarga_id" => $req->input(
                        "keluarga_id",
                        $keluarga->keluarga_id
                    ),
                    "nama" => $req->input("nama", $keluarga->nama),
                    "pend_terakhir_id" => $req->input(
                        "pend_terakhir_id",
                        $keluarga->pend_terakhir_id
                    ),
                    "jk_id" => $req->input("jk_id", $keluarga->jk_id),
                    "pekerjaan_id" => $req->input(
                        "pekerjaan_id",
                        $keluarga->pekerjaan_id
                    ),
                    "usia" => $req->input("usia", $keluarga->usia),
                    "desc" => $req->input("desc", $keluarga->desc),
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data keluarga berhasil diperbarui"
        );
    }

    public function custom_keluarga_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_kel::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse("Data keluarga berhasil dihapus");
    }

    public function custom_pelatihan($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_pel::where("m_kary_id", $id_kary)
                ->select("m_kary_det_pel.*", "kota.value AS kota")
                ->leftJoin(
                    "m_general AS kota",
                    "m_kary_det_pel.kota_id",
                    "=",
                    "kota.id"
                )
                ->orderBy("m_kary_det_pel.created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_pelatihan_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_pel")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "nama_pel" => $req->nama_pel,
                "tahun" => $req->tahun,
                "nama_lem" => $req->nama_lem,
                "kota_id" => $req->kota_id ?? null,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pelatihan berhasil ditambahkan"
        );
    }

    public function custom_pelatihan_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $pelatihan = \DB::table("m_kary_det_pel")->find($id);

            if (!$pelatihan) {
                return $this->helper->customResponse(
                    "Data pelatihan tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            \DB::table("m_kary_det_pel")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input(
                        "m_comp_id",
                        $pelatihan->m_comp_id
                    ),
                    "m_dir_id" => $req->input("m_dir_id", $pelatihan->m_dir_id),
                    "nama_pel" => $req->input("nama_pel", $pelatihan->nama_pel),
                    "tahun" => $req->input("tahun", $pelatihan->tahun),
                    "nama_lem" => $req->input("nama_lem", $pelatihan->nama_lem),
                    "kota_id" => $req->input("kota_id", $pelatihan->kota_id),
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pelatihan berhasil diperbarui"
        );
    }

    public function custom_pelatihan_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_pel::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse("Data keluarga berhasil dihapus");
    }

    public function custom_prestasi($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_pres::where("m_kary_id", $id_kary)
                ->select(
                    "m_kary_det_pres.*",
                    "tingkat.value AS tingkat_prestasi"
                )
                ->leftJoin(
                    "m_general AS tingkat",
                    "m_kary_det_pres.tingkat_pres_id",
                    "=",
                    "tingkat.id"
                )
                ->orderBy("m_kary_det_pres.created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_prestasi_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_pres")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "nama_pres" => $req->nama_pres,
                "tahun" => $req->tahun,
                "tingkat_pres_id" => $req->tingkat_pres_id,
                "desc" => $req->desc,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data prestasi berhasil ditambahkan"
        );
    }

    public function custom_prestasi_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $prestasi = \DB::table("m_kary_det_pres")->find($id);

            if (!$prestasi) {
                return $this->helper->customResponse(
                    "Data prestasi tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            \DB::table("m_kary_det_pres")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input(
                        "m_comp_id",
                        $prestasi->m_comp_id
                    ),
                    "m_dir_id" => $req->input("m_dir_id", $prestasi->m_dir_id),
                    "nama_pres" => $req->input(
                        "nama_pres",
                        $prestasi->nama_pres
                    ),
                    "tahun" => $req->input("tahun", $prestasi->tahun),
                    "tingkat_pres_id" => $req->input(
                        "tingkat_pres_id",
                        $prestasi->tingkat_pres_id
                    ),
                    "desc" => $req->input("desc", $prestasi->desc),
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data prestasi berhasil diperbarui"
        );
    }

    public function custom_prestasi_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_pres::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse("Data prestasi berhasil dihapus");
    }

    public function custom_organisasi($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_org::where("m_kary_id", $id_kary)
                ->select(
                    "m_kary_det_org.*",
                    "jenis.value AS jenis_organisasi",
                    "kota.value AS kota"
                )
                ->leftJoin(
                    "m_general AS jenis",
                    "m_kary_det_org.jenis_org_id",
                    "=",
                    "jenis.id"
                )
                ->leftJoin(
                    "m_general AS kota",
                    "m_kary_det_org.kota_id",
                    "=",
                    "kota.id"
                )
                ->orderBy("m_kary_det_org.created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_organisasi_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_org")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "nama" => $req->nama,
                "tahun" => $req->tahun,
                "jenis_org_id" => $req->jenis_org_id,
                "kota_id" => $req->kota_id,
                "posisi" => $req->posisi,
                "desc" => $req->desc,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data organisasi berhasil ditambahkan"
        );
    }

    public function custom_organisasi_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $organisasi = \DB::table("m_kary_det_org")->find($id);

            if (!$organisasi) {
                return $this->helper->customResponse(
                    "Data organisasi tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            \DB::table("m_kary_det_org")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input(
                        "m_comp_id",
                        $organisasi->m_comp_id
                    ),
                    "m_dir_id" => $req->input(
                        "m_dir_id",
                        $organisasi->m_dir_id
                    ),
                    "nama" => $req->input("nama", $organisasi->nama),
                    "tahun" => $req->input("tahun", $organisasi->tahun),
                    "jenis_org_id" => $req->input(
                        "jenis_org_id",
                        $organisasi->jenis_org_id
                    ),
                    "kota_id" => $req->input("kota_id", $organisasi->kota_id),
                    "posisi" => $req->input("posisi", $organisasi->posisi),
                    "desc" => $req->input("desc", $organisasi->desc),
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data organisasi berhasil diperbarui"
        );
    }

    public function custom_organisasi_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_org::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data organisasi berhasil dihapus"
        );
    }

    public function custom_bahasa($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_bhs::where("m_kary_id", $id_kary)
                ->orderBy("created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_bahasa_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;
            \DB::table("m_kary_det_bhs")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "bhs_dikuasai" => $req->bhs_dikuasai,
                "nilai_lisan" => $req->nilai_lisan,
                "nilai_tertulis" => $req->nilai_tertulis,
                "level_lisan" => $req->level_lisan,
                "level_tertulis" => $req->level_tertulis,
                "desc" => $req->desc,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data bahasa berhasil ditambahkan"
        );
    }

    public function custom_bahasa_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $bahasa = \DB::table("m_kary_det_bhs")->find($id);

            if (!$bahasa) {
                return $this->helper->customResponse(
                    "Data bahasa tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            \DB::table("m_kary_det_bhs")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input("m_comp_id", $bahasa->m_comp_id),
                    "m_dir_id" => $req->input("m_dir_id", $bahasa->m_dir_id),
                    "bhs_dikuasai" => $req->input(
                        "bhs_dikuasai",
                        $bahasa->bhs_dikuasai
                    ),
                    "nilai_lisan" => $req->input(
                        "nilai_lisan",
                        $bahasa->nilai_lisan
                    ),
                    "nilai_tertulis" => $req->input(
                        "nilai_tertulis",
                        $bahasa->nilai_tertulis
                    ),
                    "level_lisan" => $req->input(
                        "level_lisan",
                        $bahasa->level_lisan
                    ),
                    "level_tertulis" => $req->input(
                        "level_tertulis",
                        $bahasa->level_tertulis
                    ),
                    "desc" => $req->input("desc", $bahasa->desc),
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse("Data bahasa berhasil diperbarui");
    }

    public function custom_bahasa_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_bhs::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse("Data bahasa berhasil dihapus");
    }

    public function custom_pk($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $data = m_kary_det_pk::where("m_kary_id", $id_kary)
                ->select("m_kary_det_pk.*", "kota.value AS kota")
                ->leftJoin(
                    "m_general AS kota",
                    "m_kary_det_pk.kota_id",
                    "=",
                    "kota.id"
                )
                ->orderBy("m_kary_det_pk.created_at", "desc")
                ->get();

            return $this->helper->customResponse("OK", 200, $data);
        } catch (\Exception $e) {
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_pk_create($req)
    {
        try {
            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $file = $req->file("surat_referensi");
            $fileName_berkas = $this->uploadFile($file);

            \DB::table("m_kary_det_pk")->insert([
                "m_kary_id" => $id_kary,
                "m_comp_id" => $req->m_comp_id ?? null,
                "m_dir_id" => $req->m_dir_id ?? null,
                "instansi" => $req->instansi,
                "bidang_usaha" => $req->bidang_usaha,
                "no_tlp" => $req->no_tlp,
                "posisi" => $req->posisi,
                "thn_masuk" => $req->thn_masuk,
                "thn_keluar" => $req->thn_keluar,
                "alamat_kantor" => $req->alamat_kantor,
                "kota_id" => $req->kota_id,
                "surat_referensi" => $fileName_berkas,
                "creator_id" => auth()->user()->id,
                "last_editor_id" => auth()->user()->id,
                "created_at" => Carbon::now(),
                "updated_at" => Carbon::now(),
            ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pengalaman kerja berhasil ditambahkan"
        );
    }

    public function custom_pk_update($req)
    {
        \DB::beginTransaction();
        $id = $req->id;
        try {
            $pengalaman_kerja = \DB::table("m_kary_det_pk")->find($id);

            if (!$pengalaman_kerja) {
                return $this->helper->customResponse(
                    "Data pengalaman kerja tidak ditemukan",
                    404
                );
            }

            $id_kary = default_users::find(auth()->user()->id)->m_kary_id;

            $file = $req->file("surat_referensi");
            $fileName_berkas = $pengalaman_kerja->surat_referensi;

            if ($file) {
                $oldFilePath = public_path(
                    "uploads/m_kary_det_pk/{$fileName_berkas}"
                );
                if ($fileName_berkas && file_exists($oldFilePath)) {
                    unlink($oldFilePath);
                }
                $fileName_berkas = $this->uploadFile($file);
            } else {
                $fileName_berkas = $pengalaman_kerja->surat_referensi;
            }

            \DB::table("m_kary_det_pk")
                ->where("id", $id)
                ->update([
                    "m_kary_id" => $id_kary,
                    "m_comp_id" => $req->input(
                        "m_comp_id",
                        $pengalaman_kerja->m_comp_id
                    ),
                    "m_dir_id" => $req->input(
                        "m_dir_id",
                        $pengalaman_kerja->m_dir_id
                    ),
                    "instansi" => $req->input(
                        "instansi",
                        $pengalaman_kerja->instansi
                    ),
                    "bidang_usaha" => $req->input(
                        "bidang_usaha",
                        $pengalaman_kerja->bidang_usaha
                    ),
                    "no_tlp" => $req->input(
                        "no_tlp",
                        $pengalaman_kerja->no_tlp
                    ),
                    "posisi" => $req->input(
                        "posisi",
                        $pengalaman_kerja->posisi
                    ),
                    "thn_masuk" => $req->input(
                        "thn_masuk",
                        $pengalaman_kerja->thn_masuk
                    ),
                    "thn_keluar" => $req->input(
                        "thn_keluar",
                        $pengalaman_kerja->thn_keluar
                    ),
                    "alamat_kantor" => $req->input(
                        "alamat_kantor",
                        $pengalaman_kerja->alamat_kantor
                    ),
                    "kota_id" => $req->input(
                        "kota_id",
                        $pengalaman_kerja->kota_id
                    ),
                    "surat_referensi" => $fileName_berkas,
                    "last_editor_id" => auth()->user()->id,
                    "updated_at" => Carbon::now(),
                ]);

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pengalaman kerja berhasil diperbarui"
        );
    }

    public function custom_pk_delete($req)
    {
        \DB::beginTransaction();
        try {
            m_kary_det_pk::find($req->id)->delete();
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }

        return $this->helper->customResponse(
            "Data pengalaman kerja berhasil dihapus"
        );
    }

    public function scopeKaryawanOffice($model)
    {
        return $model
            ->join("m_general", "m_general.id", "m_kary.tipe_jam_kerja_id")
            ->whereRaw("lower(m_general.code) = 'office'");
    }

    public function scopelanding($model)
    {
        return $model
            ->leftJoin("m_branch", "m_branch.id", "m_kary.m_branch_id")
            ->leftJoin("m_posisi", 'm_posisi.id', 'm_kary.m_posisi_id')
            ->select("m_kary.*", "m_branch.name as m_branch.name", "m_branch.id as m_branch.id", "m_posisi.name as m_posisi.name", "m_posisi.id as m_posisi.id");
        //->whereRaw("lower(m_general.code) = 'office'");
    }

    public function scopeKaryawanShift($model)
    {
        return $model
            ->join("m_general", "m_general.id", "m_kary.tipe_jam_kerja_id")
            ->whereRaw("lower(m_general.code) != 'office'")
            ->orWhere("m_kary.tipe_jam_kerja_id", null);
    }

    public function scopeNotInGenerate($model)
    {
        $t_jadwal_kerja_id = app()->request->t_jadwal_kerja_id;

        return $model->whereRaw(
            "
            m_kary.id not in(select d.m_kary_id from t_jadwal_kerja_det d 
            join t_jadwal_kerja t on t.id = d.t_jadwal_kerja_id where t.status = 'POSTED')
            or m_kary.id in(select d.m_kary_id from t_jadwal_kerja_det d 
            join t_jadwal_kerja t on t.id = d.t_jadwal_kerja_id where t.id = ?)
        ",
            [$t_jadwal_kerja_id ?? 0]
        );
    }

    public function scopeStructureOld($model)
    {
        $sbu = filter_var(@request("comp_id"), FILTER_VALIDATE_INT);
        $startLevelFilter = is_numeric(request("start_level"))
            ? (int) request("start_level")
            : 0;
        $endLevelFilter = is_numeric(request("end_level"))
            ? (int) request("end_level")
            : 1;
        if ($sbu) {
            $model = $model->whereHas("m_kary_det_jabatan", function ($query) use ($sbu) {
                $query->where("m_comp_id", $sbu);
            });
        }
        $mkdj = "m_kary_det_jabatan";

        if (!is_null($startLevelFilter) && !is_null($endLevelFilter)) {
            $model = $model->whereHas($mkdj, function ($query) use ($mkdj, $startLevelFilter, $endLevelFilter) {
                $query
                    ->where("is_primary", true)
                    ->leftJoin("m_divisi as md", "md.id", "{$mkdj}.m_divisi_id")
                    ->leftJoin("m_comp as mc", "mc.id", "{$mkdj}.m_comp_id")
                    ->leftJoin(
                        "m_subcomp as msc",
                        "msc.id",
                        "{$mkdj}.m_subcomp_id"
                    )
                    ->leftJoin("m_branch as mb", "mb.id", "{$mkdj}.m_branch_id")
                    ->leftJoin("m_posisi as mp", "mp.id", "{$mkdj}.m_posisi_id")
                    ->whereRaw(
                        "
                        CASE 
                            WHEN {$mkdj}.m_comp_id IS NULL THEN 1
                            WHEN {$mkdj}.m_subcomp_id IS NULL THEN 2
                            WHEN {$mkdj}.m_branch_id IS NULL THEN 3
                            WHEN {$mkdj}.m_divisi_id IS NULL THEN 4
                            ELSE (CAST(md.level AS INTEGER) + 5)
                        END Between ? AND ?
                    ",
                        [$startLevelFilter, $endLevelFilter]
                    );
            });
        }

        return $model
            ->where("m_kary.is_active", true)
            ->with([
                $mkdj => function ($query) use ($mkdj, $startLevelFilter, $endLevelFilter) {
                    $query
                        ->where("{$mkdj}.is_primary", true)
                        ->leftjoin(
                            "m_divisi as md",
                            "md.id",
                            "{$mkdj}.m_divisi_id"
                        )
                        ->leftjoin("m_comp as mc", "mc.id", "{$mkdj}.m_comp_id")
                        ->leftjoin(
                            "m_subcomp as msc",
                            "msc.id",
                            "{$mkdj}.m_subcomp_id"
                        )
                        ->leftjoin(
                            "m_branch as mb",
                            "mb.id",
                            "{$mkdj}.m_branch_id"
                        )
                        ->leftjoin(
                            "m_posisi as mp",
                            "mp.id",
                            "{$mkdj}.m_posisi_id"
                        )
                        ->leftJoin("m_kary as other_kary", function ($join) use ($mkdj) {
                            $join
                                ->on(
                                    "other_kary.m_divisi_id",
                                    "=",
                                    "{$mkdj}.m_divisi_id"
                                )
                                ->on(
                                    "other_kary.id",
                                    "<>",
                                    "{$mkdj}.m_karyawan_id"
                                );
                        })
                        ->leftJoin("m_kary_det_jabatan as okdj", function ($join) {
                            $join
                                ->on("okdj.m_karyawan_id", "=", "other_kary.id")
                                ->where("okdj.is_primary", true);
                        })
                        ->leftJoin(
                            "m_posisi as other_pos",
                            "other_pos.id",
                            "=",
                            "okdj.m_posisi_id"
                        )->selectRaw("{$mkdj}.m_karyawan_id, 
                CAST(md.level AS INT) AS level_divisi,
                {$mkdj}.m_comp_id, {$mkdj}.m_subcomp_id, {$mkdj}.m_branch_id, 
                {$mkdj}.m_divisi_id, md.name as nama_divisi, mc.name as nama_sbu, 
                msc.name as nama_sub, mb.name as nama_branch, mp.name as jabatan, md.parent_id,
                case 
                    when {$mkdj}.m_comp_id is null then '1'
                    when {$mkdj}.m_subcomp_id is null then '2'
                    when {$mkdj}.m_branch_id is null then '3'
                    when {$mkdj}.m_divisi_id is null then '4'
                    else (CAST(md.level AS INTEGER) + 5) -- Cast md.level to INTEGER
                end as level,
                CASE 
                    WHEN mp.is_same_level = TRUE 
                    THEN json_build_object('id', other_kary.id, 'jabatan', other_pos.name, 'nama_karyawan', other_kary.nama_lengkap) 
                    ELSE null
                END AS same_level_with
            ");
                },
            ])
            ->select("m_kary.id", "m_kary.nama_lengkap");
    }

    public function scopeStructure($model)
    {
        $sbu = filter_var(@request("comp_id"), FILTER_VALIDATE_INT);
        $startLevelReq = request("start_level");
        $endLevelReq = request("end_level");

        $startLevelFilter = is_numeric($startLevelReq) ? (int) $startLevelReq : 1;
        $endLevelFilter = is_numeric($endLevelReq) ? (int) $endLevelReq : 6;

        $minLevel = min($startLevelFilter, $endLevelFilter);
        $maxLevel = max($startLevelFilter, $endLevelFilter);

        $mkdj = "m_kary_det_jabatan";

        if ($sbu) {
            $model = $model->whereHas($mkdj, function ($query) use ($mkdj, $sbu) {
                $query->where("{$mkdj}.m_comp_id", $sbu);
            });
        }

        // 1. Filter Karyawan berdasarkan range sequence level jabatan
        if ($minLevel > 0 || $maxLevel < 99) {
            $model = $model->whereHas($mkdj, function ($query) use ($mkdj, $minLevel, $maxLevel) {
                $query->where(function ($q) use ($mkdj) {
                    $q->where("{$mkdj}.is_primary", true)
                        ->orWhereNull("{$mkdj}.is_primary");
                })
                    ->leftJoin("m_level_posisi_d as mlpd_filter", "mlpd_filter.m_posisi_id", "=", "{$mkdj}.m_posisi_id")
                    ->leftJoin("m_level_posisi as mlp_filter", "mlp_filter.id", "=", "mlpd_filter.m_level_posisi_id")
                    ->where(function ($q) use ($minLevel, $maxLevel) {
                        $q->whereBetween("mlp_filter.sequence", [$minLevel, $maxLevel])
                            ->orWhereNull("mlp_filter.sequence");
                    });
            });
        }

        return $model
            ->where("m_kary.is_active", true)
            ->with([
                $mkdj => function ($query) use ($mkdj) {
                    $query->where(function ($q) use ($mkdj) {
                        $q->where("{$mkdj}.is_primary", true)
                            ->orWhereNull("{$mkdj}.is_primary");
                    })
                        ->leftJoin("m_divisi as md", "md.id", "{$mkdj}.m_divisi_id")
                        ->leftJoin("m_comp as mc", "mc.id", "{$mkdj}.m_comp_id")
                        ->leftJoin("m_subcomp as msc", "msc.id", "{$mkdj}.m_subcomp_id")
                        ->leftJoin("m_branch as mb", "mb.id", "{$mkdj}.m_branch_id")
                        ->leftJoin("m_posisi as mp", "mp.id", "{$mkdj}.m_posisi_id")
                        ->leftJoin("m_level_posisi_d as mlpd", "mlpd.m_posisi_id", "=", "mp.id")
                        ->leftJoin("m_level_posisi as mlp", "mlp.id", "=", "mlpd.m_level_posisi_id")
                        ->orderBy("mlp.sequence", "desc")
                        ->selectRaw("
                        {$mkdj}.id as det_id,
                        {$mkdj}.m_karyawan_id, 
                        {$mkdj}.m_kary_id, 
                        {$mkdj}.m_comp_id, 
                        {$mkdj}.m_subcomp_id, 
                        {$mkdj}.m_branch_id, 
                        {$mkdj}.m_divisi_id, 
                        md.name as nama_divisi, 
                        mc.name as nama_sbu, 
                        msc.name as nama_sub, 
                        mb.name as nama_branch, 
                        mp.name as jabatan, 
                        md.parent_id, 
                        COALESCE(mlp.sequence, 1) as level, 
                        mlp.level_name
                    ");
                },
            ])
            ->select("m_kary.id", "m_kary.nama_lengkap", "m_kary.atasan_id");
    }

    public function custom_structure($req)
    {
        $comp_id = $req->comp_id ?? 9;
        $startLevelFilter = is_numeric(request("start_level")) ? (int) request("start_level") : 0;
        $endLevelFilter = is_numeric(request("end_level")) ? (int) request("end_level") : 99;

        $structure = m_subcomp::with([
            'm_branch' => function ($q) {
                $q->select('id', 'm_subcomp_id', 'name');
                $q->with([
                    'm_divisi' => function ($q2) {
                        // Ambil yang paling atas dulu (Parent)
                        $q2->whereNull('parent_id')
                            ->select('id', 'm_branch_id', 'name', 'parent_id')
                            ->with([
                                'general_name:id,value',
                                // Ambil anaknya, dan ambil bapak dari anaknya (untuk label name)
                                'child_divisi' => function ($q3) {
                            $q3->with(['name:id,value']);
                        }
                            ]);
                    }
                ]);
            }
        ])
            ->where('m_comp_id', $comp_id)
            ->get(['id', 'm_comp_id', 'name']);

        $structure->each(function ($subcomp) {
            $subcomp->m_branch?->each(function ($branch) {
                $branch->m_divisi?->transform(function ($divisi) {
                    return $this->formatDivisi($divisi);
                });
            });
        });

        return response()->json(['status' => 'success', 'data' => $structure], 200);
    }

    public function scopeStructureTest($model)
    {
        $sbu = filter_var(@request("comp_id"), FILTER_VALIDATE_INT);
        if ($sbu) {
            $model = $model->whereHas("m_kary_det_jabatan", function ($query) use ($sbu) {
                $query->where("m_comp_id", $sbu);
            });
        }

        return $model
            ->join(
                "m_kary_det_jabatan as mkdj",
                "mkdj.m_karyawan_id",
                "=",
                "m_kary.id"
            )
            ->leftJoin("m_divisi as md", "md.id", "=", "mkdj.m_divisi_id")
            ->leftJoin("m_comp as mc", "mc.id", "=", "mkdj.m_comp_id")
            ->leftJoin("m_subcomp as msc", "msc.id", "=", "mkdj.m_subcomp_id")
            ->leftJoin("m_branch as mb", "mb.id", "=", "mkdj.m_branch_id")
            ->where("mkdj.is_primary", true)
            ->select("m_kary.nama_lengkap")->selectRaw("
                m_kary.nama_lengkap,
                m_posisi.desc_kerja,
                mkdj.m_karyawan_id,
                md.level as level_divisi,
                mkdj.m_comp_id,
                mkdj.m_subcomp_id,
                mkdj.m_branch_id,
                mkdj.m_divisi_id,
                md.name as nama_divisi,
                mc.name as nama_sbu,
                msc.name as nama_sub,
                mb.name as nama_branch,
                CASE 
                    WHEN mkdj.m_comp_id IS NULL THEN '1'
                    WHEN mkdj.m_subcomp_id IS NULL THEN '2'
                    WHEN mkdj.m_branch_id IS NULL THEN '3'
                    WHEN mkdj.m_divisi_id IS NULL THEN '4'
                    ELSE (CAST(md.level AS INTEGER) + 5)
                END as level
            ");
    }

    public function scopeSubordinate($model)
    {
        $atasanId = request("kary_id");
        $respo_id = request("respo_id") ?? 0;
        $respo_det = m_respo_d::where("m_respo_id", $respo_id)->get();
        if ($respo_det->count() > 0) {
            foreach ($respo_det as $r) {
                if ($r->m_role?->name === "HC") {
                    return $model;
                }
            }
        }

        return $model->where("m_kary.atasan_id", $atasanId);
    }

    public function scopeatasan($model)
    {
        $atasan_id =
            default_users::find(auth()->user()->id)?->m_kary_id ?? null;
        if ($atasan_id) {
            return $model->where("m_kary.atasan_id", $atasan_id);
        } else {
            return $model;
        }
    }

    //filter karyawan yang os dan harian
    public function scopeos($model)
    {
        $status_os = m_general::where(function ($q) {
            $q->where("group", "STATUS KARYAWAN OUTSOURCE")
              ->orWhereRaw("upper(value) like '%HARIAN%'")
              ->orWhereRaw("upper(code) like '%HARIAN%'")
              ->orWhereRaw("upper(value) like '%OUTSOURCE%'")
              ->orWhereRaw("upper(code) like '%OUTSOURCE%'");
        })->pluck("id")->toArray();

        $authUser = auth()->user();
        $osId = request("m_os_id") ?: ($authUser->m_os_id ?? null);
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        return $model->where(function ($q) use ($status_os) {
            if (!empty($status_os)) {
                $q->whereIn("m_kary.status_kary_id", $status_os)
                  ->orWhereNotNull("m_kary.m_company_outsourcing_id");
            } else {
                $q->whereNotNull("m_kary.m_company_outsourcing_id");
            }
        })
        ->when(!empty($osId), function ($q) use ($osId) {
            $q->where(function ($sub) use ($osId) {
                $sub->where("m_kary.m_company_outsourcing_id", $osId)
                    ->orWhereNull("m_kary.m_company_outsourcing_id");
            });
        });
    }

    //harian internal (hanya karyawan internal non-outsource)
    public function scopeharianinternal($model)
    {
        $status_os = m_general::where(
            "group",
            "STATUS KARYAWAN"
        )
            ->where("value", "HARIAN")
            ->pluck("id");

        return $model->whereIn("m_kary.status_kary_id", $status_os)
            ->whereNull("m_kary.m_company_outsourcing_id");
    }

    //filter karyawan reguler (bukan outsource dan bukan harian)
    public function scopenonos($model)
    {
        return $model->where(function ($q) {
            $q->whereNull("m_kary.m_company_outsourcing_id")
              ->whereNotExists(function ($sub) {
                  $sub->select(\DB::raw(1))
                      ->from('m_general as mg')
                      ->whereColumn('mg.id', 'm_kary.status_kary_id')
                      ->where(function ($sub2) {
                          $sub2->whereRaw("UPPER(mg.value) LIKE '%HARIAN%'")
                               ->orWhereRaw("UPPER(mg.value) LIKE '%OUTSOURCE%'")
                               ->orWhere('mg.group', 'STATUS KARYAWAN OUTSOURCE');
                      });
              });
        });
    }

    //filter karyawan by respo
    public function scoperespo($model)
    {
        $m_subcomp_id = request("m_subcomp_id");
        $m_branch_id = request("m_branch_id");

        if (empty($m_subcomp_id) || $m_subcomp_id === "null" || $m_subcomp_id === "undefined" || $m_subcomp_id === "[object Object]") {
            $m_subcomp_id = null;
        }
        if (empty($m_branch_id) || $m_branch_id === "null" || $m_branch_id === "undefined" || $m_branch_id === "[object Object]") {
            $m_branch_id = null;
        }

        $this->filterPtOs($model);

        return $model
            ->when($m_subcomp_id, function ($q) use ($m_subcomp_id) {
                if (is_numeric($m_subcomp_id)) {
                    $q->where("m_kary.m_subcomp_id", $m_subcomp_id);
                } else if (is_array($m_subcomp_id)) {
                    $q->whereIn("m_kary.m_subcomp_id", $m_subcomp_id);
                }
            })
            ->when($m_branch_id, function ($q) use ($m_branch_id) {
                if (is_numeric($m_branch_id)) {
                    $q->where("m_kary.m_branch_id", $m_branch_id);
                } else if (is_array($m_branch_id)) {
                    $q->whereIn("m_kary.m_branch_id", $m_branch_id);
                }
            });
    }

    // Jangkauan PT OS (Multi-Tenant Admin OS): user dari PT outsource hanya melihat karyawan PT-nya
    // sendiri, ditambah karyawan yang PT-nya belum diisi.
    private function filterPtOs($model)
    {
        $authUser = auth()->user();
        $osId = request("m_os_id") ?: ($authUser->m_os_id ?? null);
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        return $model->when(!empty($osId), function ($q) use ($osId) {
            $q->where(function ($sub) use ($osId) {
                $sub->where("m_kary.m_company_outsourcing_id", $osId)
                    ->orWhereNull("m_kary.m_company_outsourcing_id");
            });
        });
    }

    // Filter respo khusus menu Karyawan OS: sama seperti scoperespo (termasuk jangkauan PT OS), tetapi karyawan
    // yang cabang/sub company-nya masih kosong ikut tampil, supaya bisa ditemukan dan dilengkapi.
    // Setelah terisi, ikut filter respo biasa.
    public function scoperespo_os($model)
    {
        $this->filterPtOs($model);

        $bersih = function ($v) {
            return (empty($v) || in_array($v, ["null", "undefined", "[object Object]"], true)) ? null : $v;
        };
        $m_subcomp_id = $bersih(request("m_subcomp_id"));
        $m_branch_id = $bersih(request("m_branch_id"));

        if ($m_branch_id && is_numeric($m_branch_id)) {
            $subcompCabang = \DB::table('m_branch')->where('id', $m_branch_id)->value('m_subcomp_id');
            return $model->where(function ($q) use ($m_branch_id, $subcompCabang) {
                $q->where('m_kary.m_branch_id', $m_branch_id)
                  ->orWhere(function ($q2) use ($subcompCabang) {
                      $q2->whereNull('m_kary.m_branch_id')
                         ->where(function ($q3) use ($subcompCabang) {
                             $q3->whereNull('m_kary.m_subcomp_id');
                             if ($subcompCabang) {
                                 $q3->orWhere('m_kary.m_subcomp_id', $subcompCabang);
                             }
                         });
                  });
            });
        }

        if ($m_subcomp_id && is_numeric($m_subcomp_id)) {
            return $model->where(function ($q) use ($m_subcomp_id) {
                $q->where('m_kary.m_subcomp_id', $m_subcomp_id)
                  ->orWhere(function ($q2) use ($m_subcomp_id) {
                      $q2->whereNull('m_kary.m_subcomp_id')
                         ->where(function ($q3) use ($m_subcomp_id) {
                             $q3->whereNull('m_kary.m_branch_id')
                                ->orWhereIn('m_kary.m_branch_id', \DB::table('m_branch')->where('m_subcomp_id', $m_subcomp_id)->select('id'));
                         });
                  });
            });
        }

        return $model;
    }

    public function scopejabatan($model)
    {
        $today = \Carbon\Carbon::now()->toDateString();

        $latestJadwal = \DB::table('t_jadwal_kerja_d_n')
            ->select('m_kary_id', \DB::raw('MAX(start_date) as latest_date'))
            ->where('status', 'AKTIF')
            ->where('start_date', '<=', $today)
            ->groupBy('m_kary_id');

        return $model
            ->leftJoin('m_comp', 'm_comp.id', '=', 'm_kary.m_comp_id')
            ->leftJoin('m_branch', 'm_branch.id', '=', 'm_kary.m_branch_id')
            ->leftJoin('m_divisi', 'm_divisi.id', '=', 'm_kary.m_divisi_id')
            ->leftJoin('m_general', 'm_general.id', '=', 'm_divisi.name')
            ->leftJoin('m_posisi', 'm_posisi.id', '=', 'm_kary.m_posisi_id')

            ->joinSub($latestJadwal, 'latest_j', function ($join) {
                $join->on('m_kary.id', '=', 'latest_j.m_kary_id');
            })
            ->join('t_jadwal_kerja_d_n as d', function ($join) {
                $join->on('d.m_kary_id', '=', 'latest_j.m_kary_id')
                    ->on('d.start_date', '=', 'latest_j.latest_date');
            })
            ->whereRaw('d.id = (SELECT MAX(id) FROM t_jadwal_kerja_d_n WHERE m_kary_id = d.m_kary_id AND start_date = d.start_date AND status = \'AKTIF\')')
            ->join('t_jadwal_kerja_n as n', 'n.id', '=', 'd.t_jadwal_kerja_n_id')


            ->select(
                'm_kary.*',
                'm_comp.name as m_comp.name',
                'm_branch.name as m_branch.name',
                'm_general.value as m_general.value',
                'm_posisi.name as m_posisi.name',
                'n.keterangan as t_jadwal_kerja_n.keterangan',
                'n.id as t_jadwal_kerja_n.id'
            );
    }

    public function scopejadwal($model)
    {
        $today = \Carbon\Carbon::now()->toDateString();

        $latestJadwal = \DB::table('t_jadwal_kerja_d_n')
            ->select('m_kary_id', \DB::raw('MAX(start_date) as latest_date'))
            ->where('status', 'AKTIF')
            ->where('start_date', '<=', $today)
            ->groupBy('m_kary_id');

        return $model
            ->joinSub($latestJadwal, 'latest_j', function ($join) {
                $join->on('m_kary.id', '=', 'latest_j.m_kary_id');
            })
            ->join('t_jadwal_kerja_d_n as d', function ($join) {
                $join->on('d.m_kary_id', '=', 'latest_j.m_kary_id')
                    ->on('d.start_date', '=', 'latest_j.latest_date');
            })
            ->whereRaw('d.id = (SELECT MAX(id) FROM t_jadwal_kerja_d_n WHERE m_kary_id = d.m_kary_id AND start_date = d.start_date AND status = \'AKTIF\')')

            ->join('t_jadwal_kerja_n as n', 'n.id', '=', 'd.t_jadwal_kerja_n_id')

            ->select(
                'm_kary.*',
                'n.keterangan as t_jadwal_kerja_n.keterangan',
                'n.id as t_jadwal_kerja_n.id'
            );
    }

    /**
     * Filter karyawan yang belum memiliki jadwal kerja aktif di t_jadwal_kerja_d_n (t_jadwal_kerja_kary).
     */
    public function scopetanpa_jadwal($model)
    {
        return $model->whereNotExists(function ($sub) {
            $sub->select(\DB::raw(1))
                ->from('t_jadwal_kerja_d_n as jdn')
                ->join('t_jadwal_kerja_n as jn', 'jn.id', '=', 'jdn.t_jadwal_kerja_n_id')
                ->whereColumn('jdn.m_kary_id', 'm_kary.id')
                ->whereRaw("UPPER(COALESCE(jdn.status, '')) IN ('AKTIF', 'ACTIVE')");
        });
    }

    public function scopehigherlevelOLD($model)
    {
        $m_kary = m_kary::whereHas("default_users", function ($q) {
            $q->where("id", auth()->user()->id);
        })->first();

        $level = m_level_posisi::whereHas("m_level_posisi_d", function ($q) use ($m_kary) {
            $q->where("m_posisi_id", $m_kary->m_posisi_id);
        })->first();

        // dd($level);

        $maxLevel = m_level_posisi::max("sequence");
        // dd($maxLevel);
        // dd($level->sequence);
        if ($level && $level?->sequence < $maxLevel) {
            return $model
                ->join(
                    "m_level_posisi_d as ld",
                    "ld.m_posisi_id",
                    "m_kary.m_posisi_id"
                )
                ->join("m_level_posisi as l", "l.id", "ld.m_level_posisi_id")
                ->where("l.sequence", ">", $level?->sequence);
        } else {
            return $model;
        }

        // return $model->whereHas('m_posisi.m_level_posisi_d.m_level_posisi', function($q) use ($level) {
        //     $q->where('sequence', '>', $level->sequence);
        // });
    }

    public function scopehigherlevel($query)
    {
        $m_kary = m_kary::whereHas("default_users", function ($q) {
            $q->where("id", auth()->id());
        })->first();

        if (app()->request?->t_m_kary_id && is_numeric(app()->request->t_m_kary_id)) {
            $m_kary = m_kary::find(app()->request->t_m_kary_id);
        }

        if (!$m_kary) {
            return $query->whereRaw("1 = 0");
        }

        $divisiIds = [];
        $currentDivisiId = $m_kary->m_divisi_id;

        while ($currentDivisiId) {
            $divisiIds[] = $currentDivisiId;

            $currentDivisiId = \DB::table("m_divisi")
                ->where("id", $currentDivisiId)
                ->value("parent_id");
        }

        $posisiId = (app()->request?->m_posisi_id && is_numeric(app()->request->m_posisi_id))
            ? app()->request->m_posisi_id
            : $m_kary->m_posisi_id;

        $level = null;
        if ($posisiId) {
            $level = m_level_posisi::whereHas("m_level_posisi_d", function ($q) use ($posisiId) {
                $q->where("m_posisi_id", $posisiId);
            })->first();
        }

        $maxLevel = m_level_posisi::max("sequence");

        return $query
            ->where("m_kary.id", "!=", $m_kary->id)
            ->when(!empty($divisiIds), function ($q) use ($divisiIds) {
                $q->where(function ($subQ) use ($divisiIds) {
                    $subQ->whereIn("m_kary.m_divisi_id", $divisiIds)
                        ->orWhereNull("m_kary.m_divisi_id")
                        ->orWhereExists(function ($query) {
                            $query->select(\DB::raw(1))
                                ->from('m_level_posisi_d as ld_h')
                                ->join('m_level_posisi as l_h', 'l_h.id', '=', 'ld_h.m_level_posisi_id')
                                ->whereColumn('ld_h.m_posisi_id', 'm_kary.m_posisi_id')
                                ->where('l_h.sequence', '>=', 5);
                        });
                });
            })
            ->when($level && $level->sequence < $maxLevel, function ($q) use ($level) {
                $q->where(function ($subQ) use ($level) {
                    $subQ->whereExists(function ($query) use ($level) {
                        $query->select(\DB::raw(1))
                            ->from('m_level_posisi_d as ld')
                            ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                            ->whereColumn('ld.m_posisi_id', 'm_kary.m_posisi_id')
                            ->where('l.sequence', '>', $level->sequence);
                    })->orWhereExists(function ($query) use ($level) {
                        $query->select(\DB::raw(1))
                            ->from('m_kary_det_jabatan as mkdj')
                            ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'mkdj.m_posisi_id')
                            ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                            ->where(function ($joinKary) {
                                $joinKary->whereColumn('mkdj.m_karyawan_id', 'm_kary.id')
                                    ->orWhereColumn('mkdj.m_kary_id', 'm_kary.id');
                            })
                            ->where('l.sequence', '>', $level->sequence);
                    });
                });
            });
    }

    public function scopeLowerLevelOLD($query)
    {
        $m_kary = m_kary::whereHas("default_users", function ($q) {
            $q->where("id", auth()->user()->id);
        })->first();

        if (!$m_kary || !$m_kary->m_posisi_id) {
            return $query->whereRaw("1 = 0");
        }

        $level = m_level_posisi::whereHas("m_level_posisi_d", function ($q) use ($m_kary) {
            $q->where("m_posisi_id", $m_kary->m_posisi_id);
        })->first();

        if (!$level) {
            return $query->whereRaw("1 = 0");
        }

        return $query
            ->join(
                "m_level_posisi_d as ld",
                "ld.m_posisi_id",
                "=",
                "m_kary.m_posisi_id"
            )
            ->join("m_level_posisi as l", "l.id", "=", "ld.m_level_posisi_id")
            ->where("l.sequence", "<", $level->sequence)
            ->select("m_kary.*");
    }

    public function scopeLowerLevel($query)
    {
        $m_kary = m_kary::whereHas("default_users", function ($q) {
            $q->where("id", auth()->id());
        })->first();

        if (!$m_kary || !$m_kary->m_posisi_id) {
            return $query->whereRaw("1 = 0");
        }

        $divisiIds = [];
        $currentDivisiId = $m_kary->m_divisi_id;

        while ($currentDivisiId) {
            $divisiIds[] = $currentDivisiId;
            $currentDivisiId = \DB::table("m_divisi")
                ->where("id", $currentDivisiId)
                ->value("parent_id");
        }

        $level = m_level_posisi::whereHas("m_level_posisi_d", function ($q) use ($m_kary) {
            $q->where("m_posisi_id", $m_kary->m_posisi_id);
        })->first();

        if (!$level) {
            return $query->whereRaw("1 = 0");
        }

        return $query
            ->select("m_kary.*")
            ->whereIn("m_kary.m_divisi_id", $divisiIds)
            ->join(
                "m_level_posisi_d as ld",
                "ld.m_posisi_id",
                "=",
                "m_kary.m_posisi_id"
            )
            ->join("m_level_posisi as l", "l.id", "=", "ld.m_level_posisi_id")
            ->where("l.sequence", "<", $level->sequence);
    }

    public static function getSubordinateIds($userId = null)
    {
        $userId = $userId ?? (auth()->user()?->id ?? auth()->id());
        if (!$userId) return [];

        $userObj = default_users::find($userId);
        $myKaryId = $userObj?->m_kary_id;

        if (!$myKaryId) {
            $myKary = \DB::table('m_kary')->where('id', $userId)->first();
            $myKaryId = $myKary?->id;
        } else {
            $myKary = \DB::table('m_kary')->where('id', $myKaryId)->first();
        }

        if (!$myKary) return [];

        $myPosisiId = $myKary->m_posisi_id;
        $myDivisiId = $myKary->m_divisi_id;

        // 1. Get user's level sequence from primary position or m_kary_det_jabatan
        $mySequence = null;
        if ($myPosisiId) {
            $myLevel = \DB::table('m_level_posisi_d as lpd')
                ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                ->where('lpd.m_posisi_id', $myPosisiId)
                ->where('lp.is_active', true)
                ->select('lp.sequence')
                ->first();
            $mySequence = $myLevel?->sequence ?? null;
        }

        if (!$mySequence) {
            $myDetJab = \DB::table('m_kary_det_jabatan as mkdj')
                ->join('m_level_posisi_d as lpd', 'lpd.m_posisi_id', '=', 'mkdj.m_posisi_id')
                ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                ->where(function($q) use ($myKaryId) {
                    $q->where('mkdj.m_karyawan_id', $myKaryId)
                      ->orWhere('mkdj.m_kary_id', $myKaryId);
                })
                ->where('mkdj.is_active', true)
                ->where('lp.is_active', true)
                ->orderBy('lp.sequence', 'desc')
                ->select('lp.sequence')
                ->first();
            $mySequence = $myDetJab?->sequence ?? null;
        }

        // 2. Get division tree (current division + child divisions)
        $divisiIds = [];
        if ($myDivisiId) {
            $divisiIds[] = (int)$myDivisiId;
            try {
                $divTree = \DB::select("
                    WITH RECURSIVE div_tree AS (
                        SELECT id FROM m_divisi WHERE id = ?
                        UNION ALL
                        SELECT d.id FROM m_divisi d
                        INNER JOIN div_tree dt ON d.parent_id = dt.id
                    )
                    SELECT id FROM div_tree
                ", [$myDivisiId]);
                $divisiIds = array_map('intval', array_column($divTree, 'id'));
            } catch (\Throwable $e) {
                $children = \DB::table('m_divisi')->where('parent_id', $myDivisiId)->pluck('id')->toArray();
                $divisiIds = array_merge($divisiIds, array_map('intval', $children));
            }
        }

        // 3. Find subordinates with lower level in same division/sub-divisions, or fallback atasan_id
        $query = \DB::table('m_kary as k')
            ->where('k.id', '!=', $myKaryId)
            ->where('k.is_active', true);

        $query->where(function($mainQ) use ($myKaryId, $mySequence, $divisiIds) {
            if ($mySequence !== null) {
                $mainQ->where(function($q) use ($mySequence, $divisiIds) {
                    if (!empty($divisiIds)) {
                        $q->where(function($divQ) use ($divisiIds) {
                            $divQ->whereIn('k.m_divisi_id', $divisiIds)
                                 ->orWhereExists(function($exDiv) use ($divisiIds) {
                                     $exDiv->select(\DB::raw(1))
                                         ->from('m_kary_det_jabatan as mkdj')
                                         ->where(function($joinK) {
                                             $joinK->whereColumn('mkdj.m_karyawan_id', 'k.id')
                                                   ->orWhereColumn('mkdj.m_kary_id', 'k.id');
                                         })
                                         ->where('mkdj.is_active', true)
                                         ->whereIn('mkdj.m_divisi_id', $divisiIds);
                                 });
                        });
                    }

                    $q->where(function($subQ) use ($mySequence) {
                        $subQ->whereExists(function($ex) use ($mySequence) {
                            $ex->select(\DB::raw(1))
                                ->from('m_level_posisi_d as ld')
                                ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                                ->whereColumn('ld.m_posisi_id', 'k.m_posisi_id')
                                ->where('l.sequence', '<', $mySequence);
                        })->orWhereExists(function($ex) use ($mySequence) {
                            $ex->select(\DB::raw(1))
                                ->from('m_kary_det_jabatan as mkdj')
                                ->join('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'mkdj.m_posisi_id')
                                ->join('m_level_posisi as l', 'l.id', '=', 'ld.m_level_posisi_id')
                                ->where(function($joinK) {
                                    $joinK->whereColumn('mkdj.m_karyawan_id', 'k.id')
                                          ->orWhereColumn('mkdj.m_kary_id', 'k.id');
                                })
                                ->where('mkdj.is_active', true)
                                ->where('l.sequence', '<', $mySequence);
                        });
                    });
                });
            }

            $mainQ->orWhere('k.atasan_id', $myKaryId);
        });

        $subIds = $query->pluck('k.id')->toArray();
        return array_values(array_unique(array_map('intval', $subIds)));
    }

    public static function getDirectSubordinateIds($userId = null)
    {
        $userId = $userId ?? (auth()->user()?->id ?? auth()->id());
        if (!$userId) return [];

        $userObj = default_users::find($userId);
        $myKaryId = $userObj?->m_kary_id;

        if (!$myKaryId) {
            $myKary = \DB::table('m_kary')->where('id', $userId)->first();
            $myKaryId = $myKary?->id;
        } else {
            $myKary = \DB::table('m_kary')->where('id', $myKaryId)->first();
        }

        if (!$myKary) return [];

        $myPosisiId = $myKary->m_posisi_id;
        $myDivisiId = $myKary->m_divisi_id;

        // 1. Ambil sequence level atasan
        $mySequence = null;
        if ($myPosisiId) {
            $myLevel = \DB::table('m_level_posisi_d as lpd')
                ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                ->where('lpd.m_posisi_id', $myPosisiId)
                ->where('lp.is_active', true)
                ->select('lp.sequence')
                ->first();
            $mySequence = $myLevel?->sequence ?? null;
        }

        if (!$mySequence) {
            $myDetJab = \DB::table('m_kary_det_jabatan as mkdj')
                ->join('m_level_posisi_d as lpd', 'lpd.m_posisi_id', '=', 'mkdj.m_posisi_id')
                ->join('m_level_posisi as lp', 'lp.id', '=', 'lpd.m_level_posisi_id')
                ->where(function($q) use ($myKaryId) {
                    $q->where('mkdj.m_karyawan_id', $myKaryId)
                      ->orWhere('mkdj.m_kary_id', $myKaryId);
                })
                ->where('mkdj.is_active', true)
                ->where('lp.is_active', true)
                ->orderBy('lp.sequence', 'desc')
                ->select('lp.sequence')
                ->first();
            $mySequence = $myDetJab?->sequence ?? null;
        }

        // 2. Query bawahan langsung berdasarkan hirarki murni divisi
        if (!$myDivisiId || $mySequence === null) {
            return [];
        }

        // Ambil semua karyawan aktif di divisi tersebut selain user sendiri
        $divKary = \DB::table('m_kary as k')
            ->leftJoin('m_level_posisi_d as ld', 'ld.m_posisi_id', '=', 'k.m_posisi_id')
            ->leftJoin('m_level_posisi as lp', 'lp.id', '=', 'ld.m_level_posisi_id')
            ->where('k.id', '!=', $myKaryId)
            ->where('k.m_divisi_id', $myDivisiId)
            ->where('k.is_active', true)
            ->select('k.id', 'lp.sequence')
            ->get();

        $directSubIds = [];
        foreach ($divKary as $karyItem) {
            $kSeq = $karyItem->sequence !== null ? (int)$karyItem->sequence : 1;
            // Menampilkan semua karyawan di divisi yang levelnya di bawah atasan login
            if ($kSeq < $mySequence) {
                $directSubIds[] = (int)$karyItem->id;
            }
        }

        return array_values(array_unique($directSubIds));
    }

    public function scopeBawahanLangsung($query)
    {
        $ids = self::getDirectSubordinateIds();

        if (empty($ids)) {
            return $query->whereRaw("1 = 0");
        }

        return $query->whereIn('m_kary.id', $ids);
    }

    public function scopeBawahan($query)
    {
        $ids = self::getSubordinateIds();

        if (empty($ids)) {
            return $query->whereRaw("1 = 0");
        }

        return $query->whereIn('m_kary.id', $ids);
    }

    public function public_getKary($req)
    {
        return $this->custom_getKary($req);
    }

    public function custom_getKary($req)
    {
        $branch_id = $req->branch_id ?? null;
        $subcode = $req->kode_sub ?? null;
        $subcomp_id = $req->subcomp_id ?? null;
        $os_id = $req->m_os_id ?? null;
        $kary_id = $req->kary_id ?? null;
        $search = $req->search ?? null;
        // dd($req->kode_sub);
        // dd(m_kary::get());

        $m_kary = m_kary::where(function ($query) use ($subcomp_id, $branch_id, $subcode) {
            $query
                ->when(
                    $subcomp_id,
                    fn($q) => $q->where("m_subcomp_id", $subcomp_id)
                )
                ->when(
                    $branch_id,
                    fn($q) => $q->where("m_branch_id", $branch_id)
                )
                ->when($subcode, function ($q) use ($subcode) {
                    $q->whereHas(
                        "m_subcomp",
                        fn($q2) => $q2->where("code", $subcode)
                    );
                });
        })

            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query
                        ->where("kode", "ILIKE", "%{$search}%")
                        ->orWhere("nama_lengkap", "ILIKE", "%{$search}%");
                });
            })
            ->when($req->filter_kode, function ($q) use ($req) {
                $q->where("kode", "ILIKE", "%{$req->filter_kode}%");
            })
            ->when($req->filter_nik, function ($q) use ($req) {
                $q->where("nik", "ILIKE", "%{$req->filter_nik}%");
            })
            ->when($req->filter_nama_lengkap, function ($q) use ($req) {
                $q->where(
                    "nama_lengkap",
                    "ILIKE",
                    "%{$req->filter_nama_lengkap}%"
                );
            })
            ->when($req->filter_nama_atasan, function ($q) use ($req) {
                $q->whereHas("atasan", function ($q2) use ($req) {
                    $q2->where(
                        "nama_lengkap",
                        "ILIKE",
                        "%{$req->filter_nama_atasan}%"
                    );
                });
            })
            ->when($req->filter_branch, function ($q) use ($req) {
                $q->whereHas("m_branch", function ($q2) use ($req) {
                    $q2->where("name", "ILIKE", "%{$req->filter_branch}%");
                });
            })
            ->get()
            ->map(function ($kary) {
                return [
                    "id" => $kary->id,
                    "kode" => $kary->kode,
                    "nik" => $kary->nik,
                    "nama" => $kary->nama_depan,
                    "nama_lengkap" => $kary->nama_lengkap,
                    "tipe_karyawan" => $kary->status_kary?->value,
                    "status" => $kary->is_active,
                    "nama_atasan" => optional($kary->atasan)->nama_lengkap,
                    "subcomp" => optional(optional($kary)->m_subcomp)->name,
                    "branch" => optional(optional($kary)->m_branch)->name,
                    "divisi" => optional(optional($kary)->m_divisi)->name_old,
                ];
            });

        return $this->helper->customResponse("Data Karyawan", 200, $m_kary);
    }

    public function public_allKary()
    {
        return m_kary::all();
    }

    public function scopekary_os($model)
    {
        // Ambil semua ID status karyawan HARIAN / OUTSOURCE, termasuk semua status di grup STATUS KARYAWAN OUTSOURCE
        // (mis. BORONGAN/UNIT RATE). Harus kebalikan persis dari scopenonos, supaya tiap karyawan muncul di salah satu menu.
        $typeIds = \DB::table('m_general')
            ->where(function ($q) {
                $q->where('group', 'STATUS KARYAWAN OUTSOURCE')
                  ->orWhereRaw("UPPER(value) LIKE '%HARIAN%'")
                  ->orWhereRaw("UPPER(value) LIKE '%OUTSOURCE%'");
            })
            ->pluck('id')
            ->toArray();

        $authUser = auth()->user();
        $osId = request("m_os_id") ?: ($authUser->m_os_id ?? null);
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        return $model->where(function ($q) use ($typeIds) {
            if (!empty($typeIds)) {
                $q->whereIn('m_kary.status_kary_id', $typeIds)
                  ->orWhereNotNull('m_kary.m_company_outsourcing_id');
            } else {
                $q->whereNotNull('m_kary.m_company_outsourcing_id');
            }
        })
        ->when(!empty($osId), function ($q) use ($osId) {
            $q->where(function ($sub) use ($osId) {
                $sub->where("m_kary.m_company_outsourcing_id", $osId)
                    ->orWhereNull("m_kary.m_company_outsourcing_id");
            });
        });
    }

    public function custom_syncKary()
    {
        $kary_raw = $kary = m_kary::where(function ($query) {
            $query->where('is_sync', false)
                ->orWhereNull('is_sync');
        });

        $updated_ids = $kary_raw->pluck('id')->toArray();
        $kary = $kary_raw->get()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "kode" => $item->kode ?? null,
                "nik" => $item->nik ?? null,
                "no_registrasi" => $item->no_registrasi ?? null,
                "nip" => $item->nip ?? null,
                "nama_depan" => $item->nama_depan ?? null,
                "nama_belakang" => $item->nama_belakang ?? null,
                "nama_lengkap" => $item->nama_lengkap ?? null,
                "nama_panggilan" => $item->nama_panggilan ?? null,
                "atasan_id" => $item->atasan_id ?? null,
                "is_active" => $item->is_active ?? true,
                "m_comp_id" => $item->m_comp_id ?? null,
                "m_subcomp_id" => $item->m_subcomp_id ?? null,
                "m_branch_id" => $item->m_branch_id ?? null,
                "m_divisi_id" => $item->m_divisi_id ?? null,
                "m_posisi_id" => $item->m_posisi_id ?? null,
                "status_kary" => $item->status_kary?->value ?? null,
                "m_company_outsourcing_id" =>
                    $item->m_company_outsourcing_id ?? null,
                "created_at" => $item->created_at,
                "updated_at" => $item->updated_at,
            ];
        });

        // dd($kary);

        $comp = m_comp::all()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "code" => $item->code ?? null,
                "name" => $item->name ?? null,
            ];
        });

        $subcomp = m_subcomp::all()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "code" => $item->code ?? null,
                "name" => $item->name ?? null,
            ];
        });

        $branch = m_branch::all()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "code" => $item->code ?? null,
                "name" => $item->name ?? null,
            ];
        });

        $company_outsourcing = m_company_outsourcing::all()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "code" => $item->code ?? null,
                "name" => $item->name ?? null,
            ];
        });

        $divisi = m_divisi::all()->map(function ($item) {
            $name = m_general::find($item->name)?->value ?? "";
            return [
                "id" => $item->id ?? null,
                "code" => $item->nomor ?? null,
                "m_branch_id" => $item->m_branch_id,
                "parent_id" => $item->parent_id,
                "is_parent" => $item->is_parent,
                "name" => $name,
            ];
        });

        $posisi = m_posisi::all()->map(function ($item) {
            return [
                "id" => $item->id ?? null,
                "code" => $item->nomor ?? null,
                "name" => $item->name ?? null,
            ];
        });

        // $default_users = default_users::all();
        $default_users_raw = default_users::whereNotNull("username")->where(
            "is_sync",
            false
        );
        $default_users = $default_users_raw->get()->map(function ($u) {
            return [
                "id" => $u->id,
                "m_company_id" => $u->m_comp_id,
                "m_employee_id" => $u->m_kary_id,
                "name" => $u->name,
                "email" => $u->email,
                "username" => $u->username,
                "email_verified_at" => $u->email_verified_at,
                // 'password' => $u->password,
                "remember_token" => $u->remember_token,
                "user_type" => $u->user_type,
                "note" => $u->note,
                "is_active" => $u->is_active,
                "created_at" => $u->created_at,
                "updated_at" => $u->updated_at,
            ];
        });

        //token ambil dari oauth_access_token di db erp, selama belum lewat expired at dan is_revoke false token akan berlaku
        $token = trim(env("ERP_TOKEN"));

        $response = Http::withHeaders([
            "Authorization" => "Bearer " . $token,
        ])->post(env("ERP_URL") . "/operation/hris_m_kary/syncKary", [
                    "data" => $kary,
                    "comp" => $comp,
                    "subcomp" => $subcomp,
                    "branch" => $branch,
                    "company_outsourcing" => $company_outsourcing,
                    "divisi" => $divisi,
                    "posisi" => $posisi,
                    "default_users" => $default_users,
                ]);

        if ($response->successful()) {
            default_users::whereIn(
                "id",
                $default_users_raw->pluck("id")
            )->update(["is_sync" => true]);

            m_kary::whereIn("id", $kary_raw->pluck("id"))->update([
                "is_sync" => true,
            ]);

            return response()->json([
                "status" => true,
                "message" => "Data karyawan berhasil dikirim ke ERP",
                "ids" => $updated_ids,
                "response" => $response->json(),
            ]);
        } else {
            return response()->json([
                "status" => false,
                "message" => "Gagal mengirim data ke ERP",
                "error" => $response->body(),
            ]);
        }
    }

    public function scopeEfektifitas($model)
    {
        $req = app()->request;

        if (empty($req->t_realisasi_pelatihan_id) || $req->t_realisasi_pelatihan_id === 'null') {
            return $model->whereRaw('1 = 0');
        }

        $subordinateIds = self::getSubordinateIds();
        if (empty($subordinateIds)) {
            return $model->whereRaw('1 = 0');
        }

        $exceptId = $req->except_t_efektifitas_pelatihan_id ?? $req->t_efektifitas_pelatihan_id ?? null;

        return $model
            ->whereIn("m_kary.id", $subordinateIds)
            ->whereIn("m_kary.id", function ($query) use ($req) {
                $query->select("d.m_kary_id")
                    ->from("t_realisasi_pelatihan_d_kary as d")
                    ->where("d.t_realisasi_pelatihan_id", $req->t_realisasi_pelatihan_id);
            })
            ->whereNotIn("m_kary.id", function ($query) use ($req, $exceptId) {
                $query->select("ed.m_kary_id")
                    ->from("t_efektifitas_pelatihan_detail as ed")
                    ->join("t_efektifitas_pelatihan as e", "e.id", "=", "ed.t_efektifitas_pelatihan_id")
                    ->where("e.t_realisasi_pelatihan_id", $req->t_realisasi_pelatihan_id)
                    ->where("e.status", "!=", "REJECTED")
                    ->when($exceptId, function ($q) use ($exceptId) {
                        $q->where("e.id", "!=", $exceptId);
                    });
            });
    }

    private function matchDayRowRekap($detailsCollection, Carbon $dateObj)
    {
        if (!$detailsCollection || $detailsCollection->isEmpty()) {
            return null;
        }

        $dayMap = [
            'senin' => 1, 'monday' => 1,
            'selasa' => 2, 'tuesday' => 2,
            'rabu' => 3, 'wednesday' => 3,
            'kamis' => 4, 'thursday' => 4,
            'jumat' => 5, "jum'at" => 5, 'friday' => 5,
            'sabtu' => 6, 'saturday' => 6,
            'minggu' => 7, 'ahad' => 7, 'sunday' => 7,
        ];

        $dayNumIso = (int)$dateObj->dayOfWeekIso;
        $namaHariId = strtolower(trim($dateObj->translatedFormat('l')));
        $namaHariEn = strtolower(trim($dateObj->format('l')));

        return $detailsCollection->first(function ($row) use ($dayNumIso, $namaHariId, $namaHariEn, $dayMap) {
            $rDayNum = !empty($row->day_num) ? (int)$row->day_num : 0;
            $rDayLower = strtolower(trim((string)($row->day ?? $row->hari ?? '')));
            $calcDayNum = $dayMap[$rDayLower] ?? 0;

            if ($rDayNum > 0 && $rDayNum === $dayNumIso) return true;
            if ($calcDayNum > 0 && $calcDayNum === $dayNumIso) return true;
            if ($rDayLower === $namaHariId || $rDayLower === $namaHariEn) return true;
            return false;
        });
    }

    public function hitungRekap($kary_id, $start, $end): array
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        $period = CarbonPeriod::create($start, $end);
        // dd($start, $end);

        $m_kary = m_kary::findOrFail($kary_id);

        $userId = default_users::where("m_kary_id", $m_kary->id)
            ->pluck("id")
            ->first();

        $presensi = presensi_absensi::with(["t_jadwal_kerja_d_hari_n", "m_jam_kerja"])
            ->where("default_user_id", $userId)
            ->whereBetween("tanggal", [$start->format("Y-m-d"), $end->format("Y-m-d")])
            ->get()
            ->keyBy(
                fn($item) => Carbon::parse($item->tanggal)->format("Y-m-d")
            );

        $cuti = t_cuti::where("m_kary_id", $kary_id)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween("date_from", [$start->format("Y-m-d"), $end->format("Y-m-d")])
                    ->orWhereBetween("date_to", [$start->format("Y-m-d"), $end->format("Y-m-d")])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->where("date_from", "<=", $start->format("Y-m-d"))->where(
                            "date_to",
                            ">=",
                            $end->format("Y-m-d")
                        );
                    });
            })
            // ->where("status", "POSTED")
            ->where("status", "APPROVED")
            ->get();

        $cutiDates = [];
        foreach ($cuti as $c) {
            $cutiStart = Carbon::parse($c->date_from)->startOfDay();
            $cutiEnd = Carbon::parse($c->date_to)->startOfDay();
            if ($cutiStart->lessThan($start)) $cutiStart = $start->copy();
            if ($cutiEnd->greaterThan($end)) $cutiEnd = $end->copy();
            if ($cutiStart->lte($cutiEnd)) {
                foreach (CarbonPeriod::create($cutiStart, $cutiEnd) as $tgl) {
                    $cutiDates[$tgl->format("Y-m-d")] = $c->keterangan ?? "CUTI";
                }
            }
        }

        // Preload jadwal kerja karyawan (prioritas AKTIF, handle start_date null & fallback tabel legacy)
        $jadwals = \DB::table("t_jadwal_kerja_d_n as d")
            ->leftJoin("t_jadwal_kerja_n as j", "j.id", "=", "d.t_jadwal_kerja_n_id")
            ->select("d.*", "j.status as master_status")
            ->where("d.m_kary_id", $m_kary->id)
            ->where(function ($q) use ($end) {
                $q->whereNull("d.start_date")
                  ->orWhereDate("d.start_date", "<=", $end->format("Y-m-d"));
            })
            ->orderByRaw("CASE WHEN UPPER(COALESCE(d.status, '')) = 'AKTIF' AND UPPER(COALESCE(j.status, 'AKTIF')) = 'AKTIF' THEN 0 WHEN UPPER(COALESCE(d.status, '')) = 'AKTIF' THEN 1 ELSE 2 END ASC")
            ->orderByDesc("d.start_date")
            ->orderByDesc("d.id")
            ->get();

        $jadwalIds = $jadwals->pluck("t_jadwal_kerja_n_id")->filter()->unique()->values();
        $jadwalHarisMap = $jadwalIds->isNotEmpty()
            ? \DB::table("t_jadwal_kerja_d_hari_n")
                ->whereIn("t_jadwal_kerja_n_id", $jadwalIds)
                ->get()
                ->groupBy("t_jadwal_kerja_n_id")
            : collect();
        $legacyHarisMap = $jadwalIds->isNotEmpty()
            ? \DB::table("t_jadwal_kerja_det_hari")
                ->whereIn("t_jadwal_kerja_id", $jadwalIds)
                ->get()
                ->groupBy("t_jadwal_kerja_id")
            : collect();
        $legacyDet = $jadwals->isEmpty()
            ? \DB::table("t_jadwal_kerja_det")->where("m_kary_id", $m_kary->id)->orderByDesc("id")->first()
            : null;
        $legacyFallbackRows = ($legacyDet && !empty($legacyDet->t_jadwal_kerja_id))
            ? \DB::table("t_jadwal_kerja_det_hari")->where("t_jadwal_kerja_id", $legacyDet->t_jadwal_kerja_id)->get()
            : collect();

        // --- Hitung Rekap ---
        $hasil = [];
        $jumlah_hadir = 0;
        $total_menit_lembur_kerja = 0;
        $total_menit_lembur_libur = 0;
        $total_menit_terlambat = 0;
        $detail_menit_terlambat = [];
        $total_jam_terlambat = 0;
        $total_jam_tidak_hadir = 0;

        // ambil data lembur dalam periode
        $lembur = t_lembur::where("m_kary_id", $kary_id)
            ->whereBetween("tanggal", [$start->format("Y-m-d"), $end->format("Y-m-d")])
            // ->where("status", "POSTED")
            ->where("status", "APPROVED")
            ->get()
            ->groupBy(
                fn($item) => Carbon::parse($item->tanggal)->format("Y-m-d")
            );

        $liburNasional = m_libur_nasional::where("is_active", true)->whereBetween("tanggal", [
            $start->format("Y-m-d"),
            $end->format("Y-m-d"),
        ])->get();
        $liburDates = [];
        foreach ($liburNasional as $ln) {
            $tglStr = Carbon::parse($ln->tanggal)->format("Y-m-d");
            $liburDates[$tglStr] = trim((string)($ln->desc ?? $ln->keterangan ?? "LIBUR NASIONAL"));
        }

        foreach ($period as $tanggal) {
            $key = $tanggal->format("Y-m-d");
            $data = $presensi[$key] ?? null;

            $status = $data?->status ?? "NOT ATTEND";
            if (isset($cutiDates[$key])) {
                $status = $cutiDates[$key];
            }

            // --- ambil detail hari & tipe hari ---
            $hariRow = $data?->t_jadwal_kerja_d_hari_n;
            $hasJadwal = false;
            if (!$hariRow) {
                $activeJadwal = $jadwals->first(function ($j) use ($key) {
                    return empty($j->start_date) || Carbon::parse($j->start_date)->format("Y-m-d") <= $key;
                });
                if ($activeJadwal) {
                    $rows = $jadwalHarisMap->get($activeJadwal->t_jadwal_kerja_n_id);
                    if ($rows && $rows->isNotEmpty()) {
                        $hasJadwal = true;
                        $hariRow = $this->matchDayRowRekap($rows, $tanggal);
                    } else {
                        $legRows = $legacyHarisMap->get($activeJadwal->t_jadwal_kerja_n_id);
                        if ($legRows && $legRows->isNotEmpty()) {
                            $hasJadwal = true;
                            $hariRow = $this->matchDayRowRekap($legRows, $tanggal);
                        }
                    }
                } elseif ($legacyFallbackRows->isNotEmpty()) {
                    $hasJadwal = true;
                    $hariRow = $this->matchDayRowRekap($legacyFallbackRows, $tanggal);
                }
            } else {
                $hasJadwal = true;
            }

            $dayNumIso = (int)$tanggal->dayOfWeekIso;
            if ($hariRow) {
                $tipe = strtoupper(trim((string)($hariRow->tipe_hari ?? "KERJA")));
                if (empty($tipe)) $tipe = "KERJA";
            } else {
                // Jika karyawan memiliki jadwal kerja tetapi hari tsb tidak terdaftar (misal Minggu dihapus), maka LIBUR
                if ($hasJadwal) {
                    $tipe = "LIBUR";
                } else {
                    $tipe = ($dayNumIso === 7) ? "LIBUR" : "KERJA";
                }
            }

            $isLiburNasional = isset($liburDates[$key]);
            if ($isLiburNasional) {
                if ($data && in_array($data->status, ["ATTEND", "WORKING"])) {
                    $status = $data->status . " (LIBUR NASIONAL)";
                } else {
                    $status = $liburDates[$key];
                }
                $tipe = $liburDates[$key];
            }

            // --- hitung hadir ---
            if (in_array($status, ["ATTEND", "WORKING"]) || str_contains((string)$status, "ATTEND")) {
                $jumlah_hadir++;
            }

            // --- hitung lembur ---
            if (isset($lembur[$key])) {
                foreach ($lembur[$key] as $l) {
                    $tglMulaiL = Carbon::parse($l->tanggal)->format("Y-m-d");
                    $tglSelesaiL = !empty($l->tanggal_selesai)
                        ? Carbon::parse($l->tanggal_selesai)->format("Y-m-d")
                        : $tglMulaiL;
                    $mulai = Carbon::parse($tglMulaiL . " " . $l->jam_mulai);
                    $selesai = Carbon::parse($tglSelesaiL . " " . $l->jam_selesai);
                    if ($tglSelesaiL === $tglMulaiL && $selesai->lessThan($mulai)) {
                        $selesai->addDay();
                    }
                    $menit = $selesai->greaterThan($mulai) ? $selesai->diffInMinutes($mulai) : 0;

                    if ($tipe === "KERJA") {
                        $total_menit_lembur_kerja += $menit;
                    } else {
                        $total_menit_lembur_libur += $menit;
                    }
                }
            }

            // --- hitung terlambat ---
            $jadwalMulaiStr = $hariRow?->waktu_mulai ?? ($data?->m_jam_kerja?->waktu_mulai ?? null);
            $jadwalAkhirStr = $hariRow?->waktu_akhir ?? ($data?->m_jam_kerja?->waktu_akhir ?? null);
            $isValidJamKerja = !empty($jadwalMulaiStr)
                && !empty($jadwalAkhirStr)
                && !($jadwalMulaiStr === "00:00:00" && $jadwalAkhirStr === "00:00:00")
                && !($jadwalMulaiStr === "00:00" && $jadwalAkhirStr === "00:00");

            if (
                $tipe === "KERJA" &&
                !isset($cutiDates[$key]) &&
                !isset($liburDates[$key]) &&
                $data &&
                $data->checkin_time &&
                $jadwalMulaiStr &&
                $jadwalMulaiStr !== "00:00:00"
            ) {
                $checkin = Carbon::parse($key . " " . $data->checkin_time);
                $jadwalMulai = Carbon::parse($key . " " . $jadwalMulaiStr);

                if ($checkin->greaterThan($jadwalMulai)) {
                    $menit_terlambat = $jadwalMulai->diffInMinutes($checkin);
                    if ($menit_terlambat > 0) {
                        $total_menit_terlambat += $menit_terlambat;
                        $total_jam_terlambat += ceil($menit_terlambat / 60);
                        $detail_menit_terlambat[] = ceil($menit_terlambat / 60);
                    }
                }
            }

            // --- hitung tidak hadir ---
            if ($tipe === "KERJA" && $status === "NOT ATTEND") {
                if ($isValidJamKerja) {
                    $mulai = Carbon::parse($key . " " . $jadwalMulaiStr);
                    $selesai = Carbon::parse($key . " " . $jadwalAkhirStr);
                    if ($selesai->lessThan($mulai)) {
                        $selesai->addDay();
                    }
                    $selisih = $selesai->diffInHours($mulai);
                    $total_jam_tidak_hadir += ($selisih > 0) ? $selisih - 1 : 0;
                } else {
                    $total_jam_tidak_hadir += 8; // fallback default 8 jam
                }
            }

            $hasil[] = [
                "tanggal" => $key,
                "tipe" => $tipe,
                "status" => $status,
                "is_libur_nasional" => $isLiburNasional,
            ];
        }

        return [
            "hari_kerja" => collect($hasil)
                ->where("tipe", "KERJA")
                ->count(),
            "jumlah_hadir" => $jumlah_hadir,
            "total_jam_tidak_hadir" => $total_jam_tidak_hadir,
            "jumlah_cuti" => count($cutiDates),
            "jumlah_libur_nasional" => collect($hasil)->where("is_libur_nasional", true)->count(),
            "total_menit_lembur_kerja" => $total_menit_lembur_kerja,
            "total_menit_lembur_libur" => $total_menit_lembur_libur,
            "total_menit_terlambat" => $total_menit_terlambat,
            "detail_jam_terlambat" => $detail_menit_terlambat,
            "total_jam_terlambat" => $total_jam_terlambat,
        ];
    }

    public function custom_destroy($req)
    {
        \DB::beginTransaction();

        try {
            $kary_id = $req->id;

            $m_kary = m_kary::with([
                "m_kary_det_bhs",
                "m_kary_det_kartu",
                "m_kary_det_org",
                "m_kary_det_pel",
                "m_kary_det_pemb",
                "m_kary_det_pend",
                "m_kary_det_pk",
                "m_kary_det_pres",
                "m_kary_det_kel",
                "m_kary_det_jabatan",
                "m_kary_det_jobdesc",
                "m_kary_d_lokasi",
            ])->find($kary_id);

            if (!$m_kary) {
                return response()->json(
                    ["message" => "Karyawan tidak ditemukan"],
                    404
                );
            }

            $m_kary->m_kary_det_bhs()->delete();
            $m_kary->m_kary_det_kartu()->delete();
            $m_kary->m_kary_det_org()->delete();
            $m_kary->m_kary_det_pel()->delete();
            $m_kary->m_kary_det_pemb()->delete();
            $m_kary->m_kary_det_pend()->delete();
            $m_kary->m_kary_det_pk()->delete();
            $m_kary->m_kary_det_pres()->delete();
            $m_kary->m_kary_det_kel()->delete();
            $m_kary->m_kary_det_jabatan()->delete();
            $m_kary->m_kary_det_jobdesc()->delete();
            $m_kary->m_kary_d_lokasi()->delete();

            // Hapus juga akun user login (default_users) terkait
            $this->hapusAkunUserTerkait($kary_id);

            $m_kary->delete();

            \DB::commit();

            return response()->json(
                [
                    "message" =>
                        "Data karyawan dan seluruh relasinya berhasil dihapus.",
                ],
                200
            );
        } catch (\Exception $e) {
            \DB::rollBack();
            return response()->json(
                [
                    "message" => "Gagal menghapus data karyawan",
                    "error" => $e->getMessage(),
                ],
                500
            );
        }
    }

    public function scopedivisi($model)
    {
        return $model
            ->leftjoin("m_general", "m_divisi.name", "m_general.id")
            ->addSelect("m_general.value as nama_divisi");
    }

    public function scopedivisifilter($model)
    {
        return $model
            ->leftjoin("m_general", "m_divisi.name", "m_general.id")
            ->addSelect("m_general.value as m_divisi.value");
    }

    public function scopedivisirespo($query)
    {
        // $m_subcomp_id = request('m_subcomp_id') ?? null;
        // $m_branch_id = request('m_branch_id') ?? null;

        // if ($m_subcomp_id === 'null') $m_subcomp_id = null;
        // if ($m_branch_id === 'null')  $m_branch_id  = null;

        // if(!$m_branch_id && !$m_subcomp_id)
        // {

        // }

        $karyawan = m_kary::whereHas("default_users", function ($q) {
            $q->where("id", auth()->id());
        })
            ->select("m_divisi_id")
            ->first();

        if (!$karyawan || !$karyawan->m_divisi_id) {
            return $query->whereRaw("1 = 0");
        }

        return $query->where("m_kary.m_divisi_id", $karyawan->m_divisi_id);
    }

    public function latestJadwal()
    {
        return $this->hasOne(t_jadwal_kerja_d_n::class, 'm_kary_id', 'id')
            ->where('status', 'AKTIF')
            ->where('start_date', '<=', Carbon::now())
            ->latest('start_date')
            ->latest('id');
    }

    public function public_exportKary()
    {
        try {
            $req = app()->request;
            $status_os = m_general::where(
                "group",
                "STATUS KARYAWAN OUTSOURCE"
            )->pluck("id");
            $m_branch_id = $req->m_branch_id ?? null;
            $m_divisi_id = $req->m_divisi_id ?? null;
            // $subcode = $req->kode_sub ?? null;
            $m_subcomp_id = $req->m_subcomp_id ?? null;
            $m_comp_id = $req->m_comp_id ?? null;
            $m_kary_id = $req->m_kary_id ?? null;
            $fileName =
                "data_karyawan_" . Carbon::now()->format("Ymd_His") . ".xlsx";
            $data = m_kary::with([
                "m_divisi",
                "m_kary_det_jabatan",
                "m_kary_det_pend",
                "m_posisi",
                "m_dept",
            ])->whereNotIn("m_kary.status_kary_id", $status_os)
                ->where(function ($query) use ($m_comp_id, $m_subcomp_id, $m_branch_id, $m_divisi_id, $m_kary_id) {
                    $query
                        ->when(
                            $m_comp_id,
                            fn($q) => $q->where("m_comp_id", $m_comp_id)
                        )
                        ->when($m_subcomp_id, function ($q) use ($m_subcomp_id) {
                            if (is_string($m_subcomp_id) && str_starts_with($m_subcomp_id, '[') && str_ends_with($m_subcomp_id, ']')) {
                                $m_subcomp_id = json_decode($m_subcomp_id, true);
                            }
                            if (is_array($m_subcomp_id)) {
                                $q->whereIn("m_subcomp_id", $m_subcomp_id);
                            } else if (is_string($m_subcomp_id) && str_contains($m_subcomp_id, ',')) {
                                $q->whereIn("m_subcomp_id", explode(',', $m_subcomp_id));
                            } else {
                                $q->where("m_subcomp_id", $m_subcomp_id);
                            }
                        })
                        ->when($m_branch_id, function ($q) use ($m_branch_id) {
                            if (is_string($m_branch_id) && str_starts_with($m_branch_id, '[') && str_ends_with($m_branch_id, ']')) {
                                $m_branch_id = json_decode($m_branch_id, true);
                            }
                            if (is_array($m_branch_id)) {
                                $q->whereIn("m_branch_id", $m_branch_id);
                            } else if (is_string($m_branch_id) && str_contains($m_branch_id, ',')) {
                                $q->whereIn("m_branch_id", explode(',', $m_branch_id));
                            } else {
                                $q->where("m_branch_id", $m_branch_id);
                            }
                        })
                        ->when(
                            $m_divisi_id,
                            fn($q) => $q->where("m_divisi_id", $m_divisi_id)
                        )
                        ->when(
                            $m_kary_id,
                            fn($q) => $q->where("id", $m_kary_id)
                        );
                })
                ->where("is_active", true)
                ->get()
                ->map(function ($kary) {
                    $format = function ($date) {
                        if (!$date || $date === "-" || $date === "0000-00-00") {
                            return "";
                        }

                        try {
                            return \Carbon\Carbon::parse($date)->format(
                                "d-M-Y"
                            );
                        } catch (\Exception $e) {
                            return "";
                        }
                    };

                    $level = m_level_posisi::whereHas(
                        "m_level_posisi_d",
                        function ($q) use ($kary) {
                            $q->where("m_posisi_id", $kary->m_posisi_id);
                        }
                    )->first()?->level_name;

                    return [
                        "NIP" => $kary->kode ?? "",
                        "NAMA PEGAWAI" => $kary->nama_lengkap ?? "",
                        "NO REGISTRASI" => $kary->no_registrasi ?? "",
                        "JABATAN" => $kary->m_posisi?->name ?? "",
                        "LEVEL" => $level ?? "",
                        "DEPARTEMEN" => $kary->m_dept->nama ?? "",
                        "COST CENTER" =>
                            m_costcentre::find($kary->costcontre_id)?->name ??
                            "",
                        "STATUS KARYAWAN" =>
                            m_general::find($kary->status_kary_id)?->value ??
                            "",
                        "AWAL MASUK" =>
                            $format(
                                $kary->m_kary_det_jabatan
                                    ->sortBy("start_time")
                                    ->first()?->start_time
                            ) ?? "",
                        "AWAL PERIODE" =>
                            $format(
                                $kary->m_kary_det_jabatan
                                    ->sortByDesc("start_time")
                                    ->first()?->start_time
                            ) ?? "",
                        "AKHIR /SD" =>
                            $format(
                                $kary->m_kary_det_jabatan
                                    ->sortByDesc("start_time")
                                    ->first()?->end_time
                            ) ?? "",
                        "TAHUN PENGANGKATAN" => "",
                        "AWAL DIANGKAT" => "",
                        "STATUS_TANGGUNGAN" =>
                            m_general::find($kary->tanggungan_id)?->value ?? "",
                        "PENDIDIKAN" =>
                            m_general::find(
                                $kary->m_kary_det_pend->first()?->tingkat_id
                            )?->value ?? "",
                        "JENIS KELAMIN" => match (
                        m_general::find($kary->jk_id)?->value
                    ) {
                            "Laki-Laki" => "L",
                            "Perempuan" => "P",
                            default => "",
                        },
                        "TGL_LAHIR" => $format($kary->tgl_lahir),
                    ];
                });

            // dd($data->toArray());

            // Buat export dinamis langsung tanpa class
            $export = new class ($data) implements FromCollection, WithHeadings {
                protected $data;
                public function __construct($data)
                {
                    $this->data = $data;
                }
                public function collection()
                {
                    return $this->data;
                }
                public function headings(): array
                {
                    return [
                    "NIP",
                    "NAMA PEGAWAI",
                    "NO REGISTRASI",
                    "JABATAN",
                    "LEVEL",
                    "DEPARTEMEN",
                    "COST CENTER",
                    "STATUS KARYAWAN",
                    "AWAL MASUK",
                    "AWAL PERIODE",
                    "AKHIR /SD",
                    "TAHUN PENGANGKATAN",
                    "AWAL DIANGKAT",
                    "STATUS TANGGUNGAN",
                    "PENDIDIKAN",
                    "JENIS KELAMIN",
                    "TGL LAHIR",
                    ];
                }
            };

            return Excel::download($export, $fileName, ExcelType::XLSX);
        } catch (\Exception $e) {
            return response()->json(
                [
                    "error" =>
                        "Terjadi kesalahan saat export: " . $e->getMessage(),
                ],
                500
            );
        }
    }

    public function custom_canOutScope()
    {
        $data = $this->findOrFail(auth()->user()->m_kary_id);
        $now = Carbon::now();

        if ($data->can_outscope === true) {
            return response()->json([
                "can_outscope" => true
            ]);
        } else {
            $perdin = t_rencana_perdin::whereHas('t_perdin', function ($q) use ($now) {
                $q->whereDate('date_from', '<=', $now)
                    ->whereDate('date_to', '>=', $now);
            })
                ->where('m_kary_id', $data->id)
                ->where('status', 'APPROVED')
                ->exists();

            if ($perdin) {
                return response()->json([
                    "can_outscope" => $perdin ?? false
                ]);
            }

            $cuti = t_cuti::where('m_kary_id', $data->id)
                ->where('status', 'APPROVED')
                ->whereDate('date_from', '<=', $now)
                ->whereDate('date_to', '>=', $now)
                ->exists();

            return response()->json([
                "can_outscope" => $perdin || $ijin
            ]);
        }
    }

    // public function custom_getPlafond()
    // {
    //     $id = app()->request->m_kary_id;
    //     //$kary = m_kary::findOrFail($id);
    //     $gaji = m_standart_gaji::where('m_kary_id', $id)->first();
    //     dd($gaji->gaji_pokok);
    // }

    // public function scopegajipokok($model)
    // {
    //     return $model->join('m_standart_gaji', 'm_standart_gaji.m_kary_id', 'm_kary.id');
    // }

    public function custom_getplafond()
    {
        $requestId = app()->request?->id;

        //dd($requestId);

        if ($requestId) {
            $kary = m_kary::findOrFail($requestId);
            $gaji = $kary->m_standart_gaji_latest;
            $plafond = $this->calculatePlafond($gaji);

            return response()->json([
                "m_kary_id" => $kary->id,
                "plafond" => $plafond['plafond'],
                "sisa_plafond" => $plafond['sisa_plafond']
            ]);
        }
    }

    private function calculatePlafond($m_standart_gaji)
    {
        $gaji = $m_standart_gaji;
        // dd($gaji);


        if (!$gaji) {
            return [
                "plafond" => 0,
                "sisa_plafond" => 0
            ];
        }

        $used = t_klaim_askes::where('m_kary_id', $gaji->m_kary_id)->whereYear('periode_akhir', Carbon::now()->year)->where('status', 'POSTED')->sum('total_nominal') ?? 0;
        // dd($used);

        // dd($gaji);
        $plafond = (float) ($gaji?->gaji_pokok ?? 0) +
            (float) ($gaji?->tunjangan_produktifitas ?? 0) +
            (float) ($gaji?->tunjangan_posisi ?? 0) +
            (float) ($gaji?->tunjangan_transport ?? 0) +
            (float) ($gaji?->tunjangan_fungsional ?? 0);
        //dd($plafond);


        $sisa = $plafond - (float) $used;
        // dd($sisa);
        $data = [
            "plafond" => $plafond,
            "sisa_plafond" => $sisa
        ];

        return $data;
    }

    public function custom_getAskes()
    {
        $m_kary_id = app()->request->m_kary_id;

        if (!$m_kary_id) {
            return response()->json([]);
        }

        $karyawan = DB::table('m_kary')
            ->select(
                'id as id',
                'id as klaim_id',
                'nama_lengkap as klaim_nama',
                DB::raw("'m_kary' as klaim_type"),
                'id as m_kary_id',
                DB::raw("'Karyawan' as hubungan")
            )
            ->where('is_active', true)
            ->where('id', $m_kary_id);

        $data = DB::table('m_kary_det_kel as dk')
            ->join('m_kary as mk', 'dk.m_kary_id', '=', 'mk.id')
            ->leftJoin('m_general as mg', 'mg.id', '=', 'dk.keluarga_id')
            ->select(
                'dk.id as id',
                'dk.id as klaim_id',
                DB::raw("CASE WHEN mg.value IS NOT NULL THEN CONCAT(dk.nama, ' (', mg.value, ')') ELSE dk.nama END as klaim_nama"),
                DB::raw("'m_kary_det_kel' as klaim_type"),
                'dk.m_kary_id',
                DB::raw("COALESCE(mg.value, 'Keluarga') as hubungan")
            )
            ->where('mk.is_active', true)
            ->where('dk.m_kary_id', $m_kary_id)
            ->where(function ($q) {
                $q->where('dk.include_askes', true)
                    ->orWhereNull('dk.include_askes');
            })
            ->union($karyawan)
            ->get();

        return response()->json($data);
    }

    public function custom_getRanap()
    {
        $m_kary_id = app()->request->m_kary_id;

        if (!$m_kary_id) {
            return response()->json([]);
        }

        $karyawan = DB::table('m_kary')
            ->select(
                'id as id',
                'id as klaim_id',
                'nama_lengkap as klaim_nama',
                DB::raw("'m_kary' as klaim_type"),
                'id as m_kary_id',
                DB::raw("'Karyawan' as hubungan")
            )
            ->where('is_active', true)
            ->where('id', $m_kary_id);

        $data = DB::table('m_kary_det_kel as dk')
            ->join('m_kary as mk', 'dk.m_kary_id', '=', 'mk.id')
            ->leftJoin('m_general as mg', 'mg.id', '=', 'dk.keluarga_id')
            ->select(
                'dk.id as id',
                'dk.id as klaim_id',
                DB::raw("CASE WHEN mg.value IS NOT NULL THEN CONCAT(dk.nama, ' (', mg.value, ')') ELSE dk.nama END as klaim_nama"),
                DB::raw("'m_kary_det_kel' as klaim_type"),
                'dk.m_kary_id',
                DB::raw("COALESCE(mg.value, 'Keluarga') as hubungan")
            )
            ->where('mk.is_active', true)
            ->where('dk.m_kary_id', $m_kary_id)
            ->where(function ($q) {
                $q->where('dk.include_askes', true)
                    ->orWhereNull('dk.include_askes');
            })
            ->union($karyawan)
            ->get();

        return response()->json($data);
    }

    public function custom_getplafondranap()
    {
        $requestId = app()->request->id;
        if ($requestId) {
            $kary = m_kary::findOrFail($requestId);
            $tahun = \Carbon\Carbon::now()->year;
            $ranap = \App\Models\BasicModels\t_plafond_ranap::where('m_kary_id', $kary->id)->where('tahun', $tahun)->first();
            $plafond = (float) ($ranap?->plafond ?? 0);
            $used = DB::table('t_klaim_ranap')->where('m_kary_id', $kary->id)->whereYear('periode_akhir', $tahun)->where('status', 'POSTED')->sum('total_nominal') ?? 0;
            $sisa = $plafond - $used;

            return response()->json([
                "m_kary_id" => $kary->id,
                "plafond" => $plafond,
                "sisa_plafond" => $sisa
            ]);
        }
    }

    /**
     * Data untuk halaman dashboard_hc (GET operation/m_kary/dashboard_hc).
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
     * Bagan struktur per cabang untuk dashboard HC (GET operation/m_kary/struktur_cabang?m_branch_id=).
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

        $kary = DB::select("SELECT trim(k.nama_lengkap) AS nama, p.name AS jabatan,
                lv.sequence::int AS lvl, lv.level_name, coalesce(g.value, dv.name_old) AS divisi, k.m_divisi_id AS divisi_id
            FROM m_kary k
            LEFT JOIN m_posisi p ON p.id = k.m_posisi_id
            LEFT JOIN LATERAL (SELECT l.sequence, l.level_name FROM m_level_posisi_d d
                               JOIN m_level_posisi l ON l.id = d.m_level_posisi_id
                               WHERE d.m_posisi_id = k.m_posisi_id ORDER BY l.sequence LIMIT 1) lv ON true
            LEFT JOIN m_divisi dv ON dv.id = k.m_divisi_id
            LEFT JOIN m_general g ON g.id = dv.name
            WHERE k.is_active = true AND k.m_branch_id = ?
            ORDER BY lv.sequence DESC NULLS LAST, k.nama_lengkap", [$pilih]);

        // Pohon divisi (m_divisi.parent_id) supaya sub divisi tampil di dalam kolom divisi induknya
        $divisi = DB::select("SELECT dv.id, coalesce(g.value, dv.name_old) AS nama, dv.parent_id
            FROM m_divisi dv LEFT JOIN m_general g ON g.id::text = dv.name::text
            WHERE dv.m_branch_id = ? OR dv.id IN (SELECT m_divisi_id FROM m_kary WHERE is_active AND m_branch_id = ?)", [$pilih, $pilih]);

        return response()->json(['cabang' => $cabang, 'm_branch_id' => $pilih, 'kary' => $kary, 'divisi' => $divisi]);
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