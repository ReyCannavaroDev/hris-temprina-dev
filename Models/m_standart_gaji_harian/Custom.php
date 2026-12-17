<?php

namespace App\Models\CustomModels;

class m_standart_gaji_harian extends \App\Models\BasicModels\m_standart_gaji_harian
{    
    private $helper;

    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore("Helper");
    }

    public $fillable = [
        "kode", "m_kary_id", "start_date", "m_zona_id", "m_posisi_id", 
        "grading_id", "gaji_pokok", "check_late", "desc", "is_active", 
        "creator_id", "last_editor_id", "created_at", "updated_at", 
        "total_jam_kerja", "status", "m_branch_id"
    ];

    public $createable = [
        "kode", "m_kary_id", "start_date", "m_zona_id", "m_posisi_id", 
        "grading_id", "gaji_pokok", "check_late", "desc", "is_active", 
        "creator_id", "last_editor_id", "created_at", "updated_at", 
        "total_jam_kerja", "status", "m_branch_id"
    ];

    public $updateable = [
        "kode", "m_kary_id", "start_date", "m_zona_id", "m_posisi_id", 
        "grading_id", "gaji_pokok", "check_late", "desc", "is_active", 
        "creator_id", "last_editor_id", "created_at", "updated_at", 
        "total_jam_kerja", "status", "m_branch_id"
    ];

    public $searchable = [
        "kode", "m_kary_id", "start_date", "m_zona_id", "m_posisi_id", 
        "grading_id", "gaji_pokok", "check_late", "desc", "is_active", 
        "creator_id", "last_editor_id", "created_at", "updated_at", 
        "total_jam_kerja", "status", "m_branch_id"
    ];

    // Join tabel m_kary, m_company_outsourcing, m_branch, m_posisi agar query relasi lengkap
    public $joins = [
        "m_kary.id=m_standart_gaji_harian.m_kary_id",
        "m_company_outsourcing.id=m_kary.m_company_outsourcing_id",
        "m_branch.id=m_standart_gaji_harian.m_branch_id",
        "m_posisi.id=m_standart_gaji_harian.m_posisi_id"
    ];

    public $fileColumns = [
        /*file_column*/
    ];
    
    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        $chosenKaryId = req('m_kary_id');
        $rawInput = json_decode(app()->request->getContent(), true);
        if (!empty($rawInput['m_kary_id'])) {
            $chosenKaryId = $rawInput['m_kary_id'];
        }
        if (!empty($chosenKaryId)) {
            $arrayData['m_kary_id'] = $chosenKaryId;
            $branchId = \DB::table('m_kary')->where('id', $chosenKaryId)->value('m_branch_id');
            if ($branchId) {
                $arrayData['m_branch_id'] = $branchId;
            }
        }

        if (empty($arrayData['status'])) {
            $arrayData['status'] = 'DRAFT';
        }

        return [
            "model" => $model,
            "data" => array_merge($arrayData, [
                "kode" => app()->request->kode ?? $this->helper->generateNomor("KODE STANDART GAJI"),
            ]),
        ];
    }

    public function updateBefore($model, $arrayData, $metaData, $id = null)
    {
        // Guard penguncian data: Data POSTED atau IN_APPROVAL tidak boleh diubah
        if ($model && in_array(strtoupper(trim($model->status ?? '')), ['POSTED', 'IN_APPROVAL', 'IN APPROVAL'])) {
            throw new \Exception("Data standar gaji dengan status " . $model->status . " sudah terkunci dan tidak dapat diubah.");
        }

        $chosenKaryId = req('m_kary_id');
        $rawInput = json_decode(app()->request->getContent(), true);
        if (!empty($rawInput['m_kary_id'])) {
            $chosenKaryId = $rawInput['m_kary_id'];
        }
        if (!empty($chosenKaryId)) {
            $arrayData['m_kary_id'] = $chosenKaryId;
            $branchId = \DB::table('m_kary')->where('id', $chosenKaryId)->value('m_branch_id');
            if ($branchId) {
                $arrayData['m_branch_id'] = $branchId;
            }
        }

        return [
            "model" => $model,
            "data" => $arrayData,
        ];
    }

    public function deleteBefore($model, $arrayData, $metaData, $id = null)
    {
        // Guard penguncian data: Data POSTED atau IN_APPROVAL tidak boleh dihapus
        if ($model && in_array(strtoupper(trim($model->status ?? '')), ['POSTED', 'IN_APPROVAL', 'IN APPROVAL'])) {
            throw new \Exception("Data standar gaji dengan status " . $model->status . " sudah terkunci dan tidak dapat dihapus.");
        }
        return $model;
    }

    public function transformRowData( array $row )
    {
        $newData = [
            "gaji_pokok_formatted" => "Rp " . number_format($row['gaji_pokok'], 0, ',', '.'),
            "status" => $row['status'] ?? 'DRAFT',
        ];

        return array_merge( $row, $newData );
    }

    // Endpoint untuk mengajukan approval standar gaji harian OS ke HC Cabang
    public function custom_send_approval()
    {
        $id = req('id');
        $trx = $this->find($id);
        if (!$trx) {
            return $this->helper->customResponse("Data standar gaji tidak ditemukan", 404);
        }

        $currentStatus = strtoupper(trim($trx->status ?? ''));
        if (!in_array($currentStatus, ['DRAFT', 'REJECTED', ''])) {
            return $this->helper->customResponse("Hanya data berstatus DRAFT atau REJECTED yang dapat diajukan approval.", 400);
        }

        $kary = \DB::table('m_kary')->where('id', $trx->m_kary_id)->first();
        $branchId = $trx->m_branch_id ?: ($kary->m_branch_id ?? auth()->user()->m_branch_id ?? null);

        $conf = [
            "app_name"        => "APPROVAL STANDAR GAJI HARIAN OS",
            "trx_id"          => $trx->id,
            "trx_table"       => $this->getTable(),
            "trx_name"        => "Pengajuan Standar Gaji Harian OS (" . ($kary->nama_lengkap ?? $trx->kode) . ")",
            "form_name"       => "m_standart_gaji_harian_os",
            "trx_nomor"       => $trx->kode,
            "trx_date"        => date('Y-m-d'),
            "trx_creator_id"  => $trx->creator_id ?: auth()->user()->id,
            "m_branch_id"     => $branchId,
        ];

        try {
            $app = $this->helper->approvalCreateTicket($conf);
            if ($app) {
                $trx->update([
                    'status' => 'IN_APPROVAL',
                    'm_branch_id' => $branchId
                ]);
                return $this->helper->customResponse("Pengajuan approval ke HC Cabang berhasil dikirim", 200, $trx);
            } else {
                return $this->helper->customResponse("Gagal membuat tiket approval, pastikan konfigurasi approval cabang sudah tersedia.", 400);
            }
        } catch (\Throwable $e) {
            return $this->helper->customResponse("Terjadi kesalahan saat pengajuan approval: " . $e->getMessage(), 500);
        }
    }

    public function scopeharian($model)
    {
        $statusHarian = \DB::table('m_general')
            ->where('group', 'STATUS KARYAWAN')
            ->where(function ($q) {
                $q->where('value', 'HARIAN')
                  ->orWhereRaw("UPPER(value) LIKE '%HARIAN%'");
            })
            ->pluck('id')
            ->toArray();

        $statusOs = \DB::table('m_general')
            ->where('group', 'STATUS KARYAWAN OUTSOURCE')
            ->orWhereRaw("UPPER(value) LIKE '%OUTSOURCE%'")
            ->pluck('id')
            ->toArray();

        return $model
            ->whereNull('m_kary.m_company_outsourcing_id')
            ->when(!empty($statusOs), function ($q) use ($statusOs) {
                $q->whereNotIn('m_kary.status_kary_id', $statusOs);
            })
            ->when(!empty($statusHarian), function ($q) use ($statusHarian) {
                $q->whereIn('m_kary.status_kary_id', $statusHarian);
            });
    }

    public function scopeos($model)
    {
        $statusOs = \DB::table('m_general')
            ->where(function ($q) {
                $q->where('group', 'STATUS KARYAWAN OUTSOURCE')
                  ->orWhereRaw("UPPER(value) LIKE '%OUTSOURCE%'");
            })
            ->pluck('id')
            ->toArray();

        $authUser = auth()->user();
        $osId = request('m_os_id') ?: ($authUser->m_os_id ?? null);
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        $bersih = function ($v) {
            return (empty($v) || in_array($v, ['null', 'undefined', '[object Object]'], true)) ? null : $v;
        };
        $m_subcomp_id = $bersih(request('m_subcomp_id'));
        $m_branch_id  = $bersih(request('m_branch_id'));

        return $model
            ->where(function ($q) use ($statusOs) {
                $q->whereNotNull('m_kary.m_company_outsourcing_id');
                if (!empty($statusOs)) {
                    $q->orWhereIn('m_kary.status_kary_id', $statusOs);
                }
            })
            ->when(!empty($osId), function ($q) use ($osId) {
                $q->where('m_kary.m_company_outsourcing_id', $osId);
            })
            ->when($m_subcomp_id, function ($q) use ($m_subcomp_id) {
                is_array($m_subcomp_id)
                    ? $q->whereIn('m_kary.m_subcomp_id', $m_subcomp_id)
                    : $q->where('m_kary.m_subcomp_id', $m_subcomp_id);
            })
            ->when($m_branch_id, function ($q) use ($m_branch_id) {
                is_array($m_branch_id)
                    ? $q->whereIn('m_kary.m_branch_id', $m_branch_id)
                    : $q->where('m_kary.m_branch_id', $m_branch_id);
            });
    }

    public function public_download_template_harian($req = null)
    {
        $request = $req ?: app()->request;
        $isOs = strtolower((string) ($request->input('mode') ?? '')) === 'os';

        $headers = [
            'NIK / Kode Karyawan',
            'Nama Karyawan',
            'Tanggal Mulai (YYYY-MM-DD)',
            'Gaji Harian',
            'Total Jam Kerja',
            'Cek Terlambat (YA/TIDAK)',
            'Keterangan',
        ];

        $karyQuery = \DB::table('m_kary')->where('is_active', true);
        if ($isOs) {
            $karyQuery->whereNotNull('m_company_outsourcing_id');
        } else {
            $karyQuery->whereNull('m_company_outsourcing_id');
        }
        $sampleKary = $karyQuery->orderBy('id')->first(['nik', 'kode', 'nama_lengkap']);

        $sample = [
            $sampleKary->nik ?? ($sampleKary->kode ?? '3515010101990001'),
            $sampleKary->nama_lengkap ?? ($isOs ? 'Contoh Karyawan OS' : 'Contoh Karyawan Harian'),
            date('Y-m-d'),
            150000,
            8,
            'YA',
            $isOs ? 'Import gaji harian OS' : 'Import gaji harian',
        ];

        $filenameBase = $isOs ? 'Format_Import_Master_Gaji_Harian_OS' : 'Format_Import_Master_Gaji_Harian';

        if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle($isOs ? 'Template Gaji OS' : 'Template Gaji Harian');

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

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            ob_start();
            $writer->save('php://output');
            $content = ob_get_clean();

            return response($content, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filenameBase . '.xlsx"',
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
            'Content-Disposition' => 'attachment; filename="' . $filenameBase . '.csv"',
        ]);
    }

    public function custom_download_template_harian($req = null)
    {
        return $this->public_download_template_harian($req);
    }

    public function custom_upload_harian_excel($req)
    {
        $authUser = auth()->user();
        if (!$authUser) {
            return response()->json(['message' => 'Sesi login tidak valid.'], 401);
        }

        $isOs = strtolower((string) ($req->input('mode') ?? '')) === 'os';
        $userType = strtolower(trim((string) ($authUser->user_type ?? '')));
        $isAdmin = in_array($userType, ['admin', 'superadmin'], true) || ($authUser->username ?? '') === 'developer';
        $respoId = $req->input('respo_id');

        if (!$isAdmin && $respoId) {
            $menuPaths = $isOs ? ['/m_standart_gaji_harian_os'] : ['/m_standart_gaji_harian'];
            $hasAccess = \DB::table('m_respo_d as rd')
                ->join('m_role_d as rld', 'rld.m_role_id', '=', 'rd.m_role_id')
                ->join('m_menu as m', 'm.id', '=', 'rld.m_menu_id')
                ->where('rd.m_respo_id', (int) $respoId)
                ->whereIn('m.path', $menuPaths)
                ->where('rld.can_create', true)
                ->exists();
            if (!$hasAccess) {
                return response()->json(['message' => 'Anda tidak memiliki hak akses untuk mengunggah data standar gaji harian.'], 403);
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

        $userOsId = $authUser->m_os_id ?? null;
        if (!$userOsId && $authUser && !empty($authUser->m_kary_id)) {
            $userOsId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        $reqBranchId = $req->input('branch_id') ?: $req->input('m_branch_id');
        if (in_array($reqBranchId, ['null', 'undefined', ''], true)) {
            $reqBranchId = null;
        }

        $karyList = \DB::table('m_kary')
            ->where('is_active', true)
            ->select('id', 'nik', 'kode', 'nama_lengkap', 'm_zona_id', 'm_posisi_id', 'grading_id', 'm_branch_id', 'm_company_outsourcing_id')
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

            if ($isOs && !empty($userOsId) && (int) $kary->m_company_outsourcing_id !== (int) $userOsId) {
                $errors[] = "Baris {$rowNum}: Karyawan '{$kary->nama_lengkap}' bukan milik PT Outsource Anda.";
                continue;
            }

            if (!$isAdmin && $reqBranchId && (int) $kary->m_branch_id !== (int) $reqBranchId) {
                $errors[] = "Baris {$rowNum}: Karyawan '{$kary->nama_lengkap}' bukan bagian dari cabang respo aktif.";
                continue;
            }

            if ($gajiRaw === null || trim((string) $gajiRaw) === '') {
                $errors[] = "Baris {$rowNum}: Gaji Harian wajib diisi.";
                continue;
            }

            $jamKerja = $parseAmount($r[4] ?? 8);
            if ($jamKerja <= 0) $jamKerja = 8;

            $toInsert[] = [
                'm_kary_id' => $kary->id,
                'm_zona_id' => $kary->m_zona_id,
                'm_posisi_id' => $kary->m_posisi_id,
                'grading_id' => $kary->grading_id,
                'm_branch_id' => $kary->m_branch_id,
                'start_date' => $parseDate($r[2] ?? null),
                'gaji_pokok' => $parseAmount($gajiRaw),
                'total_jam_kerja' => $jamKerja,
                'check_late' => $parseBool($r[5] ?? 'YA', true),
                'desc' => trim((string) ($r[6] ?? '')) ?: null,
                'status' => 'DRAFT',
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
                \DB::table('m_standart_gaji_harian')->insert($item);
            }
            \DB::commit();

            return response()->json([
                'message' => count($toInsert) . ' data Master Gaji Harian berhasil diimpor.',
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

