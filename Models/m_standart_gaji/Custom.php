<?php

namespace App\Models\CustomModels;

class m_standart_gaji extends \App\Models\BasicModels\m_standart_gaji
{
    private $helper;
    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore("Helper");
    }

    public $fileColumns = [
        /*file_column*/
    ];

    //public $createAdditionalData = ["creator_id"=>"auth:id"];
    //public $updateAdditionalData = ["last_editor_id"=>"auth:id"];

    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        // $data = m_posisi::where('id', $arrayData['m_posisi_id'])->first();
        // if($arrayData['gaji_pokok'] < $data['min_gaji_pokok'] && $arrayData['gaji_pokok'] > $data['max_gaji_pokok'] ){
        //     return response()->json(['errors' => 'Data Gaji Pokok tidak boleh kurang dari '.$data['min_gaji_pokok'].' dan tidak boleh lebih dari '.$data['max_gaji_pokok'].'']);
        // }

        return [
            "model" => $model,
            "data" => array_merge($arrayData, [
                "kode" =>
                    app()->request->kode ??
                    $this->helper->generateNomor("KODE STANDART GAJI"),
                //'m_dir_id' =>  $m_dir_id
            ]),
        ];
    }

    // public function createAfterTransaction( $newdata, $olddata, $data, $meta )
    // {
    //     $this->where('m_kary_id',$olddata)->whereNot('id',$newdata['id'])->update([
    //         'is_active' => false,
    //     ]);
    // }

    public function custom_getKary($req)
    {
        $branch_id = $req->branch_id ?? null;
        $subcomp_id = $req->subcomp_id ?? null;
        $kary_id = $req->kary_id ?? null;
        $search = $req->search ?? null;

        $m_kary = m_kary::whereHas("m_standart_gaji_n")
            ->whereHas("m_kary_det_jabatan", function ($q) use (
                $subcomp_id,
                $branch_id
            ) {
                $q
                ->where('is_primary', true)
                ->when($subcomp_id, function ($query, $subcomp_id) {
                    if ($subcomp_id != "null") {
                        $query->where("m_subcomp_id", $subcomp_id);
                    }
                })->when($branch_id, function ($query, $branch_id) {
                    if ($branch_id != "null") {
                        $query->where("m_branch_id", $branch_id);
                    }
                });
            })
            // ->where('atasan_id', $kary_id)
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query
                        ->where("kode", "ILIKE", "%{$search}%")
                        ->orWhere("nama_lengkap", "ILIKE", "%{$search}%");
                });
            })
            ->when($req->filter_kode, function ($q) use ($req) {
                $q->whereHas("m_standart_gaji_n.grading", function($q2) use ($req){
                    $q2->where("code", "ILIKE", "%{$req->filter_kode}%");
                });
            })

             ->when($req->filter_m_zona_nama, function ($q) use ($req) {
                $q->whereHas("m_standart_gaji_n.m_zona", function($q2) use ($req){
                    $q2->where("nama", "ILIKE", "%{$req->filter_m_zona_nama}%");
                });
            })
            // ->when($req->filter_kode, function ($q) use ($req) {
            //     $q->where("kode", "ILIKE", "%{$req->filter_kode}%");
            // })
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
                $q->whereHas("m_kary_det_jabatan.m_branch", function ($q2) use (
                    $req
                ) {
                    $q2->where("name", "ILIKE", "%{$req->filter_branch}%");
                });
            })
            ->get()
            ->map(function ($kary) {
                return [
                    "id"        => $kary->m_standart_gaji_n[0]?->id,
                    "m_kary.id" => $kary->id,
                    "m_comp_id" => $kary->m_kary_det_jabatan[0]->m_comp_id,
                    "branch_id" => $kary->m_kary_det_jabatan[0]->m_branch_id,
                    "m_subcomp_id" => $kary->m_kary_det_jabatan[0]->m_subcomp_id,
                    "nama_lengkap" => $kary->nama_lengkap,
                    "m_kary.nik" => $kary->nik,

                    "m_zona.nama" =>
                        $kary->m_standart_gaji_n[0]?->m_zona?->nama ?? null,

                    'kode' => $kary->m_standart_gaji_n[0]?->grading?->code,

                ];
            });

        // ->map(function ($kary) {
        //     $detJabatan = $kary->m_kary_det_jabatan->first();
        //     return [
        //         'id'         => $kary->id,
        //         // 'kode'       => $kary->kode,
        //         'nik'        => $kary->nik,
        //         'nama'       => $kary->nama_depan,
        //         'm_kary.nama_lengkap' => $kary->nama_lengkap,
        //         'status'     => $kary->is_active,
        //         'nama_atasan'=> $kary->atasan->nama_lengkap ?? null,
        //         'subcomp'    => $kary->m_kary_det_jabatan[0]->m_subcomp->name ?? null,
        //         'branch'     => $kary->m_kary_det_jabatan[0]->m_branch->name ?? null,
        //         'divisi'     => $kary->m_kary_det_jabatan[0]->m_divisi->name_old ?? null,
        //         // 'gaji'       => $kary->m_standart_gaji_n,
        //         'm_zona.nama' => $kary->m_standart_gaji_n[0]?->m_zona?->nama,
        //         'grading.code' => $kary->m_standart_gaji_n[0]?->grading?->code,
        //         'kode' => $kary->m_standart_gaji_n[0]?->grading?->code,
        //     ];
        // });

        return $this->helper->customResponse("Data Karyawan", 200, $m_kary);
    }

    public function public_download_template($req = null)
    {
        $headers = [
            'NIK / Kode Karyawan',
            'Nama Karyawan',
            'Tanggal Mulai (YYYY-MM-DD)',
            'Gaji Pokok',
            'Tunjangan Jabatan',
            'Tunjangan Fungsional',
            'Tunjangan Transport',
            'Tunjangan Produktifitas',
            'Tunjangan Posisi',
            'Tunjangan Kemahalan',
            'Cek Absensi (YA/TIDAK)',
            'Cek Terlambat (YA/TIDAK)',
            'Keterangan',
        ];

        $sampleKary = \DB::table('m_kary')
            ->where('is_active', true)
            ->whereNull('m_company_outsourcing_id')
            ->orderBy('id')
            ->first(['nik', 'kode', 'nama_lengkap']);

        $sample = [
            $sampleKary->nik ?? ($sampleKary->kode ?? '3515010101990001'),
            $sampleKary->nama_lengkap ?? 'Contoh Karyawan',
            date('Y-m-d'),
            3500000,
            250000,
            0,
            150000,
            0,
            0,
            0,
            'YA',
            'YA',
            'Import gaji pokok',
        ];

        if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Template Gaji');

            $colCount = count($headers);
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);

            foreach ($headers as $idx => $title) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                $sheet->setCellValue($colLetter . '1', $title);
                $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            }

            $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E3A8A'],
                ],
            ]);

            foreach ($sample as $idx => $val) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                if ($idx === 0) {
                    $sheet->setCellValueExplicit($colLetter . '2', (string) $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($colLetter . '2', $val);
                }
            }

            $filename = 'Format_Import_Master_Gaji.xlsx';
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            ob_start();
            $writer->save('php://output');
            $content = ob_get_clean();

            return response($content, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'max-age=0',
            ]);
        }

        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, $headers);
        fputcsv($fp, $sample);
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Format_Import_Master_Gaji.csv"',
        ]);
    }

    public function custom_download_template($req = null)
    {
        return $this->public_download_template($req);
    }

    public function custom_upload_excel($req)
    {
        $authUser = auth()->user();
        if (!$authUser) {
            return response()->json(['message' => 'Sesi login tidak valid.'], 401);
        }

        $userType = strtolower(trim((string) ($authUser->user_type ?? '')));
        $isAdmin = in_array($userType, ['admin', 'superadmin'], true) || ($authUser->username ?? '') === 'developer';
        $respoId = $req->input('respo_id');

        if (!$isAdmin && $respoId) {
            $hasAccess = \DB::table('m_respo_d as rd')
                ->join('m_role_d as rld', 'rld.m_role_id', '=', 'rd.m_role_id')
                ->join('m_menu as m', 'm.id', '=', 'rld.m_menu_id')
                ->where('rd.m_respo_id', (int) $respoId)
                ->where('m.path', '/m_standart_gaji')
                ->where('rld.can_create', true)
                ->exists();
            if (!$hasAccess) {
                return response()->json(['message' => 'Anda tidak memiliki hak akses untuk mengunggah data standar gaji.'], 403);
            }
        }

        if (!$req->hasFile('file')) {
            return response()->json(['message' => 'File Excel/CSV wajib dipilih.'], 422);
        }

        $file = $req->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return response()->json(['message' => 'Format file harus .xlsx, .xls, atau .csv.'], 422);
        }

        $rows = [];
        try {
            if ($ext === 'csv' || !class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                $handle = fopen($file->getRealPath(), 'r');
                if ($handle) {
                    $first = true;
                    while (($data = fgetcsv($handle, 0, ',')) !== false) {
                        if ($first && isset($data[0])) {
                            $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]);
                            $first = false;
                        }
                        $rows[] = $data;
                    }
                    fclose($handle);
                }
            } else {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
                $rows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
            }
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Gagal membaca file Excel: ' . $e->getMessage()], 422);
        }

        if (count($rows) < 2) {
            return response()->json(['message' => 'File kosong atau belum memiliki baris data.'], 422);
        }

        $parseAmount = function ($val) {
            if ($val === null || trim((string) $val) === '') return 0.0;
            if (is_numeric($val)) return (float) $val;
            $str = preg_replace('/[^0-9,.\-]/', '', trim((string) $val));
            if (substr_count($str, ',') === 1 && substr_count($str, '.') >= 1) {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } elseif (substr_count($str, '.') > 1) {
                $str = str_replace('.', '', $str);
            } elseif (substr_count($str, ',') > 1) {
                $str = str_replace(',', '', $str);
            } elseif (str_contains($str, ',') && !str_contains($str, '.')) {
                $parts = explode(',', $str);
                $str = (strlen($parts[1]) === 3) ? str_replace(',', '', $str) : str_replace(',', '.', $str);
            }
            return is_numeric($str) ? (float) $str : 0.0;
        };

        $parseBool = function ($val, $default = true) {
            $s = strtolower(trim((string) $val));
            if ($s === '') return $default;
            if (in_array($s, ['ya', 'yes', 'y', '1', 'true', 'aktif'], true)) return true;
            if (in_array($s, ['tidak', 'no', 'n', '0', 'false', 'nonaktif'], true)) return false;
            return $default;
        };

        $parseDate = function ($val) {
            if ($val === null || trim((string) $val) === '') return date('Y-m-d');
            if (is_numeric($val) && class_exists('\PhpOffice\PhpSpreadsheet\Shared\Date')) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val)->format('Y-m-d');
                } catch (\Throwable $e) {}
            }
            $str = trim((string) $val);
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
                $dt = \DateTime::createFromFormat($fmt, $str);
                if ($dt && $dt->format($fmt) === $str) {
                    return $dt->format('Y-m-d');
                }
            }
            $ts = strtotime($str);
            return $ts ? date('Y-m-d', $ts) : date('Y-m-d');
        };

        $reqBranchId = $req->input('branch_id') ?: $req->input('m_branch_id');
        if (in_array($reqBranchId, ['null', 'undefined', ''], true)) {
            $reqBranchId = null;
        }

        $karyList = \DB::table('m_kary')
            ->where('is_active', true)
            ->select('id', 'nik', 'kode', 'nama_lengkap', 'm_comp_id', 'm_dir_id', 'm_divisi_id', 'm_dept_id', 'm_zona_id', 'm_posisi_id', 'grading_id', 'm_subcomp_id', 'm_branch_id')
            ->get();

        $karyByKey = [];
        foreach ($karyList as $k) {
            if (!empty($k->nik)) $karyByKey[strtolower(trim((string) $k->nik))] = $k;
            if (!empty($k->kode)) $karyByKey[strtolower(trim((string) $k->kode))] = $k;
        }

        $errors = [];
        $toInsert = [];
        $seenKeys = [];

        foreach ($rows as $idx => $r) {
            if ($idx === 0) continue;
            $rowNum = $idx + 1;
            $key = trim((string) ($r[0] ?? ''));
            $gajiRaw = $r[3] ?? null;
            if ($key === '' && ($gajiRaw === null || trim((string) $gajiRaw) === '')) {
                continue;
            }

            if ($key === '') {
                $errors[] = "Baris {$rowNum}: NIK / Kode Karyawan wajib diisi.";
                continue;
            }

            $keyLower = strtolower($key);
            if (isset($seenKeys[$keyLower])) {
                $errors[] = "Baris {$rowNum}: NIK / Kode '{$key}' duplikat di dalam file (sudah ada di baris {$seenKeys[$keyLower]}).";
                continue;
            }
            $seenKeys[$keyLower] = $rowNum;

            $kary = $karyByKey[$keyLower] ?? null;
            if (!$kary) {
                $errors[] = "Baris {$rowNum}: Karyawan aktif dengan NIK/Kode '{$key}' tidak ditemukan.";
                continue;
            }

            if (!$isAdmin && $reqBranchId && (int) $kary->m_branch_id !== (int) $reqBranchId) {
                $errors[] = "Baris {$rowNum}: Karyawan '{$kary->nama_lengkap}' bukan bagian dari cabang respo aktif.";
                continue;
            }

            if ($gajiRaw === null || trim((string) $gajiRaw) === '') {
                $errors[] = "Baris {$rowNum}: Gaji Pokok wajib diisi.";
                continue;
            }

            $toInsert[] = [
                'm_kary_id' => $kary->id,
                'm_comp_id' => $kary->m_comp_id,
                'm_dir_id' => $kary->m_dir_id,
                'm_divisi_id' => $kary->m_divisi_id,
                'm_dept_id' => $kary->m_dept_id,
                'm_zona_id' => $kary->m_zona_id,
                'm_posisi_id' => $kary->m_posisi_id,
                'grading_id' => $kary->grading_id,
                'm_subcomp_id' => $kary->m_subcomp_id,
                'm_branch_id' => $kary->m_branch_id,
                'start_date' => $parseDate($r[2] ?? null),
                'gaji_pokok' => $parseAmount($gajiRaw),
                'gaji_pokok_periode' => 'BULANAN',
                'tunjangan_jabatan' => $parseAmount($r[4] ?? 0),
                'tunjangan_jabatan_periode' => 'BULANAN',
                'tunjangan_fungsional' => $parseAmount($r[5] ?? 0),
                'tunjangan_fungsional_periode' => 'BULANAN',
                'tunjangan_transport' => $parseAmount($r[6] ?? 0),
                'tunjangan_transport_periode' => 'BULANAN',
                'tunjangan_produktifitas' => $parseAmount($r[7] ?? 0),
                'tunjangan_produktifitas_periode' => 'BULANAN',
                'tunjangan_posisi' => $parseAmount($r[8] ?? 0),
                'tunjangan_posisi_periode' => 'BULANAN',
                'tunjangan_kemahalan' => $parseAmount($r[9] ?? 0),
                'tunjangan_kemahalan_periode' => 'BULANAN',
                'check_absence' => $parseBool($r[10] ?? 'YA', true),
                'check_late' => $parseBool($r[11] ?? 'YA', true),
                'desc' => trim((string) ($r[12] ?? '')) ?: null,
                'is_active' => true,
                'creator_id' => $authUser->id,
                'last_editor_id' => $authUser->id,
            ];
        }

        if (!empty($errors)) {
            return response()->json([
                'message' => 'Validasi gagal pada ' . count($errors) . ' baris.',
                'errors' => $errors,
            ], 422);
        }

        if (empty($toInsert)) {
            return response()->json(['message' => 'Tidak ada baris data valid untuk diimpor.'], 422);
        }

        \DB::beginTransaction();
        try {
            $now = now();
            foreach ($toInsert as $item) {
                $item['kode'] = $this->helper->generateNomor("KODE STANDART GAJI");
                $item['created_at'] = $now;
                $item['updated_at'] = $now;
                \DB::table('m_standart_gaji')->insert($item);
            }
            \DB::commit();

            return response()->json([
                'message' => count($toInsert) . ' data Master Standar Gaji berhasil diimpor.',
                'inserted' => count($toInsert),
            ], 200);
        } catch (\Throwable $e) {
            \DB::rollBack();
            return response()->json([
                'message' => 'Gagal menyimpan data impor: ' . $e->getMessage(),
            ], 500);
        }
    }
}
