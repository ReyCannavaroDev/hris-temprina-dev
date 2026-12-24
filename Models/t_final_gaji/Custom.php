<?php

namespace App\Models\CustomModels;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Carbon\Carbon;
Carbon::setLocale("id");

use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class t_final_gaji extends \App\Models\BasicModels\t_final_gaji
{
    private $helper;
    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore("Helper");
    }

    public $fillable = [
        "nomor", "m_comp_id", "periode_awal", "periode_akhir", "total_pengeluaran_gaji", 
        "desc", "status", "creator_id", "last_editor_id", "is_os", "m_company_outsourcing_id", "m_branch_id"
    ];
    public $createable = [
        "nomor", "m_comp_id", "periode_awal", "periode_akhir", "total_pengeluaran_gaji", 
        "desc", "status", "creator_id", "last_editor_id", "is_os", "m_company_outsourcing_id", "m_branch_id"
    ];
    public $updateable = [
        "nomor", "m_comp_id", "periode_awal", "periode_akhir", "total_pengeluaran_gaji", 
        "desc", "status", "creator_id", "last_editor_id", "is_os", "m_company_outsourcing_id", "m_branch_id"
    ];
    public $searchable = [
        "id", "nomor", "m_comp_id", "periode_awal", "periode_akhir", "total_pengeluaran_gaji", 
        "desc", "status", "creator_id", "last_editor_id", "created_at", "updated_at", 
        "is_os", "m_company_outsourcing_id", "m_branch_id"
    ];
    public $joins = [
        "m_comp.id=t_final_gaji.m_comp_id",
        "m_company_outsourcing.id=t_final_gaji.m_company_outsourcing_id",
        "m_branch.id=t_final_gaji.m_branch_id",
        "default_users.id=t_final_gaji.creator_id",
        "default_users.id=t_final_gaji.last_editor_id"
    ];

    public $fileColumns = [
        /*file_column*/
    ];

    public $createAdditionalData = ["creator_id" => "auth:id"];
    public $updateAdditionalData = ["last_editor_id" => "auth:id"];

    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        $req = app()->request;
        $isOs = !empty($arrayData['is_os']) || !empty($req->is_os) || !empty($req->m_company_outsourcing_id) || !empty($arrayData['m_company_outsourcing_id']);
        if ($isOs) {
            $arrayData['is_os'] = true;
            if (!empty($req->m_company_outsourcing_id)) {
                $arrayData['m_company_outsourcing_id'] = $req->m_company_outsourcing_id;
            }
            if (!empty($req->m_branch_id)) {
                $arrayData['m_branch_id'] = $req->m_branch_id;
            }
        }

        $nomor = null;
        try {
            if ($isOs) {
                $cekNum = \DB::table('m_generate_num')->where('nama', 'KODE FINAL GAJI OS')->where('is_active', true)->first();
                if ($cekNum) {
                    $nomor = $this->helper->generateNomor("KODE FINAL GAJI OS");
                }
            }
            if (!$nomor) {
                $nomor = $this->helper->generateNomor("KODE FINAL GAJI");
            }
        } catch (\Throwable $e) {
            $prefix = $isOs ? 'FG-OS' : 'FG';
            $nomor = $prefix . '-' . date('Ymd') . '-' . sprintf('%04d', rand(1, 9999));
        }

        $newArrayData = array_merge($arrayData, [
            "nomor" => $nomor,
            "status" => $arrayData['status'] ?? 'DRAFT',
        ]);

        return [
            "model" => $model,
            "data" => $newArrayData,
        ];
    }

    public function updateBefore($model, $arrayData, $metaData, $id = null)
    {
        $existing = \DB::table('t_final_gaji')->where('id', $id)->first();
        if ($existing && in_array(strtoupper(trim($existing->status ?? '')), ['IN_APPROVAL', 'IN APPROVAL', 'POSTED'])) {
            return [
                "model" => $model,
                "data" => $arrayData,
                "errors" => ["Data Finalisasi Gaji sudah berstatus " . $existing->status . " dan terkunci. Tidak dapat diubah."]
            ];
        }

        return [
            "model" => $model,
            "data" => $arrayData
        ];
    }

    public function deleteBefore($model, $arrayData, $metaData, $id = null)
    {
        $existing = \DB::table('t_final_gaji')->where('id', $id)->first();
        if ($existing && in_array(strtoupper(trim($existing->status ?? '')), ['IN_APPROVAL', 'IN APPROVAL', 'POSTED'])) {
            return [
                "model" => $model,
                "errors" => ["Data Finalisasi Gaji sudah berstatus " . $existing->status . " dan terkunci. Tidak dapat dihapus."]
            ];
        }

        return [
            "model" => $model
        ];
    }

    public function custom_tes()
    {
        $det = t_final_gaji_det::with([
            "t_final_gaji_det_rincian" => function ($query) {
                $query->where("t_potongan_id", "!=", null);
            },
        ])
            ->where("t_final_gaji_id", 1)
            ->get();

        return response()->json($det);
    }

    public function custom_postData($request)
    {
        \DB::beginTransaction();
        $data = t_final_gaji::find($request->id);

        if (!$data) {
            return response()->json(["error" => "Data tidak ditemukan."], 404);
        }

        try {
            $update = $data->update([
                "status" => "POSTED",
            ]);
            $create = true;
            $det = t_final_gaji_det::with([
                "t_final_gaji_det_rincian" => function ($query) {
                    $query->where("t_potongan_id", "!=", null);
                },
            ])
                ->where("t_final_gaji_id", $request->id)
                ->get();
            foreach ($det as $dt) {
                foreach ($dt["t_final_gaji_det_rincian"] as $dt1) {
                    $potongan = t_potongan::where(
                        "id",
                        $dt1["t_potongan_id"]
                    )->first();
                    $create =
                        t_potongan_det_bayar::create([
                            "m_potongan_id" => $dt1["t_potongan_id"],
                            "t_final_gaji_id" => $request->id,
                            "percentage" => $potongan["percentage"],
                            "nilai" => $dt1["value"],
                            "paid_at" => \Carbon::now(),
                        ]) && $create;
                }
                // if($create){
                //     $cekAngsuran = t_potongan_det_bayar::where('t_potongan_id')
                // }
            }

            if ($update && $create) {
                \DB::commit();
                return response()->json([
                    "message" => "Data berhasil diposting.",
                ]);
            } else {
                \DB::rollback();
                return response()->json(
                    ["error" => "Gagal memperbarui status."],
                    500
                );
            }
        } catch (\Exception $e) {
            \DB::rollBack();
            // Handle exception, log error messages, etc.
            return response()->json(
                ["error" => "Terjadi kesalahan: " . $e->getMessage()],
                500
            );
        }
    }

    //report excel

    public function custom_exportBNI($req)
    {
        try {
            $fileName =
                "export-gaji-bni-" . Carbon::now()->format("YmdHis") . ".csv";

            $t_final_gaji_id = $req->f_id ?? 0;
            $karyawan = t_final_gaji_det::where(
                "t_final_gaji_id",
                $t_final_gaji_id
            )->get();
            $branch = m_branch::findOrFail($req->m_branch_id);

            $jumlahKaryawan = $karyawan->count();
            $tanggalExport = Carbon::now()->format("Y/m/d_H:i:s");
            $tanggalGaji = Carbon::now()->format("Ymd");
            $noRekSumber = $branch->no_rek_cabang ?? "2911777557";
            $totalGaji = (int) $karyawan->sum(fn($k) => $k->total_gaji ?? 0);

            return response()->streamDownload(
                function () use (
                    $tanggalExport,
                    $jumlahKaryawan,
                    $tanggalGaji,
                    $noRekSumber,
                    $totalGaji,
                    $karyawan
                ) {
                    $file = fopen("php://output", "w");

                    // Baris 1
                    fputcsv($file, [$tanggalExport, $jumlahKaryawan]);

                    // Baris 2
                    fputcsv($file, [
                        "P",
                        $tanggalGaji,
                        $noRekSumber,
                        $karyawan->count(),
                        $totalGaji,
                    ]);

                    // Baris 3 dst
                    foreach ($karyawan as $row) {
                        fputcsv($file, [
                            $row->m_kary?->m_kary_det_pemb?->first()?->no_rek,
                            $row->m_kary?->m_kary_det_pemb?->first()
                                ?->atas_nama_rek,
                            (int) $row->total_gaji ?? 0,
                            \Carbon\Carbon::parse(
                                $row->periode
                            )->translatedFormat("F Y"),
                        ]);
                    }

                    fclose($file);
                },
                $fileName,
                [
                    "Content-Type" => "text/csv; charset=UTF-8",
                ]
            );
        } catch (\Exception $e) {
            return response()->json(
                ["error" => "Terjadi kesalahan: " . $e->getMessage()],
                500
            );
        }
    }

    public function public_exportPajakRekonsiliasi($req)
    {
        try {
            // 1. Handle Multi f_id (Support array JSON [33,34] atau string comma-separated 33,34)
            $f_id_raw = $req->f_id;
            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }
            $ids = array_values(array_map('trim', array_filter((array) $ids)));

            $branch_id = $req->m_branch_id;
            // 2. Load Data dengan Eager Loading lengkap
            $karyawan = t_final_gaji_det::with([
                "m_kary.m_divisi",
                "m_kary.m_branch",
                "m_kary.m_subcomp.m_company",
                "m_kary.tanggungan",
                "t_final_gaji_det_rincian",
                "t_final_gaji"
            ])
            ->whereIn("t_final_gaji_id", $ids)
            ->when($branch_id, function ($query) use ($branch_id) {
                return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                    $q->where('m_branch_id', $branch_id);
                });
            })
            ->get();

            // 3. Grouping berdasarkan Cabang
            $groupedByBranch = $karyawan->groupBy(function ($item) {
                return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
            });

            $rows = [];
            foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                // Header Cabang
                $rows[] = [
                    "BULAN" => '', "CABANG" => "CABANG: " . strtoupper($branchName), "NO" => '', "NIP" => '', "NAMA" => '', "STATUS" => '', 
                    "THP_FINAL" => '', "GAJI_POKOK" => '', "BONUS" => '', "LEMBUR" => '', "SANKSI" => '', "LAIN" => '', 
                    "ASKES" => '', "RAWAT_INAP" => '', "BPJS_KES" => '', "JKK" => '', "JKM" => '', "PERDIN" => '', 
                    "BPJS_PENSIUN" => '', "JHT_TK" => '', "POT_PROD" => '', "SANKSI_CETAK" => '', "T_JABATAN" => '',"T_FUNGSIONAL" => '', "T_PPH" => '',"PPH21" => ''
                ];

                // Akumulasi Total Cabang
                $bt = ["thp" => 0, "gp" => 0, "bonus" => 0, "lembur" => 0, "sanksi" => 0, "lain" => 0, "askes" => 0, "ri" => 0, "bkes" => 0, "jkk" => 0, "jkm" => 0, "perdin" => 0, "bp" => 0, "jht" => 0, "prod" => 0, "sc" => 0, "tunjab" => 0, "tunfung" => 0];

                foreach ($itemsInBranch as $row) {
                    $rincian = $row->t_final_gaji_det_rincian;
                    $periodeGaji = \Carbon\Carbon::parse($row->t_final_gaji->periode_akhir);
                    $bulan = $periodeGaji->month;
                    $tahun = $periodeGaji->year;
                    $karyawanId = $row->m_kary_id;
                    $m_company = $row->m_kary?->m_subcomp?->m_company;

                    // 1. Gaji Pokok & THP Final
                    $valGajiPokok = $rincian->where("name", "gaji_pokok")->sum("value");
                    $val_tunjab = $rincian->where("name", "tunjangan_posisi")->sum("value");
                    $val_tunfung = $rincian->where("name", "tunjangan_fungsional")->sum("value");

                    $valThpFinal = $rincian->filter(function($i) {
                        $name = strtolower($i->name);
                        return $i->factor === '+' 
                            && !str_contains($name, 'bonus') 
                            && !str_contains($name, 'lembur') 
                            && !str_contains($name, 'perdin') 
                            && !str_contains($name, 'askes');
                    })->sum("value");

                    // 2. Iuran Perusahaan (Hanya jika ada potongan karyawan terkait)
                    $hasBpjsKes = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->count() > 0;
                    $hasBpjsTk  = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->count() > 0;
                    $hasBpjsPen = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->count() > 0;

                    $komponenBase = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
                    $baseUpah = (int) $rincian->whereIn("name", $komponenBase)->sum("value");

                    $valBpjsKes = $hasBpjsKes ? round($baseUpah * 0.04) : 0;
                    $valJkk     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkk ?? 0.24) / 100) * $baseUpah) : 0;
                    $valJkm     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkm ?? 0.3) / 100) * $baseUpah) : 0;
                    $valJht     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jht ?? 3.7) / 100) * $baseUpah) : 0;
                    $valBpjsPen = $hasBpjsPen ? round(((float) ($m_company?->iuran_jp ?? 2.0) / 100) * $baseUpah) : 0;

                    // 3. Rawat Inap & Komponen Lain
                    //$valRawatInap = ($row->m_kary->plafond_ranap ?? 0) / 12;
                    $tahunGaji = $periodeGaji->year;
                    $ranap = t_plafond_ranap::where('m_kary_id', $row->m_kary?->id)->where('tahun', $tahunGaji)->first();
                    $valKlaimRanap = \DB::table('t_klaim_ranap')
                        ->where('m_kary_id', $karyawanId)
                        ->where('status', 'POSTED')
                        ->whereMonth('periode_akhir', $bulan)
                        ->whereYear('periode_akhir', $tahun)
                        ->sum('total_nominal') ?? 0;
                    $valRawatInap = (($ranap?->plafond ?? 0) / 12) + $valKlaimRanap;

                    $valBonus  = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "bonus"))->sum("value");
                    $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "lembur"))->sum("value");
                    $valSanksi = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "terlambat"))->sum("value");
                    $valAbsen  = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "tidak masuk kerja"))->sum("value");
                    
                    $valPotProd = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), "produktifitas"))->sum("value");
                    $valPotSalah = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), "kesalahan kerja"))->sum("value");

                    $valAskes  = t_klaim_askes::where("m_kary_id", $karyawanId)->where("status", "POSTED")->whereMonth("periode_akhir", $bulan)->whereYear("periode_akhir", $tahun)->sum("total_nominal");
                    $valPerdin = t_penyelesaian_perdin::join("t_perdin", "t_penyelesaian_perdin.t_perdin_id", "=", "t_perdin.id")
                                ->where("t_perdin.m_kary_id", $karyawanId)->where("t_penyelesaian_perdin.status", "APPROVED")->whereMonth("t_perdin.date_to", $bulan)->whereYear("t_perdin.date_to", $tahun)->sum("t_penyelesaian_perdin.total_biaya");

                    $rows[] = [
                        "BULAN" => $periodeGaji->format("Ym"),
                        "CABANG" => $branchName,
                        "NO" => $row->m_kary->no_registrasi ?? "-",
                        "NIP" => $row->m_kary->nip ?? "-",
                        "NAMA" => $row->m_kary->nama_lengkap ?? "-",
                        "STATUS" => $row->m_kary->tanggungan?->value ?? "-",
                        "THP_FINAL" => $valThpFinal,
                        "GAJI_POKOK" => $valGajiPokok,
                        "BONUS" => $valBonus,
                        "LEMBUR" => $valLembur,
                        "SANKSI" => $valSanksi,
                        "LAIN" => $valAbsen,
                        "ASKES" => $valAskes,
                        "RAWAT_INAP" => $valRawatInap,
                        "BPJS_KES" => $valBpjsKes,
                        "JKK" => $valJkk,
                        "JKM" => $valJkm,
                        "PERDIN" => $valPerdin,
                        "BPJS_PENSIUN" => $valBpjsPen,
                        "JHT_TK" => $valJht,
                        "POT_PROD" => $valPotProd,
                        "SANKSI_CETAK" => $valPotSalah,
                        "T_JABTAN" => $val_tunjab,
                        "T_FUNGSIONAL" => $val_tunfung,
                        "T_PPH" => 0,
                        "PPH21" => 0,
                    ];

                    // Update Akumulasi Branch
                    $bt['thp'] += $valThpFinal; $bt['gp'] += $valGajiPokok; $bt['bonus'] += $valBonus; $bt['lembur'] += $valLembur; $bt['sanksi'] += $valSanksi;
                    $bt['lain'] += $valAbsen; $bt['askes'] += $valAskes; $bt['ri'] += $valRawatInap; $bt['bkes'] += $valBpjsKes; $bt['jkk'] += $valJkk; $bt['jkm'] += $valJkm;
                    $bt['perdin'] += $valPerdin; $bt['bp'] += $valBpjsPen; $bt['jht'] += $valJht; $bt['prod'] += $valPotProd; $bt['sc'] += $valPotSalah;
                    $bt['tunjab'] += $val_tunjab;
                    $bt['tunfung'] += $val_tunfung;
                }

                // Row Total Cabang
                $rows[] = [
                    "BULAN" => '', "CABANG" => "TOTAL " . strtoupper($branchName), "NO" => '', "NIP" => '', "NAMA" => '', "STATUS" => '', 
                    "THP_FINAL" => $bt['thp'], "GAJI_POKOK" => $bt['gp'], "BONUS" => $bt['bonus'], "LEMBUR" => $bt['lembur'], "SANKSI" => $bt['sanksi'], "LAIN" => $bt['lain'], 
                    "ASKES" => $bt['askes'], "RAWAT_INAP" => $bt['ri'], "BPJS_KES" => $bt['bkes'], "JKK" => $bt['jkk'], "JKM" => $bt['jkm'], "PERDIN" => $bt['perdin'], 
                    "BPJS_PENSIUN" => $bt['bp'], "JHT_TK" => $bt['jht'], "POT_PROD" => $bt['prod'], "SANKSI_CETAK" => $bt['sc'], "T_JABATAN" => $bt['tunjab'], "T_FUNGSIONAL" => $bt['tunfung'], "T_PPH" => 0, "PPH21" => 0
                ];
                $rows[] = ["BULAN" => '']; // Spacer
            }

            // Penamaan File
            $firstId = reset($ids);
            $fileDesc = count($ids) > 1 ? "MULTIPLE-PERIODE" : ($this->find($firstId)->desc ?? "EXPORT");
            $fileName = "export-pajak-rekonsiliasi-" . $fileDesc . "-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return \Maatwebsite\Excel\Facades\Excel::download(new class (collect($rows)) implements \Maatwebsite\Excel\Concerns\FromCollection, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithColumnFormatting, \Maatwebsite\Excel\Concerns\ShouldAutoSize {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["Bulan", "Cabang", "No", "NIP", "Nama", "Status", "THP Final", "Gaji Pokok", "Bonus", "Lembur", "Sanksi", "Lain", "Askes", "Rawat Inap", "BPJS Kesehatan", "JKK", "JKM", "Perdin", "BPJS Pensiun", "JHT TK", "Potongan Produktifitas", "Sanksi Kesalahan Kerja", 'T. Jabatan', 'T. Fungsional', 'T. PPH', 'PPH21'];
                }
                public function columnFormats(): array {
                    $fmt = "#,##0";
                    return ["G"=>$fmt, "H"=>$fmt, "I"=>$fmt, "J"=>$fmt, "K"=>$fmt, "L"=>$fmt, "M"=>$fmt, "N"=>$fmt, "O"=>$fmt, "P"=>$fmt, "Q"=>$fmt, "R"=>$fmt, "S"=>$fmt, "T"=>$fmt, "U"=>$fmt, "V"=>$fmt, "W"=>$fmt, "X"=>$fmt, "Y"=>$fmt, "Z"=>$fmt,];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }
    
    public function public_exportPajakCostCenter($req)
    {
        try {
            // 1. Handle Multi f_id
            $f_id_raw = $req->f_id;
            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }
            $ids = array_values(array_map('trim', array_filter((array) $ids)));

            $branch_id = $req->m_branch_id;

            // 2. Load Data (Eager Loading lengkap)
            $karyawan = t_final_gaji_det::with([
                "m_kary.m_divisi",
                "m_kary.m_branch",
                "m_kary.status_kary",
                "m_kary.m_subcomp.m_company",
                "t_final_gaji_det_rincian.t_potongan.jenis_potongan",
                "t_final_gaji"
            ])
            ->whereIn("t_final_gaji_id", $ids)
            ->when($branch_id, function ($query) use ($branch_id) {
                return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                    $q->where('m_branch_id', $branch_id);
                });
            })
            ->get();

            $rows = [];
            $groupedByBranch = $karyawan->groupBy(fn($item) => $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI');

            foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                // Header Cabang
                $rows[] = [
                    "BULAN" => '', "LABEL" => "CABANG: " . strtoupper($branchName), "QTY" => '', 
                    "THP_FINAL" => '', "GAJI_POKOK" => '', "BONUS" => '', "LEMBUR" => '', "SANKSI" => '', "LAIN" => '', 
                    "ASKES" => '', "RAWAT_INAP" => '', "BPJS_KES" => '', "JKK" => '', "JKM" => '', "PERDIN" => '', 
                    "BPJS_PENSIUN" => '', "JHT_TK" => '', "POT_PROD" => '', "SANKSI_CETAK" => '', "T_JABATAN" => '', "T_FUNGSIONAL" => '',
                    "T_PPH" => '', "PPH21" => '' // Menambahkan kembali kolom PPH
                ];

                // Akumulator Cabang
                $bt = ["qty" => 0, "thp" => 0, "gp" => 0, "bonus" => 0, "lembur" => 0, "sanksi" => 0, "lain" => 0, "askes" => 0, "ri" => 0, "bkes" => 0, "jkk" => 0, "jkm" => 0, "perdin" => 0, "bp" => 0, "jht" => 0, "prod" => 0, "sc" => 0, "tunjab" => 0, "tunfung" => 0, "tpph" => 0, "pph21" => 0];

                $groupedByStatus = $itemsInBranch->groupBy(fn($item) => $item->m_kary?->status_kary?->value ?? 'TIDAK TERDEFINISI');

                foreach ($groupedByStatus as $statusName => $itemsByStatus) {
                    $rows[] = ["BULAN" => '', "LABEL" => "   STATUS: " . strtoupper($statusName)];
                    $st = ["qty" => 0, "thp" => 0, "gp" => 0, "bonus" => 0, "lembur" => 0, "sanksi" => 0, "lain" => 0, "askes" => 0, "ri" => 0, "bkes" => 0, "jkk" => 0, "jkm" => 0, "perdin" => 0, "bp" => 0, "jht" => 0, "prod" => 0, "sc" => 0, "tunjab" => 0, "tunfung" => 0, "tpph" => 0, "pph21" => 0];

                    // Grouping per Cost Center
                    $groupedByCC = $itemsByStatus->groupBy(function ($item) {
                        if (!$item->m_kary) return 'DATA TIDAK DITEMUKAN';
                        $divisiId = $item->m_kary->m_divisi->name ?? 0;
                        $posisiId = $item->m_kary->m_posisi_id ?? 0;
                        $level = m_level_posisi::whereHas('m_level_posisi_d', fn($q) => $q->where('m_posisi_id', $posisiId))->first();
                        $cc = m_cost_center::whereHas('m_cost_center_d', fn($q) => $q->where('m_divisi_id', $divisiId)->where('m_level_posisi_id', $level?->id ?? 0))->first();
                        return $cc ? $cc->cost_name : 'TANPA COST CENTER';
                    });

                    foreach ($groupedByCC as $ccName => $itemsInCC) {
                        $ccAccum = ["thp" => 0, "gp" => 0, "bonus" => 0, "lembur" => 0, "sanksi" => 0, "lain" => 0, "bkes" => 0, "jkk" => 0, "jkm" => 0, "jht" => 0, "bp" => 0, "prod" => 0, "sc" => 0, "tunjab" => 0, "tunfung" => 0, "tpph" => 0, "pph21" => 0];

                        foreach ($itemsInCC as $row) {
                            $rincian = $row->t_final_gaji_det_rincian;
                            $m_company = $row->m_kary?->m_subcomp?->m_company;
                            
                            // Logika Kalkulasi Pajak Rekonsiliasi
                            $valGajiPokok = $rincian->where("name", "gaji_pokok")->sum("value");
                            $val_tunjab = $rincian->where("name", "tunjangan_posisi")->sum("value");
                            $val_tunfung = $rincian->where("name", "tunjangan_fungsional")->sum("value");
                            $valThpFinal = $rincian->filter(fn($i) => $i->factor === '+' && !str_contains(strtolower($i->name), 'bonus') && !str_contains(strtolower($i->name), 'lembur'))->sum("value");
                            
                            $baseUpah = (int) $rincian->whereIn("name", ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"])->sum("value");

                            $hasBpjsTk = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'jht'))->count() > 0;
                            $hasBpjsKes = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->count() > 0;

                            $ccAccum['thp'] += $valThpFinal;
                            $ccAccum['gp'] += $valGajiPokok;
                            $ccAccum['tunjab'] += $val_tunjab;
                            $ccAccum['tunfung'] += $val_tunfung;
                            $ccAccum['bkes'] += $hasBpjsKes ? round($baseUpah * 0.04) : 0;
                            $ccAccum['jkk'] += $hasBpjsTk ? round(((float)($m_company?->iuran_jkk ?? 0.24)/100) * $baseUpah) : 0;
                            $ccAccum['jkm'] += $hasBpjsTk ? round(((float)($m_company?->iuran_jkm ?? 0.3)/100) * $baseUpah) : 0;
                            $ccAccum['jht'] += $hasBpjsTk ? round(((float)($m_company?->iuran_jht ?? 3.7)/100) * $baseUpah) : 0;
                            $ccAccum['tpph'] += 0; // Sesuai original (bisa diisi rincian pph jika ada)
                            $ccAccum['pph21'] += 0;
                        }

                        $rows[] = [
                            "BULAN" => \Carbon\Carbon::parse($itemsInCC->first()->t_final_gaji->periode_akhir)->format("Ym"),
                            "LABEL" => "      " . $ccName,
                            "QTY" => $itemsInCC->count(),
                            "THP_FINAL" => $ccAccum['thp'], "GAJI_POKOK" => $ccAccum['gp'], "BONUS" => 0, "LEMBUR" => 0, "SANKSI" => 0, "LAIN" => 0, "ASKES" => 0, "RAWAT_INAP" => 0,
                            "BPJS_KES" => $ccAccum['bkes'], "JKK" => $ccAccum['jkk'], "JKM" => $ccAccum['jkm'], "PERDIN" => 0, "BPJS_PENSIUN" => 0, "JHT_TK" => $ccAccum['jht'],
                            "POT_PROD" => 0, "SANKSI_CETAK" => 0, "T_JABATAN" => $ccAccum['tunjab'], "T_FUNGSIONAL" => $ccAccum['tunfung'],
                            "T_PPH" => $ccAccum['tpph'], "PPH21" => $ccAccum['pph21']
                        ];

                        foreach($ccAccum as $k => $v) { $st[$k] += $v; }
                        $st['qty'] += $itemsInCC->count();
                    }

                    // Baris Subtotal Status
                    $rows[] = [
                        "BULAN" => '', "LABEL" => "   SUB-TOTAL " . strtoupper($statusName), "QTY" => $st['qty'], 
                        "THP_FINAL" => $st['thp'], "GAJI_POKOK" => $st['gp'], "BONUS" => 0, "LEMBUR" => 0, "SANKSI" => 0, "LAIN" => 0, "ASKES" => 0, "RAWAT_INAP" => 0, 
                        "BPJS_KES" => $st['bkes'], "JKK" => $st['jkk'], "JKM" => $st['jkm'], "PERDIN" => 0, "BPJS_PENSIUN" => 0, "JHT_TK" => $st['jht'], 
                        "POT_PROD" => 0, "SANKSI_CETAK" => 0, "T_JABATAN" => $st['tunjab'], "T_FUNGSIONAL" => $st['tunfung'],
                        "T_PPH" => $st['tpph'], "PPH21" => $st['pph21']
                    ];
                    foreach($st as $k => $v) { $bt[$k] += $v; }
                }

                // Baris Total Cabang
                $rows[] = [
                    "BULAN" => '', "LABEL" => "TOTAL CABANG " . strtoupper($branchName), "QTY" => $bt['qty'], 
                    "THP_FINAL" => $bt['thp'], "GAJI_POKOK" => $bt['gp'], "BONUS" => 0, "LEMBUR" => 0, "SANKSI" => 0, "LAIN" => 0, "ASKES" => 0, "RAWAT_INAP" => 0, 
                    "BPJS_KES" => $bt['bkes'], "JKK" => $bt['jkk'], "JKM" => $bt['jkm'], "PERDIN" => 0, "BPJS_PENSIUN" => 0, "JHT_TK" => $bt['jht'], 
                    "POT_PROD" => 0, "SANKSI_CETAK" => 0, "T_JABATAN" => $bt['tunjab'], "T_FUNGSIONAL" => $bt['tunfung'],
                    "T_PPH" => $bt['tpph'], "PPH21" => $bt['pph21']
                ];
                $rows[] = ["BULAN" => ''];
            }

            $fileName = "export-pajak-cc-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";
            return \Maatwebsite\Excel\Facades\Excel::download(new class (collect($rows)) implements \Maatwebsite\Excel\Concerns\FromCollection, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["Bulan", "Cost Center", "Qty", "THP Final", "Gaji Pokok", "Bonus", "Lembur", "Sanksi", "Lain", "Askes", "Rawat Inap", "BPJS Kesehatan", "JKK", "JKM", "Perdin", "BPJS Pensiun", "JHT TK", "Pot. Produktifitas", "Sanksi Kesalahan", 'T. Jabatan', 'T. Fungsional', 'T. PPH', 'PPH21'];
                }
                public function columnFormats(): array {
                    $fmt = "#,##0";
                    return ["D"=>$fmt, "E"=>$fmt, "F"=>$fmt, "G"=>$fmt, "H"=>$fmt, "I"=>$fmt, "J"=>$fmt, "K"=>$fmt, "L"=>$fmt, "M"=>$fmt, "N"=>$fmt, "O"=>$fmt, "P"=>$fmt, "Q"=>$fmt, "R"=>$fmt, "S"=>$fmt, "T"=>$fmt, "U"=>$fmt, "V"=>$fmt, "W"=>$fmt];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    // public function public_exportPajakRekonsiliasi($req)
    // {
    //     try {
    //         $t_final_gaji_id = $req->f_id ?? 0;

    //         $karyawan = t_final_gaji_det::with([
    //             "m_kary.m_divisi",
    //             "m_kary.m_branch",
    //             "m_kary.m_subcomp.m_company",
    //             "m_kary.tanggungan",
    //             "t_final_gaji_det_rincian",
    //             "t_final_gaji"
    //         ])
    //         ->where("t_final_gaji_id", $t_final_gaji_id)
    //         ->get();

    //         // Grouping berdasarkan Cabang
    //         $groupedByBranch = $karyawan->groupBy(function ($item) {
    //             return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
    //         });

    //         $rows = [];
    //         foreach ($groupedByBranch as $branchName => $itemsInBranch) {
    //             // Header Cabang
    //             $rows[] = [
    //                 "BULAN" => '', "CABANG" => "CABANG: " . strtoupper($branchName), "NO" => '', "NIP" => '', "NAMA" => '', "STATUS" => '', 
    //                 "THP_FINAL" => '', "GAJI_POKOK" => '', "BONUS" => '', "LEMBUR" => '', "SANKSI" => '', "LAIN" => '', 
    //                 "ASKES" => '', "RAWAT_INAP" => '', "BPJS_KES" => '', "JKK" => '', "JKM" => '', "PERDIN" => '', 
    //                 "BPJS_PENSIUN" => '', "JHT_TK" => '', "POT_PROD" => '', "SANKSI_CETAK" => ''
    //             ];

    //             // Akumulasi Total Cabang (ri ditambahkan untuk akumulasi rawat inap)
    //             $bt = ["thp" => 0, "gp" => 0, "bonus" => 0, "lembur" => 0, "sanksi" => 0, "lain" => 0, "askes" => 0, "ri" => 0, "bkes" => 0, "jkk" => 0, "jkm" => 0, "perdin" => 0, "bp" => 0, "jht" => 0, "prod" => 0, "sc" => 0];

    //             foreach ($itemsInBranch as $row) {
    //                 $rincian = $row->t_final_gaji_det_rincian;
    //                 $periodeGaji = \Carbon\Carbon::parse($row->t_final_gaji->periode_akhir);
    //                 $bulan = $periodeGaji->month;
    //                 $tahun = $periodeGaji->year;
    //                 $karyawanId = $row->m_kary_id;
    //                 $m_company = $row->m_kary?->m_subcomp?->m_company;

    //                 // 1. Gaji Pokok: Name komponen tepat 'gaji_pokok'
    //                 $valGajiPokok = $rincian->where("name", "gaji_pokok")->sum("value");

    //                 // 2. THP Final: Semua factor '+' kecuali bonus, lembur, perdin, dan askes
    //                 $valThpFinal = $rincian->filter(function($i) {
    //                     $name = strtolower($i->name);
    //                     return $i->factor === '+' 
    //                         && !str_contains($name, 'bonus') 
    //                         && !str_contains($name, 'lembur') 
    //                         && !str_contains($name, 'perdin') 
    //                         && !str_contains($name, 'askes');
    //                 })->sum("value");

    //                 // 3. Iuran Perusahaan Kondisional
    //                 $hasBpjsKes = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->count() > 0;
    //                 $hasBpjsTk  = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->count() > 0;
    //                 $hasBpjsPen = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->count() > 0;

    //                 // Hitung Base Upah untuk BPJS
    //                 $komponenBase = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
    //                 $baseUpah = (int) $rincian->whereIn("name", $komponenBase)->sum("value");

    //                 $valBpjsKes = $hasBpjsKes ? round($baseUpah * 0.04) : 0;
    //                 $valJkk     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkk ?? 0.24) / 100) * $baseUpah) : 0;
    //                 $valJkm     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkm ?? 0.3) / 100) * $baseUpah) : 0;
    //                 $valJht     = $hasBpjsTk ? round(((float) ($m_company?->iuran_jht ?? 3.7) / 100) * $baseUpah) : 0;
    //                 $valBpjsPen = $hasBpjsPen ? round(((float) ($m_company?->iuran_jp ?? 2.0) / 100) * $baseUpah) : 0;

    //                 // --- UPDATE RAWAT INAP ---
    //                 // Diambil dari plafond_ranap di m_kary dibagi 12
    //                 $valRawatInap = ($row->m_kary->plafond_ranap ?? 0) / 12;

    //                 // Komponen lainnya
    //                 $valBonus  = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "bonus"))->sum("value");
    //                 $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "lembur"))->sum("value");
    //                 $valSanksi = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "terlambat"))->sum("value");
    //                 $valAbsen  = $rincian->filter(fn($i) => str_contains(strtolower($i->name), "tidak masuk kerja"))->sum("value");
                    
    //                 $valPotProd = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), "produktifitas"))->sum("value");
    //                 $valPotSalah = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), "kesalahan kerja"))->sum("value");

    //                 $valAskes  = t_klaim_askes::where("m_kary_id", $karyawanId)->where("status", "POSTED")->whereMonth("periode_akhir", $bulan)->whereYear("periode_akhir", $tahun)->sum("total_nominal");
    //                 $valPerdin = t_penyelesaian_perdin::join("t_perdin", "t_penyelesaian_perdin.t_perdin_id", "=", "t_perdin.id")
    //                             ->where("t_perdin.m_kary_id", $karyawanId)->where("t_penyelesaian_perdin.status", "APPROVED")->whereMonth("t_perdin.date_to", $bulan)->whereYear("t_perdin.date_to", $tahun)->sum("t_penyelesaian_perdin.total_biaya");

    //                 $dataRow = [
    //                     "BULAN" => $periodeGaji->format("Ym"),
    //                     "CABANG" => $branchName,
    //                     "NO" => $row->m_kary->no_registrasi ?? "-",
    //                     "NIP" => $row->m_kary->nip ?? "-",
    //                     "NAMA" => $row->m_kary->nama_lengkap ?? "-",
    //                     "STATUS" => $row->m_kary->tanggungan?->value ?? "-",
    //                     "THP_FINAL" => $valThpFinal,
    //                     "GAJI_POKOK" => $valGajiPokok,
    //                     "BONUS" => $valBonus,
    //                     "LEMBUR" => $valLembur,
    //                     "SANKSI" => $valSanksi,
    //                     "LAIN" => $valAbsen,
    //                     "ASKES" => $valAskes,
    //                     "RAWAT_INAP" => $valRawatInap,
    //                     "BPJS_KES" => $valBpjsKes,
    //                     "JKK" => $valJkk,
    //                     "JKM" => $valJkm,
    //                     "PERDIN" => $valPerdin,
    //                     "BPJS_PENSIUN" => $valBpjsPen,
    //                     "JHT_TK" => $valJht,
    //                     "POT_PROD" => $valPotProd,
    //                     "SANKSI_CETAK" => $valPotSalah,
    //                 ];

    //                 $rows[] = $dataRow;

    //                 // Akumulasi
    //                 $bt['thp'] += $valThpFinal; $bt['gp'] += $valGajiPokok; $bt['bonus'] += $valBonus; $bt['lembur'] += $valLembur; $bt['sanksi'] += $valSanksi;
    //                 $bt['lain'] += $valAbsen; $bt['askes'] += $valAskes; $bt['ri'] += $valRawatInap; $bt['bkes'] += $valBpjsKes; $bt['jkk'] += $valJkk; $bt['jkm'] += $valJkm;
    //                 $bt['perdin'] += $valPerdin; $bt['bp'] += $valBpjsPen; $bt['jht'] += $valJht; $bt['prod'] += $valPotProd; $bt['sc'] += $valPotSalah;
    //             }

    //             // Row Total Cabang
    //             $rows[] = [
    //                 "BULAN" => '', "CABANG" => "TOTAL " . strtoupper($branchName), "NO" => '', "NIP" => '', "NAMA" => '', "STATUS" => '', 
    //                 "THP_FINAL" => $bt['thp'], "GAJI_POKOK" => $bt['gp'], "BONUS" => $bt['bonus'], "LEMBUR" => $bt['lembur'], "SANKSI" => $bt['sanksi'], "LAIN" => $bt['lain'], 
    //                 "ASKES" => $bt['askes'], "RAWAT_INAP" => $bt['ri'], "BPJS_KES" => $bt['bkes'], "JKK" => $bt['jkk'], "JKM" => $bt['jkm'], "PERDIN" => $bt['perdin'], 
    //                 "BPJS_PENSIUN" => $bt['bp'], "JHT_TK" => $bt['jht'], "POT_PROD" => $bt['prod'], "SANKSI_CETAK" => $bt['sc']
    //             ];
    //             $rows[] = ["BULAN" => '']; // Spacer
    //         }

    //         $fileName = "export-pajak-rekonsiliasi-" . $this->find($t_final_gaji_id)->desc .'-' . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

    //         return \Maatwebsite\Excel\Facades\Excel::download(new class (collect($rows)) implements \Maatwebsite\Excel\Concerns\FromCollection, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithColumnFormatting {
    //             protected $data;
    //             public function __construct($data) { $this->data = $data; }
    //             public function collection() { return $this->data; }
    //             public function headings(): array {
    //                 return ["Bulan", "Cabang", "No", "NIP", "Nama", "Status", "THP Final", "Gaji Pokok", "Bonus", "Lembur", "Sanksi", "Lain", "Askes", "Rawat Inap", "BPJS Kesehatan", "JKK", "JKM", "Perdin", "BPJS Pensiun", "JHT TK", "Potongan Produktifitas", "Sanksi Kesalahan Kerja"];
    //             }
    //             public function columnFormats(): array {
    //                 $fmt = "#,##0";
    //                 return ["G"=>$fmt, "H"=>$fmt, "I"=>$fmt, "J"=>$fmt, "K"=>$fmt, "L"=>$fmt, "M"=>$fmt, "N"=>$fmt, "O"=>$fmt, "P"=>$fmt, "Q"=>$fmt, "R"=>$fmt, "S"=>$fmt, "T"=>$fmt, "U"=>$fmt, "V"=>$fmt];
    //             }
    //         }, $fileName);

    //     } catch (\Exception $e) {
    //         return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
    //     }
    // }

    public function public_exportGaji($req)
    {
        try {
            $f_id_raw = $req->f_id;
            $m_branch_id = $req->m_branch_id;

            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }

            $ids = array_map('trim', array_filter((array) $ids));

            // Pastikan hanya data berstatus POSTED yang diekspor
            $ids = t_final_gaji::whereIn('id', $ids)->where('status', 'POSTED')->pluck('id')->toArray();
            if (empty($ids)) {
                return response()->json(['error' => 'Data final gaji yang dipilih belum diposting (masih berstatus DRAFT) atau tidak ditemukan.'], 422);
            }

            $details = t_final_gaji_det::with([
                'm_kary.m_divisi',
                'm_kary.status_kary',
                'm_kary.m_branch',
                'm_kary.m_posisi',
                't_final_gaji_det_rincian.t_potongan.jenis_potongan',
                't_final_gaji'
            ])
            ->whereIn('t_final_gaji_id', $ids)
            ->when($m_branch_id, function ($query) use ($m_branch_id) {
                return $query->whereHas('m_kary', function ($q) use ($m_branch_id) {
                    $q->where('m_branch_id', $m_branch_id);
                });
            })
            ->get();

            $groupedByBranch = $details->groupBy(function ($item) {
                return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
            });

            $rows = [];

            foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                $rows[] = [
                    'BULAN' => '', 'NO' => '', 'NIK' => '', 'NAMA' => "CABANG: " . strtoupper($branchName),
                    'STATUS' => '', 'DIVISI' => '', 'POSISI' => '',
                    'THP' => '', 'LEMBUR' => '', 'KLAIM_ASKES' => '', 'JAMSOSTEK' => '', 
                    'BPJS_KES' => '', 'BPJS_PENSIUN' => '', 'POT_TERLAMBAT' => '', 
                    'POT_ABSEN' => '', 'POT_PROD' => '', 'SANKSI_KERJA' => '', 
                    'PINJ_KOPERASI' => '', 'PINJ_KANTOR' => '', 'POT_LAINNYA' => '', 'NETTO' => '', 'ANGKA_CSV' => ''
                ];

                $bt = ['thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];
                $no = 1;

                foreach ($itemsInBranch as $item) {
                    $rincian = $item->t_final_gaji_det_rincian;
                    
                    $valAskes = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'askes'))->sum('value');
                    $valThp = $rincian->filter(fn($i) => $i->factor === '+' && !str_contains(strtolower($i->name), 'lembur') && !str_contains(strtolower($i->name), 'askes'))->sum('value');
                    $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'lembur'))->sum('value');

                    $valTerlambat = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'terlambat'))->sum('value');
                    $valAbsen     = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'tidak masuk kerja'))->sum('value');
                    $valProd      = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'produktifitas'))->sum('value');
                    $valSanksi    = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'kesalahan kerja'))->sum('value');
                    $valKoperasi  = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman koperasi'))->sum('value');
                    $valKantor    = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman kantor'))->sum('value');
                    $valJamsostek = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->sum('value');
                    $valBpjsKes   = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->sum('value');
                    $valBpjsPen   = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->sum('value');

                    $totalPotonganGaji = $rincian->where('factor', '-')->sum('value');
                    $valPotLainnya = $totalPotonganGaji - ($valTerlambat + $valAbsen + $valProd + $valSanksi + $valKoperasi + $valKantor + $valJamsostek + $valBpjsKes + $valBpjsPen + $valAskes);

                    $valNettoOriginal = ($valThp + $valLembur) - $totalPotonganGaji;
                    $valAngkaCSV = $valNettoOriginal + $valKoperasi + $valKantor;

                    $rows[] = [
                        'BULAN'         => \Carbon\Carbon::parse($item->t_final_gaji?->periode_akhir)->format('Ym'),
                        'NO'            => $no++,
                        'NIK'           => $item->m_kary?->nip ?? '-',
                        'NAMA'          => $item->m_kary?->nama_lengkap ?? '-',
                        'STATUS'        => $item->m_kary?->status_kary?->value ?? $item->m_kary?->status_kary?->name ?? '-',
                        'DIVISI'        => $item->m_kary?->m_divisi?->name ?? '-',
                        'POSISI'        => $item->m_kary?->m_posisi?->name ?? '-',
                        'THP'           => $valThp,
                        'LEMBUR'        => $valLembur,
                        'KLAIM_ASKES'   => $valAskes,
                        'JAMSOSTEK'     => $valJamsostek,
                        'BPJS_KES'      => $valBpjsKes,
                        'BPJS_PENSIUN'  => $valBpjsPen,
                        'POT_TERLAMBAT' => $valTerlambat,
                        'POT_ABSEN'     => $valAbsen,
                        'POT_PROD'      => $valProd,
                        'SANKSI_KERJA'  => $valSanksi,
                        'PINJ_KOPERASI' => $valKoperasi,
                        'PINJ_KANTOR'   => $valKantor,
                        'POT_LAINNYA'   => max(0, $valPotLainnya),
                        'NETTO'         => $valNettoOriginal,
                        'ANGKA_CSV'     => $valAngkaCSV,
                    ];

                    $bt['thp'] += $valThp; 
                    $bt['lembur'] += $valLembur; 
                    $bt['askes'] += $valAskes;
                    $bt['jamsostek'] += $valJamsostek; 
                    $bt['bpjs'] += $valBpjsKes; 
                    $bt['jp'] += $valBpjsPen;
                    $bt['terlambat'] += $valTerlambat; 
                    $bt['absen'] += $valAbsen; 
                    $bt['prod'] += $valProd; 
                    $bt['sanksi'] += $valSanksi;
                    $bt['koperasi'] += $valKoperasi; 
                    $bt['kantor'] += $valKantor;
                    $bt['lainnya'] += max(0, $valPotLainnya);
                    $bt['netto'] += $valNettoOriginal;
                    $bt['csv'] += $valAngkaCSV;
                }

                $rows[] = [
                    'BULAN' => '', 'NO' => '', 'NIK' => '', 'NAMA' => "SUB-TOTAL CABANG " . strtoupper($branchName),
                    'STATUS' => '', 'DIVISI' => '', 'POSISI' => count($itemsInBranch) . " Karyawan",
                    'THP' => $bt['thp'], 'LEMBUR' => $bt['lembur'], 'KLAIM_ASKES' => $bt['askes'], 
                    'JAMSOSTEK' => $bt['jamsostek'], 'BPJS_KES' => $bt['bpjs'], 'BPJS_PENSIUN' => $bt['jp'], 
                    'POT_TERLAMBAT' => $bt['terlambat'], 'POT_ABSEN' => $bt['absen'], 
                    'POT_PROD' => $bt['prod'], 'SANKSI_KERJA' => $bt['sanksi'],
                    'PINJ_KOPERASI' => $bt['koperasi'], 'PINJ_KANTOR' => $bt['kantor'], 
                    'POT_LAINNYA' => $bt['lainnya'], 'NETTO' => $bt['netto'], 'ANGKA_CSV' => $bt['csv']
                ];
                $rows[] = ['BULAN' => ''];
            }

            $firstId = reset($ids); 
            $fileDesc = count($ids) > 1 ? "MULTIPLE" : ($this->find($firstId)->desc ?? "EXPORT");
            $fileName = "export-gaji-karyawan-" . $fileDesc . '-' . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class(collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ['Bulan', 'No', 'NIK', 'Nama Karyawan', 'Status', 'Divisi', 'Posisi', 'THP Final', 'Lembur', 'Pot. Askes', 'Jamsostek', 'BPJS Kesehatan', 'BPJS Pensiun', 'Pot. Terlambat', 'Pot. Absen', 'Pot. Produktifitas', 'Sanksi Kesalahan', 'Pinj. Koperasi', 'Pinj. Kantor', 'Pot. Lainnya', 'Netto', 'Angka CSV'];
                }
                public function columnFormats(): array {
                    return [
                        'H' => '#,##0', 'I' => '#,##0', 'J' => '#,##0', 'K' => '#,##0', 'L' => '#,##0', 
                        'M' => '#,##0', 'N' => '#,##0', 'O' => '#,##0', 'P' => '#,##0', 'Q' => '#,##0', 
                        'R' => '#,##0', 'S' => '#,##0', 'T' => '#,##0', 'U' => '#,##0', 'V' => '#,##0'
                    ];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function public_exportGajiCC($req)
    {
        try {
            $f_id_raw = $req->f_id;
            $m_branch_id = $req->m_branch_id;

            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }

            $ids = array_map('trim', array_filter((array) $ids));

            // Pastikan hanya data berstatus POSTED yang diekspor (cegah data DRAFT)
            $ids = t_final_gaji::whereIn('id', $ids)->where('status', 'POSTED')->pluck('id')->toArray();
            if (empty($ids)) {
                return response()->json(['error' => 'Data final gaji yang dipilih belum diposting (masih berstatus DRAFT) atau tidak ditemukan.'], 422);
            }

            $details = t_final_gaji_det::with([
                'm_kary.m_divisi',
                'm_kary.status_kary',
                'm_kary.m_branch',
                'm_kary.m_subcomp.m_company',
                't_final_gaji_det_rincian.t_potongan.jenis_potongan',
                't_final_gaji'
            ])
            ->whereIn('t_final_gaji_id', $ids)
            ->when($m_branch_id, function ($query) use ($m_branch_id) {
                return $query->whereHas('m_kary', function ($q) use ($m_branch_id) {
                    $q->where('m_branch_id', $m_branch_id);
                });
            })
            ->get();

            // Semua detail karyawan dalam final gaji diikutsertakan
            $filteredDetails = $details;

            $groupedByBranch = $filteredDetails->groupBy(function ($item) {
                return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
            });

            $rows = [];

            foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                $bt = ['qty' => 0, 'thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];

                $rows[] = [
                    'BULAN' => '', 'LABEL' => "CABANG: " . strtoupper($branchName), 'QTY' => '', 
                    'THP' => '', 'LEMBUR' => '', 'KLAIM_ASKES' => '', 'JAMSOSTEK' => '', 
                    'BPJS_KES' => '', 'BPJS_PENSIUN' => '', 'POT_TERLAMBAT' => '', 
                    'POT_ABSEN' => '', 'POT_PROD' => '', 'SANKSI_KERJA' => '', 
                    'PINJ_KOPERASI' => '', 'PINJ_KANTOR' => '', 'POT_LAINNYA' => '', 'NETTO' => '', 'ANGKA_CSV' => ''
                ];

                $groupedByStatus = $itemsInBranch->groupBy(function ($item) {
                    return $item->m_kary?->status_kary?->value ?? $item->m_kary?->status_kary?->name ?? 'TETAP';
                });

                foreach ($groupedByStatus as $statusName => $itemsByStatus) {
                    $rows[] = [
                        'BULAN' => '', 'LABEL' => "   STATUS: " . strtoupper($statusName), 'QTY' => '', 
                        'THP' => '', 'LEMBUR' => '', 'KLAIM_ASKES' => '', 'JAMSOSTEK' => '', 
                        'BPJS_KES' => '', 'BPJS_PENSIUN' => '', 'POT_TERLAMBAT' => '', 
                        'POT_ABSEN' => '', 'POT_PROD' => '', 'SANKSI_KERJA' => '', 
                        'PINJ_KOPERASI' => '', 'PINJ_KANTOR' => '', 'POT_LAINNYA' => '', 'NETTO' => '', 'ANGKA_CSV' => ''
                    ];

                    $st = ['qty' => 0, 'thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];

                    $groupedByCC = $itemsByStatus->groupBy(function ($item) {
                        if (!$item->m_kary) return 'DATA TIDAK DITEMUKAN';
                        $divisiId = $item->m_kary->m_divisi_id ?? $item->m_kary_divisi_id ?? 0;
                        $posisiId = $item->m_kary->m_posisi_id ?? 0;
                        $level = m_level_posisi::whereHas('m_level_posisi_d', function($q) use ($posisiId){
                            $q->where('m_posisi_id', $posisiId);
                        })->first();
                        $cc = m_cost_center::whereHas('m_cost_center_d', function($q) use ($divisiId, $level){
                            $q->where('m_divisi_id', $divisiId)->where('m_level_posisi_id', $level?->id ?? 0);
                        })->first();
                        return $cc ? $cc->cost_name : 'TANPA COST CENTER';
                    });

                    foreach ($groupedByCC as $ccName => $itemsInCC) {
                        $ccAccum = ['thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];

                        foreach ($itemsInCC as $item) {
                            $rincian = $item->t_final_gaji_det_rincian;
                            
                            $valAskes = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'askes'))->sum('value');
                            $valThp = $rincian->filter(fn($i) => $i->factor === '+' && !str_contains(strtolower($i->name), 'lembur') && !str_contains(strtolower($i->name), 'askes'))->sum('value');
                            $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'lembur'))->sum('value');

                            $valTerlambat = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'terlambat'))->sum('value');
                            $valAbsen     = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'tidak masuk kerja'))->sum('value');
                            $valProd      = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'produktifitas'))->sum('value');
                            $valSanksi    = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'kesalahan kerja'))->sum('value');
                            $valKoperasi  = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman koperasi'))->sum('value');
                            $valKantor    = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman kantor'))->sum('value');
                            $valJamsostek = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->sum('value');
                            $valBpjsKes   = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->sum('value');
                            $valBpjsPen   = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->sum('value');

                            $totalPotonganGaji = $rincian->where('factor', '-')->sum('value');
                            $valPotLainnya = $totalPotonganGaji - ($valTerlambat + $valAbsen + $valProd + $valSanksi + $valKoperasi + $valKantor + $valJamsostek + $valBpjsKes + $valBpjsPen + $valAskes);

                            // --- LOGIKA PERBAIKAN ---
                            // Netto = Original Netto (sudah dikurangi semua potongan)
                            $valNettoOriginal = ($valThp + $valLembur) - $totalPotonganGaji;
                            
                            // Angka CSV = Netto yang sudah ditambah kembali dengan pinjaman
                            $valAngkaCSV = $valNettoOriginal + $valKoperasi + $valKantor;

                            $ccAccum['thp'] += $valThp; 
                            $ccAccum['lembur'] += $valLembur; 
                            $ccAccum['askes'] += $valAskes;
                            $ccAccum['jamsostek'] += $valJamsostek; 
                            $ccAccum['bpjs'] += $valBpjsKes; 
                            $ccAccum['jp'] += $valBpjsPen;
                            $ccAccum['terlambat'] += $valTerlambat; 
                            $ccAccum['absen'] += $valAbsen; 
                            $ccAccum['prod'] += $valProd; 
                            $ccAccum['sanksi'] += $valSanksi;
                            $ccAccum['koperasi'] += $valKoperasi; 
                            $ccAccum['kantor'] += $valKantor;
                            $ccAccum['lainnya'] += max(0, $valPotLainnya);
                            $ccAccum['netto'] += $valNettoOriginal;
                            $ccAccum['csv'] += $valAngkaCSV;
                        }

                        $rows[] = [
                            'BULAN'         => \Carbon\Carbon::parse($itemsInCC->first()->t_final_gaji->periode_akhir)->format('Ym'),
                            'LABEL'         => "      ".$ccName,
                            'QTY'           => $itemsInCC->count(),
                            'THP'           => $ccAccum['thp'],
                            'LEMBUR'        => $ccAccum['lembur'],
                            'KLAIM_ASKES'   => $ccAccum['askes'],
                            'JAMSOSTEK'     => $ccAccum['jamsostek'],
                            'BPJS_KES'      => $ccAccum['bpjs'],
                            'BPJS_PENSIUN'  => $ccAccum['jp'],
                            'POT_TERLAMBAT' => $ccAccum['terlambat'],
                            'POT_ABSEN'     => $ccAccum['absen'],
                            'POT_PROD'      => $ccAccum['prod'],
                            'SANKSI_KERJA'  => $ccAccum['sanksi'],
                            'PINJ_KOPERASI' => $ccAccum['koperasi'],
                            'PINJ_KANTOR'   => $ccAccum['kantor'],
                            'POT_LAINNYA'   => $ccAccum['lainnya'],
                            'NETTO'         => $ccAccum['netto'],
                            'ANGKA_CSV'     => $ccAccum['csv'],
                        ];

                        foreach($ccAccum as $key => $val) { $st[$key] += $val; }
                        $st['qty'] += $itemsInCC->count();
                    }

                    $rows[] = [
                        'BULAN' => '', 'LABEL' => "   SUB-TOTAL " . strtoupper($statusName), 'QTY' => $st['qty'], 
                        'THP' => $st['thp'], 'LEMBUR' => $st['lembur'], 'KLAIM_ASKES' => $st['askes'], 
                        'JAMSOSTEK' => $st['jamsostek'], 'BPJS_KES' => $st['bpjs'], 'BPJS_PENSIUN' => $st['jp'], 
                        'POT_TERLAMBAT' => $st['terlambat'], 'POT_ABSEN' => $st['absen'], 
                        'POT_PROD' => $st['prod'], 'SANKSI_KERJA' => $st['sanksi'],
                        'PINJ_KOPERASI' => $st['koperasi'], 'PINJ_KANTOR' => $st['kantor'], 
                        'POT_LAINNYA' => $st['lainnya'], 'NETTO' => $st['netto'], 'ANGKA_CSV' => $st['csv']
                    ];

                    foreach($st as $key => $val) { $bt[$key] += $val; }
                }

                $rows[] = [
                    'BULAN' => '', 'LABEL' => "TOTAL CABANG " . strtoupper($branchName), 'QTY' => $bt['qty'], 
                    'THP' => $bt['thp'], 'LEMBUR' => $bt['lembur'], 'KLAIM_ASKES' => $bt['askes'], 
                    'JAMSOSTEK' => $bt['jamsostek'], 'BPJS_KES' => $bt['bpjs'], 'BPJS_PENSIUN' => $bt['jp'], 
                    'POT_TERLAMBAT' => $bt['terlambat'], 'POT_ABSEN' => $bt['absen'], 
                    'POT_PROD' => $bt['prod'], 'SANKSI_KERJA' => $bt['sanksi'],
                    'PINJ_KOPERASI' => $bt['koperasi'], 'PINJ_KANTOR' => $bt['kantor'], 
                    'POT_LAINNYA' => $bt['lainnya'], 'NETTO' => $bt['netto'], 'ANGKA_CSV' => $bt['csv']
                ];
                
                $rows[] = ['BULAN' => '']; 
            }

            $firstId = reset($ids); 
            $fileDesc = count($ids) > 1 ? "MULTIPLE" : ($this->find($firstId)->desc ?? "EXPORT");
            $fileName = "export-gaji-cc-" . $fileDesc . '-' . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class(collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ['Bulan', 'Cost Center', 'Jumlah Karyawan', 'THP Final', 'Lembur', 'Pot. Askes', 'Jamsostek', 'BPJS Kesehatan', 'BPJS Pensiun', 'Pot. Terlambat', 'Pot. Absen', 'Pot. Produktifitas', 'Sanksi Kesalahan', 'Pinj. Koperasi', 'Pinj. Kantor', 'Pot. Lainnya', 'Netto', 'Angka CSV'];
                }
                public function columnFormats(): array {
                    return [
                        'D' => '#,##0', 'E' => '#,##0', 'F' => '#,##0', 'G' => '#,##0', 'H' => '#,##0', 
                        'I' => '#,##0', 'J' => '#,##0', 'K' => '#,##0', 'L' => '#,##0', 'M' => '#,##0', 
                        'N' => '#,##0', 'O' => '#,##0', 'P' => '#,##0', 'Q' => '#,##0', 'R' => '#,##0'
                    ];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }
    public function public_exportGajiHtml($req)
    {
        try {
            $f_id_raw = $req->f_id;
            $m_branch_id = $req->m_branch_id;
            $tipe_template = $req->tipe_template ?? 'Cost Center';

            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }

            $ids = array_map('trim', array_filter((array) $ids));

            $finalGajis = t_final_gaji::whereIn('id', $ids)->where('status', 'POSTED')->get();
            if ($finalGajis->isEmpty()) {
                return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Data final gaji yang dipilih belum diposting (masih berstatus DRAFT) atau tidak ditemukan.</div>', 422)->header('Content-Type', 'text/html');
            }
            $postedIds = $finalGajis->pluck('id')->toArray();

            $periodeDesc = $finalGajis->pluck('desc')->filter()->join(', ');
            if (empty($periodeDesc)) {
                $periodeDesc = $finalGajis->map(function($f) {
                    return ($f->periode_awal ? date('d/m/Y', strtotime($f->periode_awal)) : '') . ' - ' . ($f->periode_akhir ? date('d/m/Y', strtotime($f->periode_akhir)) : '');
                })->filter()->join(', ');
            }

            $branchNameSelected = 'Semua Cabang';
            if ($m_branch_id) {
                $branchObj = \DB::table('m_branch')->where('id', $m_branch_id)->first();
                if ($branchObj) {
                    $branchNameSelected = $branchObj->name;
                }
            }

            $details = t_final_gaji_det::with([
                'm_kary.m_divisi',
                'm_kary.status_kary',
                'm_kary.m_branch',
                'm_kary.m_posisi',
                't_final_gaji_det_rincian.t_potongan.jenis_potongan',
                't_final_gaji'
            ])
            ->whereIn('t_final_gaji_id', $postedIds)
            ->when($m_branch_id, function ($query) use ($m_branch_id) {
                return $query->whereHas('m_kary', function ($q) use ($m_branch_id) {
                    $q->where('m_branch_id', $m_branch_id);
                });
            })
            ->get();

            if ($details->isEmpty()) {
                return response('<div style="padding:15px; background:#fef3c7; color:#92400e; border-radius:6px; font-weight:bold;">Tidak ada detail transaksi gaji yang ditemukan untuk periode dan cabang yang dipilih.</div>', 200)->header('Content-Type', 'text/html');
            }

            $fnNum = function($num) {
                return $num ? number_format($num, 0, ',', '.') : '-';
            };

            $html = '<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #333; margin: 10px 0;">';
            $html .= '<div style="text-align: center; margin-bottom: 20px;">';
            $html .= '<h2 style="margin: 0 0 5px 0; font-size: 16px; font-weight: bold; text-transform: uppercase;">PT TEMPRINA MEDIA GRAFIKA</h2>';
            $html .= '<h3 style="margin: 0 0 5px 0; font-size: 14px; font-weight: bold; text-transform: uppercase;">LAPORAN FINAL GAJI (' . htmlspecialchars(strtoupper($tipe_template)) . ')</h3>';
            $html .= '<p style="margin: 0; font-size: 12px; color: #555;">';
            $html .= '<strong>Periode:</strong> ' . htmlspecialchars($periodeDesc) . ' &nbsp;|&nbsp; ';
            $html .= '<strong>Cabang:</strong> ' . htmlspecialchars($branchNameSelected);
            $html .= '</p></div>';

            if ($tipe_template === 'Detail Karyawan') {
                $groupedByBranch = $details->groupBy(function ($item) {
                    return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
                });
                $grandTotal = ['thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];

                $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 10px;">';
                $html .= '<thead><tr style="background-color: #2b3a4a; color: #ffffff;">';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">No</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">NIK</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: left;">Nama Karyawan</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">Status</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: left;">Divisi</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: left;">Posisi</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">THP Final</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Lembur</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Askes</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Jamsostek</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">BPJS Kes</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">BPJS Pen</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Tlbt</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Absen</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Prod</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Sanksi</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pinj. Kop</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pinj. Ktr</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Lain</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right; background-color: #1e293b;">Netto</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right; background-color: #1e293b;">Angka CSV</th>';
                $html .= '</tr></thead><tbody>';

                foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                    $html .= '<tr style="background-color: #e2e8f0; font-weight: bold;">';
                    $html .= '<td colspan="21" style="border: 1px solid #ccc; padding: 6px 8px; color: #1e293b;">CABANG: ' . htmlspecialchars(strtoupper($branchName)) . '</td>';
                    $html .= '</tr>';

                    $bt = ['thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];
                    $no = 1;

                    foreach ($itemsInBranch as $item) {
                        $rincian = $item->t_final_gaji_det_rincian;
                        $valAskes = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'askes'))->sum('value');
                        $valThp = $rincian->filter(fn($i) => $i->factor === '+' && !str_contains(strtolower($i->name), 'lembur') && !str_contains(strtolower($i->name), 'askes'))->sum('value');
                        $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'lembur'))->sum('value');
                        $valTerlambat = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'terlambat'))->sum('value');
                        $valAbsen = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'tidak masuk kerja'))->sum('value');
                        $valProd = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'produktifitas'))->sum('value');
                        $valSanksi = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'kesalahan kerja'))->sum('value');
                        $valKoperasi = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman koperasi'))->sum('value');
                        $valKantor = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman kantor'))->sum('value');
                        $valJamsostek = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->sum('value');
                        $valBpjsKes = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->sum('value');
                        $valBpjsPen = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->sum('value');
                        $totalPotonganGaji = $rincian->where('factor', '-')->sum('value');
                        $valPotLainnya = $totalPotonganGaji - ($valTerlambat + $valAbsen + $valProd + $valSanksi + $valKoperasi + $valKantor + $valJamsostek + $valBpjsKes + $valBpjsPen + $valAskes);
                        $valNettoOriginal = ($valThp + $valLembur) - $totalPotonganGaji;
                        $valAngkaCSV = $valNettoOriginal + $valKoperasi + $valKantor;

                        $bt['thp'] += $valThp; $bt['lembur'] += $valLembur; $bt['askes'] += $valAskes;
                        $bt['jamsostek'] += $valJamsostek; $bt['bpjs'] += $valBpjsKes; $bt['jp'] += $valBpjsPen;
                        $bt['terlambat'] += $valTerlambat; $bt['absen'] += $valAbsen; $bt['prod'] += $valProd;
                        $bt['sanksi'] += $valSanksi; $bt['koperasi'] += $valKoperasi; $bt['kantor'] += $valKantor;
                        $bt['lainnya'] += max(0, $valPotLainnya); $bt['netto'] += $valNettoOriginal; $bt['csv'] += $valAngkaCSV;

                        $bgRow = ($no % 2 === 0) ? '#f8fafc' : '#ffffff';
                        $html .= '<tr style="background-color: ' . $bgRow . ';">';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: center;">' . ($no++) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: center;">' . htmlspecialchars($item->m_kary?->nip ?? '-') . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px;">' . htmlspecialchars($item->m_kary?->nama_lengkap ?? '-') . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: center;">' . htmlspecialchars($item->m_kary?->status_kary?->value ?? $item->m_kary?->status_kary?->name ?? '-') . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px;">' . htmlspecialchars($item->m_kary?->m_divisi?->name ?? '-') . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px;">' . htmlspecialchars($item->m_kary?->m_posisi?->name ?? '-') . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valThp) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valLembur) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valAskes) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valJamsostek) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valBpjsKes) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valBpjsPen) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valTerlambat) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valAbsen) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valProd) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valSanksi) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valKoperasi) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($valKantor) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum(max(0, $valPotLainnya)) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right; font-weight: bold; background-color: #f1f5f9;">' . $fnNum($valNettoOriginal) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right; font-weight: bold; background-color: #f1f5f9;">' . $fnNum($valAngkaCSV) . '</td>';
                        $html .= '</tr>';
                    }

                    $html .= '<tr style="background-color: #fef08a; font-weight: bold;">';
                    $html .= '<td colspan="6" style="border: 1px solid #ccc; padding: 6px 8px; text-align: right;">SUB-TOTAL CABANG ' . htmlspecialchars(strtoupper($branchName)) . ':</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['thp']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['lembur']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['askes']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['jamsostek']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['bpjs']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['jp']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['terlambat']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['absen']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['prod']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['sanksi']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['koperasi']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['kantor']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['lainnya']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['netto']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['csv']) . '</td>';
                    $html .= '</tr>';

                    foreach ($bt as $k => $v) { $grandTotal[$k] += $v; }
                }

                $html .= '</tbody><tfoot>';
                $html .= '<tr style="background-color: #1e293b; color: #ffffff; font-weight: bold;">';
                $html .= '<td colspan="6" style="border: 1px solid #1e293b; padding: 8px; text-align: right;">GRAND TOTAL:</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['thp']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['lembur']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['askes']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['jamsostek']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['bpjs']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['jp']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['terlambat']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['absen']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['prod']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['sanksi']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['koperasi']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['kantor']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['lainnya']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['netto']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['csv']) . '</td>';
                $html .= '</tr></tfoot></table>';

            } else {
                $groupedByBranch = $details->groupBy(function ($item) {
                    return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
                });
                $grandTotal = ['qty' => 0, 'thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];

                $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 10px;">';
                $html .= '<thead><tr style="background-color: #2b3a4a; color: #ffffff;">';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">Bulan</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: left;">Cost Center</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">Jml Karyawan</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">THP Final</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Lembur</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Askes</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Jamsostek</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">BPJS Kes</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">BPJS Pen</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Tlbt</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Absen</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Prod</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Sanksi</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pinj. Kop</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pinj. Ktr</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">Pot. Lain</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right; background-color: #1e293b;">Netto</th>';
                $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: right; background-color: #1e293b;">Angka CSV</th>';
                $html .= '</tr></thead><tbody>';

                foreach ($groupedByBranch as $branchName => $itemsInBranch) {
                    $html .= '<tr style="background-color: #e2e8f0; font-weight: bold;">';
                    $html .= '<td colspan="18" style="border: 1px solid #ccc; padding: 6px 8px; color: #1e293b;">CABANG: ' . htmlspecialchars(strtoupper($branchName)) . '</td>';
                    $html .= '</tr>';

                    $bt = ['qty' => 0, 'thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];
                    $groupedByStatus = $itemsInBranch->groupBy(function ($item) {
                        return $item->m_kary?->status_kary?->value ?? $item->m_kary?->status_kary?->name ?? 'TETAP';
                    });

                    foreach ($groupedByStatus as $statusName => $itemsByStatus) {
                        $html .= '<tr style="background-color: #f1f5f9; font-weight: bold; font-style: italic;">';
                        $html .= '<td colspan="18" style="border: 1px solid #ccc; padding: 5px 12px; color: #475569;">STATUS: ' . htmlspecialchars(strtoupper($statusName)) . '</td>';
                        $html .= '</tr>';

                        $st = ['qty' => 0, 'thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];
                        $groupedByCC = $itemsByStatus->groupBy(function ($item) {
                            if (!$item->m_kary) return 'DATA TIDAK DITEMUKAN';
                            $divisiId = $item->m_kary->m_divisi_id ?? $item->m_kary_divisi_id ?? 0;
                            $posisiId = $item->m_kary->m_posisi_id ?? 0;
                            $level = m_level_posisi::whereHas('m_level_posisi_d', function($q) use ($posisiId){
                                $q->where('m_posisi_id', $posisiId);
                            })->first();
                            $cc = m_cost_center::whereHas('m_cost_center_d', function($q) use ($divisiId, $level){
                                $q->where('m_divisi_id', $divisiId)->where('m_level_posisi_id', $level?->id ?? 0);
                            })->first();
                            return $cc ? $cc->cost_name : 'TANPA COST CENTER';
                        });

                        foreach ($groupedByCC as $ccName => $itemsInCC) {
                            $ccAccum = ['thp' => 0, 'lembur' => 0, 'askes' => 0, 'jamsostek' => 0, 'bpjs' => 0, 'jp' => 0, 'terlambat' => 0, 'absen' => 0, 'prod' => 0, 'sanksi' => 0, 'koperasi' => 0, 'kantor' => 0, 'lainnya' => 0, 'netto' => 0, 'csv' => 0];
                            foreach ($itemsInCC as $item) {
                                $rincian = $item->t_final_gaji_det_rincian;
                                $valAskes = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'askes'))->sum('value');
                                $valThp = $rincian->filter(fn($i) => $i->factor === '+' && !str_contains(strtolower($i->name), 'lembur') && !str_contains(strtolower($i->name), 'askes'))->sum('value');
                                $valLembur = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'lembur'))->sum('value');
                                $valTerlambat = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'terlambat'))->sum('value');
                                $valAbsen = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'tidak masuk kerja'))->sum('value');
                                $valProd = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'produktifitas'))->sum('value');
                                $valSanksi = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'kesalahan kerja'))->sum('value');
                                $valKoperasi = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman koperasi'))->sum('value');
                                $valKantor = $rincian->filter(fn($i) => $i->t_potongan?->jenis_potongan && str_contains(strtolower($i->t_potongan->jenis_potongan->value), 'pinjaman kantor'))->sum('value');
                                $valJamsostek = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->sum('value');
                                $valBpjsKes = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->sum('value');
                                $valBpjsPen = $rincian->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->sum('value');
                                $totalPotonganGaji = $rincian->where('factor', '-')->sum('value');
                                $valPotLainnya = $totalPotonganGaji - ($valTerlambat + $valAbsen + $valProd + $valSanksi + $valKoperasi + $valKantor + $valJamsostek + $valBpjsKes + $valBpjsPen + $valAskes);
                                $valNettoOriginal = ($valThp + $valLembur) - $totalPotonganGaji;
                                $valAngkaCSV = $valNettoOriginal + $valKoperasi + $valKantor;

                                $ccAccum['thp'] += $valThp; $ccAccum['lembur'] += $valLembur; $ccAccum['askes'] += $valAskes;
                                $ccAccum['jamsostek'] += $valJamsostek; $ccAccum['bpjs'] += $valBpjsKes; $ccAccum['jp'] += $valBpjsPen;
                                $ccAccum['terlambat'] += $valTerlambat; $ccAccum['absen'] += $valAbsen; $ccAccum['prod'] += $valProd;
                                $ccAccum['sanksi'] += $valSanksi; $ccAccum['koperasi'] += $valKoperasi; $ccAccum['kantor'] += $valKantor;
                                $ccAccum['lainnya'] += max(0, $valPotLainnya); $ccAccum['netto'] += $valNettoOriginal; $ccAccum['csv'] += $valAngkaCSV;
                            }

                            $bulanStr = \Carbon\Carbon::parse($itemsInCC->first()->t_final_gaji->periode_akhir)->format('Ym');
                            $html .= '<tr style="background-color: #ffffff;">';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: center;">' . $bulanStr . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px;">' . htmlspecialchars($ccName) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: center;">' . $itemsInCC->count() . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['thp']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['lembur']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['askes']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['jamsostek']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['bpjs']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['jp']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['terlambat']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['absen']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['prod']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['sanksi']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['koperasi']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['kantor']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right;">' . $fnNum($ccAccum['lainnya']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right; font-weight: bold; background-color: #f1f5f9;">' . $fnNum($ccAccum['netto']) . '</td>';
                            $html .= '<td style="border: 1px solid #ccc; padding: 4px; text-align: right; font-weight: bold; background-color: #f1f5f9;">' . $fnNum($ccAccum['csv']) . '</td>';
                            $html .= '</tr>';

                            foreach($ccAccum as $key => $val) { $st[$key] += $val; }
                            $st['qty'] += $itemsInCC->count();
                        }

                        $html .= '<tr style="background-color: #e0f2fe; font-weight: bold;">';
                        $html .= '<td colspan="2" style="border: 1px solid #ccc; padding: 5px 8px; text-align: right;">SUB-TOTAL ' . htmlspecialchars(strtoupper($statusName)) . ':</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: center;">' . $st['qty'] . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['thp']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['lembur']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['askes']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['jamsostek']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['bpjs']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['jp']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['terlambat']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['absen']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['prod']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['sanksi']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['koperasi']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['kantor']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['lainnya']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['netto']) . '</td>';
                        $html .= '<td style="border: 1px solid #ccc; padding: 5px 4px; text-align: right;">' . $fnNum($st['csv']) . '</td>';
                        $html .= '</tr>';

                        foreach($st as $key => $val) { $bt[$key] += $val; }
                    }

                    $html .= '<tr style="background-color: #fef08a; font-weight: bold;">';
                    $html .= '<td colspan="2" style="border: 1px solid #ccc; padding: 6px 8px; text-align: right;">TOTAL CABANG ' . htmlspecialchars(strtoupper($branchName)) . ':</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: center;">' . $bt['qty'] . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['thp']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['lembur']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['askes']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['jamsostek']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['bpjs']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['jp']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['terlambat']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['absen']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['prod']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['sanksi']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['koperasi']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['kantor']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['lainnya']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['netto']) . '</td>';
                    $html .= '<td style="border: 1px solid #ccc; padding: 6px 4px; text-align: right;">' . $fnNum($bt['csv']) . '</td>';
                    $html .= '</tr>';

                    foreach ($bt as $k => $v) { $grandTotal[$k] += $v; }
                }

                $html .= '</tbody><tfoot>';
                $html .= '<tr style="background-color: #1e293b; color: #ffffff; font-weight: bold;">';
                $html .= '<td colspan="2" style="border: 1px solid #1e293b; padding: 8px; text-align: right;">GRAND TOTAL:</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: center;">' . $grandTotal['qty'] . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['thp']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['lembur']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['askes']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['jamsostek']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['bpjs']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['jp']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['terlambat']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['absen']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['prod']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['sanksi']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['koperasi']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['kantor']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['lainnya']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['netto']) . '</td>';
                $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: right;">' . $fnNum($grandTotal['csv']) . '</td>';
                $html .= '</tr></tfoot></table>';
            }

            $html .= '</div>';
            return response($html, 200)->header('Content-Type', 'text/html');

        } catch (\Exception $e) {
            return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Error: ' . htmlspecialchars($e->getMessage()) . ' (Line: ' . $e->getLine() . ')</div>', 500)->header('Content-Type', 'text/html');
        }
    }


    private function parseFinalGajiIds($f_id_raw): array
    {
        if (is_string($f_id_raw)) {
            $decoded = json_decode($f_id_raw, true);
            $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
        } else {
            $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
        }

        return array_values(array_map('trim', array_filter((array) $ids, fn($v) => $v !== null && trim((string) $v) !== '')));
    }

    private function getBpjsMeta(array $ids, $branch_id): array
    {
        $finalGajis = !empty($ids) ? t_final_gaji::whereIn('id', $ids)->get() : collect();
        $periodeDesc = $finalGajis->pluck('desc')->filter()->join(', ');
        if (empty($periodeDesc) && $finalGajis->isNotEmpty()) {
            $periodeDesc = $finalGajis->map(function ($f) {
                $awal = $f->periode_awal ? date('d/m/Y', strtotime($f->periode_awal)) : '';
                $akhir = $f->periode_akhir ? date('d/m/Y', strtotime($f->periode_akhir)) : '';
                return trim($awal . ' - ' . $akhir, ' -');
            })->filter()->join(', ');
        }

        $branchName = 'Semua Cabang';
        if ($branch_id) {
            $branchObj = \DB::table('m_branch')->where('id', $branch_id)->first();
            if ($branchObj) {
                $branchName = $branchObj->name;
            }
        }

        $firstId = reset($ids);
        $fileDesc = count($ids) > 1 ? "MULTIPLE-PERIODE" : ($this->find($firstId)?->desc ?? "EXPORT");

        return [
            'periodeDesc' => $periodeDesc ?: '-',
            'branchName' => $branchName,
            'fileDesc' => $fileDesc,
        ];
    }

    private function resolveBpjsCostCenter($item): string
    {
        $divisiName = $item->m_kary?->m_divisi?->name ?? 0;
        $posisiId = $item->m_kary?->m_posisi_id ?? 0;
        $level = m_level_posisi::whereHas("m_level_posisi_d", fn($q) => $q->where("m_posisi_id", $posisiId))->first();
        $cc = m_cost_center::whereHas("m_cost_center_d", fn($q) => $q->where("m_divisi_id", $divisiName)->where("m_level_posisi_id", $level?->id ?? 0))->first();
        return $cc ? $cc->cost_name : "TANPA COST CENTER";
    }

    private function renderBpjsHtmlTable(string $title, array $meta, array $headings, array $aligns, array $htmlRows, array $grandTotalCells, int $grandColspan): string
    {
        $fnNum = fn($num) => $num ? number_format((float) $num, 0, ',', '.') : '-';

        $html = '<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #333; margin: 10px 0;">';
        $html .= '<div style="text-align: center; margin-bottom: 20px;">';
        $html .= '<h2 style="margin: 0 0 5px 0; font-size: 16px; font-weight: bold; text-transform: uppercase;">PT TEMPRINA MEDIA GRAFIKA</h2>';
        $html .= '<h3 style="margin: 0 0 5px 0; font-size: 14px; font-weight: bold; text-transform: uppercase;">' . htmlspecialchars(strtoupper($title)) . '</h3>';
        $html .= '<p style="margin: 0; font-size: 12px; color: #555;">';
        $html .= '<strong>Periode:</strong> ' . htmlspecialchars($meta['periodeDesc']) . ' &nbsp;|&nbsp; ';
        $html .= '<strong>Cabang:</strong> ' . htmlspecialchars($meta['branchName']);
        $html .= '</p></div>';

        $colCount = count($headings);
        $html .= '<table style="width: 100%; border-collapse: collapse; font-size: 10px;">';
        $html .= '<thead><tr style="background-color: #2b3a4a; color: #ffffff;">';
        foreach ($headings as $idx => $heading) {
            $align = $aligns[$idx] ?? 'left';
            $html .= '<th style="border: 1px solid #ccc; padding: 6px 4px; text-align: ' . $align . ';">' . htmlspecialchars($heading) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        $rowStripe = 0;
        foreach ($htmlRows as $row) {
            $type = $row['type'] ?? 'data';
            $cells = $row['cells'] ?? [];

            if ($type === 'branch') {
                $html .= '<tr style="background-color: #e2e8f0; font-weight: bold;">';
                $html .= '<td colspan="' . $colCount . '" style="border: 1px solid #ccc; padding: 6px 8px; color: #1e293b;">' . htmlspecialchars($cells[0] ?? '') . '</td>';
                $html .= '</tr>';
                $rowStripe = 0;
                continue;
            }

            if ($type === 'status') {
                $html .= '<tr style="background-color: #f1f5f9; font-weight: bold; font-style: italic;">';
                $html .= '<td colspan="' . $colCount . '" style="border: 1px solid #ccc; padding: 5px 12px; color: #475569;">' . htmlspecialchars($cells[0] ?? '') . '</td>';
                $html .= '</tr>';
                $rowStripe = 0;
                continue;
            }

            if ($type === 'subtotal') {
                $html .= '<tr style="background-color: #e0f2fe; font-weight: bold;">';
            } elseif ($type === 'total') {
                $html .= '<tr style="background-color: #fef08a; font-weight: bold;">';
            } else {
                $rowStripe++;
                $bgRow = ($rowStripe % 2 === 0) ? '#f8fafc' : '#ffffff';
                $html .= '<tr style="background-color: ' . $bgRow . ';">';
            }

            foreach ($cells as $idx => $val) {
                $align = $aligns[$idx] ?? 'left';
                $isNumCell = is_numeric($val) && $idx > 0 && ($align === 'right');
                $display = $isNumCell ? $fnNum($val) : htmlspecialchars((string) $val);
                $pad = in_array($type, ['subtotal', 'total'], true) ? '5px 4px' : '4px';
                $html .= '<td style="border: 1px solid #ccc; padding: ' . $pad . '; text-align: ' . $align . ';">' . $display . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody><tfoot>';
        $html .= '<tr style="background-color: #1e293b; color: #ffffff; font-weight: bold;">';
        $html .= '<td colspan="' . $grandColspan . '" style="border: 1px solid #1e293b; padding: 8px; text-align: right;">GRAND TOTAL:</td>';
        foreach ($grandTotalCells as $idx => $val) {
            $colIdx = $grandColspan + $idx;
            $align = $aligns[$colIdx] ?? 'right';
            $display = $align === 'right' ? $fnNum($val) : htmlspecialchars((string) $val);
            $html .= '<td style="border: 1px solid #1e293b; padding: 8px 4px; text-align: ' . $align . ';">' . $display . '</td>';
        }
        $html .= '</tr></tfoot></table></div>';

        return $html;
    }

    private function buildBPJSKesCCData(array $ids, $branch_id): array
    {
        $details = t_final_gaji_det::with([
            "m_kary.m_divisi",
            "m_kary.status_kary",
            "m_kary.m_branch",
            "t_final_gaji_det_rincian",
            "t_final_gaji"
        ])
        ->whereIn("t_final_gaji_id", $ids)
        ->when($branch_id, function ($query) use ($branch_id) {
            return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                $q->where('m_branch_id', $branch_id);
            });
        })
        ->get();

        $filteredDetails = $details->filter(function ($item) {
            return $item->m_kary?->status_kary?->group === "STATUS KARYAWAN";
        });

        $groupedByBranch = $filteredDetails->groupBy(function ($item) {
            return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
        });

        $rows = [];
        $htmlRows = [];
        $grand = ['qty' => 0, 'base' => 0, 'i1' => 0, 'i4' => 0];
        $no = 1;

        foreach ($groupedByBranch as $branchName => $itemsInBranch) {
            $branchLabel = "CABANG: " . strtoupper($branchName);
            $rows[] = ["NO" => "", "COST_CENTER" => $branchLabel, "JUMLAH_KARYAWAN" => "", "BASE_UPAH" => "", "IURAN_1_PERSEN" => "", "IURAN_4_PERSEN" => "", "TOTAL_IURAN" => ""];
            $htmlRows[] = ['type' => 'branch', 'cells' => [$branchLabel]];

            $bt = ['qty' => 0, 'base' => 0, 'i1' => 0, 'i4' => 0];

            $groupedByStatus = $itemsInBranch->groupBy(function ($item) {
                return $item->m_kary?->status_kary?->value ?? "TIDAK TERDEFINISI";
            });

            foreach ($groupedByStatus as $statusName => $itemsByStatus) {
                $statusLabel = "STATUS: " . strtoupper($statusName);
                $rows[] = ["NO" => "", "COST_CENTER" => "   " . $statusLabel, "JUMLAH_KARYAWAN" => "", "BASE_UPAH" => "", "IURAN_1_PERSEN" => "", "IURAN_4_PERSEN" => "", "TOTAL_IURAN" => ""];
                $htmlRows[] = ['type' => 'status', 'cells' => [$statusLabel]];

                $st = ['qty' => 0, 'base' => 0, 'i1' => 0, 'i4' => 0];

                $groupedByCC = $itemsByStatus->groupBy(fn($item) => $this->resolveBpjsCostCenter($item));

                foreach ($groupedByCC as $ccName => $itemsInCC) {
                    $ccAcc = ['base' => 0, 'i1' => 0, 'i4' => 0];

                    foreach ($itemsInCC as $item) {
                        $rincian = $item->t_final_gaji_det_rincian;
                        if (!$rincian) continue;

                        $komponenBPJS = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
                        $baseUpah = (int) $rincian->whereIn("name", $komponenBPJS)->sum("value");

                        $hasPotongan = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->count() > 0;

                        $iuran1 = (int) ($rincian->where("nama_komponen", "BPJS Kesehatan")->first()?->nominal ?? ($hasPotongan ? round($baseUpah * 0.01) : 0));
                        $iuran4 = $hasPotongan ? round($baseUpah * 0.04) : 0;

                        $ccAcc['base'] += $baseUpah;
                        $ccAcc['i1'] += $iuran1;
                        $ccAcc['i4'] += $iuran4;
                    }

                    $rowNo = $no++;
                    $qty = $itemsInCC->count();
                    $totIuran = $ccAcc['i1'] + $ccAcc['i4'];

                    $rows[] = [
                        "NO" => $rowNo,
                        "COST_CENTER" => "      " . $ccName,
                        "JUMLAH_KARYAWAN" => $qty,
                        "BASE_UPAH" => $ccAcc['base'],
                        "IURAN_1_PERSEN" => $ccAcc['i1'],
                        "IURAN_4_PERSEN" => $ccAcc['i4'],
                        "TOTAL_IURAN" => $totIuran,
                    ];
                    $htmlRows[] = [
                        'type' => 'data',
                        'cells' => [$rowNo, $ccName, $qty, $ccAcc['base'], $ccAcc['i1'], $ccAcc['i4'], $totIuran],
                    ];

                    $st['qty'] += $qty;
                    $st['base'] += $ccAcc['base'];
                    $st['i1'] += $ccAcc['i1'];
                    $st['i4'] += $ccAcc['i4'];
                }

                $subLabel = "SUB-TOTAL " . strtoupper($statusName);
                $stTot = $st['i1'] + $st['i4'];
                $rows[] = [
                    "NO" => "",
                    "COST_CENTER" => "   " . $subLabel,
                    "JUMLAH_KARYAWAN" => $st['qty'],
                    "BASE_UPAH" => $st['base'],
                    "IURAN_1_PERSEN" => $st['i1'],
                    "IURAN_4_PERSEN" => $st['i4'],
                    "TOTAL_IURAN" => $stTot,
                ];
                $htmlRows[] = [
                    'type' => 'subtotal',
                    'cells' => ["", $subLabel, $st['qty'], $st['base'], $st['i1'], $st['i4'], $stTot],
                ];

                $bt['qty'] += $st['qty'];
                $bt['base'] += $st['base'];
                $bt['i1'] += $st['i1'];
                $bt['i4'] += $st['i4'];
            }

            $totLabel = "TOTAL CABANG " . strtoupper($branchName);
            $btTot = $bt['i1'] + $bt['i4'];
            $rows[] = [
                "NO" => "",
                "COST_CENTER" => $totLabel,
                "JUMLAH_KARYAWAN" => $bt['qty'],
                "BASE_UPAH" => $bt['base'],
                "IURAN_1_PERSEN" => $bt['i1'],
                "IURAN_4_PERSEN" => $bt['i4'],
                "TOTAL_IURAN" => $btTot,
            ];
            $htmlRows[] = [
                'type' => 'total',
                'cells' => ["", $totLabel, $bt['qty'], $bt['base'], $bt['i1'], $bt['i4'], $btTot],
            ];

            $rows[] = ["NO" => ""];

            $grand['qty'] += $bt['qty'];
            $grand['base'] += $bt['base'];
            $grand['i1'] += $bt['i1'];
            $grand['i4'] += $bt['i4'];
        }

        return [
            'hasData' => $filteredDetails->isNotEmpty(),
            'excelRows' => $rows,
            'htmlRows' => $htmlRows,
            'grandTotalCells' => [$grand['qty'], $grand['base'], $grand['i1'], $grand['i4'], $grand['i1'] + $grand['i4']],
        ];
    }

    private function buildBPJSKesKaryawanData(array $ids, $branch_id): array
    {
        $karyawan = t_final_gaji_det::with([
            "m_kary.m_kary_det_kartu",
            "m_kary.m_branch",
            "m_kary.status_nikah",
            "t_final_gaji_det_rincian",
            "t_final_gaji"
        ])
        ->whereIn("t_final_gaji_id", $ids)
        ->when($branch_id, function ($query) use ($branch_id) {
            return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                $q->where('m_branch_id', $branch_id);
            });
        })
        ->get();

        $groupedByBranch = $karyawan->groupBy(function ($item) {
            return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
        });

        $rows = [];
        $htmlRows = [];
        $grand = ['upah' => 0, 'i1' => 0, 'i4' => 0, 'total' => 0];
        $globalNo = 1;

        foreach ($groupedByBranch as $branchName => $itemsInBranch) {
            $branchLabel = "CABANG: " . strtoupper($branchName);
            $rows[] = [
                "NO" => "", "NIP" => $branchLabel,
                "NO_BPJS" => "", "NAMA" => "", "STATUS" => "", "TGL_LAHIR" => "",
                "UPAH" => "", "IURAN1" => "", "IURAN4" => "", "TOTAL" => ""
            ];
            $htmlRows[] = ['type' => 'branch', 'cells' => [$branchLabel]];

            $bt = ["upah" => 0, "i1" => 0, "i4" => 0, "total" => 0];

            foreach ($itemsInBranch as $row) {
                $kary = $row->m_kary;
                $rincian = $row->t_final_gaji_det_rincian;

                if (!$rincian) continue;

                $komponenBPJS = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
                $baseUpah = (int) $rincian->whereIn("name", $komponenBPJS)->sum("value");

                $hasPotongan = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs kesehatan'))->count() > 0;

                $iuranKaryawan = (int) ($rincian->where("nama_komponen", "BPJS Kesehatan")->first()?->nominal ?? ($hasPotongan ? round($baseUpah * 0.01) : 0));
                $iuranPerusahaan = $hasPotongan ? round($baseUpah * 0.04) : 0;
                $totalIuran = $iuranKaryawan + $iuranPerusahaan;

                $rowNo = $globalNo++;
                $nip = $kary->kode ?? "-";
                $noBpjs = $kary?->m_kary_det_kartu?->first()?->bpjs_no_kesehatan ?? "-";
                $nama = $kary->nama_lengkap ?? "-";
                $statusKawin = $kary->status_nikah?->value ?? "BELUM KAWIN";
                $tglLahir = $kary?->tgl_lahir ? \Carbon\Carbon::parse($kary->tgl_lahir)->format("d-m-Y") : "-";

                $rows[] = [
                    "NO" => $rowNo,
                    "NIP" => $nip,
                    "NO_BPJS" => $noBpjs,
                    "NAMA_LENGKAP" => $nama,
                    "STATUS KAWIN" => $statusKawin,
                    "TGL LAHIR" => $tglLahir,
                    "UPAH TK" => $baseUpah,
                    "IURAN_1_PERSEN" => $iuranKaryawan,
                    "IURAN_4_PERSEN" => $iuranPerusahaan,
                    "TOTAL_IURAN" => $totalIuran,
                ];
                $htmlRows[] = [
                    'type' => 'data',
                    'cells' => [$rowNo, $nip, $noBpjs, $nama, $statusKawin, $tglLahir, $baseUpah, $iuranKaryawan, $iuranPerusahaan, $totalIuran],
                ];

                $bt['upah'] += $baseUpah;
                $bt['i1'] += $iuranKaryawan;
                $bt['i4'] += $iuranPerusahaan;
                $bt['total'] += $totalIuran;
            }

            $totLabel = "TOTAL " . strtoupper($branchName);
            $rows[] = [
                "NO" => "", "NIP" => $totLabel, "NO_BPJS" => "", "NAMA" => "", "STATUS" => "", "TGL_LAHIR" => "",
                "UPAH" => $bt['upah'], "IURAN1" => $bt['i1'], "IURAN4" => $bt['i4'], "TOTAL" => $bt['total']
            ];
            $htmlRows[] = [
                'type' => 'total',
                'cells' => ["", $totLabel, "", "", "", "", $bt['upah'], $bt['i1'], $bt['i4'], $bt['total']],
            ];
            $rows[] = ["NO" => ""];

            $grand['upah'] += $bt['upah'];
            $grand['i1'] += $bt['i1'];
            $grand['i4'] += $bt['i4'];
            $grand['total'] += $bt['total'];
        }

        return [
            'hasData' => $karyawan->isNotEmpty(),
            'excelRows' => $rows,
            'htmlRows' => $htmlRows,
            'grandTotalCells' => [$grand['upah'], $grand['i1'], $grand['i4'], $grand['total']],
        ];
    }

    private function buildBPJSTKCCData(array $ids, $branch_id): array
    {
        $details = t_final_gaji_det::with([
            "m_kary.m_divisi",
            "m_kary.status_kary",
            "m_kary.m_branch",
            "m_kary.m_subcomp.m_company",
            "t_final_gaji_det_rincian",
            "t_final_gaji"
        ])
        ->whereIn("t_final_gaji_id", $ids)
        ->when($branch_id, function ($query) use ($branch_id) {
            return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                $q->where('m_branch_id', $branch_id);
            });
        })
        ->get();

        $filteredDetails = $details->filter(function ($item) {
            return $item->m_kary?->status_kary?->group === "STATUS KARYAWAN";
        });

        $groupedByBranch = $filteredDetails->groupBy(function ($item) {
            return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
        });

        $rows = [];
        $htmlRows = [];
        $grand = ["qty" => 0, "base" => 0, "k_jam" => 0, "jkk" => 0, "jkm" => 0, "jht" => 0, "k_pen" => 0, "jp" => 0];
        $no = 1;

        foreach ($groupedByBranch as $branchName => $itemsInBranch) {
            $branchLabel = "CABANG: " . strtoupper($branchName);
            $rows[] = [
                "NO" => "", "COST_CENTER" => $branchLabel,
                "JUMLAH_KARYAWAN" => "", "BASE_UPAH" => "", "IURAN_KARYAWAN_JAMSOSTEK" => "",
                "IURAN_JKK_CC" => "", "IURAN_JKM_CC" => "", "IURAN_JHT_CC" => "",
                "TOTAL_IURAN_JAMSOSTEK" => "", "IURAN_KARYAWAN_PENSIUN" => "",
                "IURAN_JP_CC" => "", "TOTAL_IURAN_PENSIUN" => ""
            ];
            $htmlRows[] = ['type' => 'branch', 'cells' => [$branchLabel]];

            $bt = ["qty" => 0, "base" => 0, "k_jam" => 0, "jkk" => 0, "jkm" => 0, "jht" => 0, "k_pen" => 0, "jp" => 0];

            $groupedByStatus = $itemsInBranch->groupBy(function ($item) {
                return $item->m_kary?->status_kary?->value ?? "TIDAK TERDEFINISI";
            });

            foreach ($groupedByStatus as $statusName => $itemsByStatus) {
                $statusLabel = "STATUS: " . strtoupper($statusName);
                $rows[] = [
                    "NO" => "", "COST_CENTER" => "   " . $statusLabel,
                    "JUMLAH_KARYAWAN" => "", "BASE_UPAH" => "", "IURAN_KARYAWAN_JAMSOSTEK" => "",
                    "IURAN_JKK_CC" => "", "IURAN_JKM_CC" => "", "IURAN_JHT_CC" => "",
                    "TOTAL_IURAN_JAMSOSTEK" => "", "IURAN_KARYAWAN_PENSIUN" => "",
                    "IURAN_JP_CC" => "", "TOTAL_IURAN_PENSIUN" => ""
                ];
                $htmlRows[] = ['type' => 'status', 'cells' => [$statusLabel]];

                $st = ["qty" => 0, "base" => 0, "k_jam" => 0, "jkk" => 0, "jkm" => 0, "jht" => 0, "k_pen" => 0, "jp" => 0];

                $groupedByCC = $itemsByStatus->groupBy(fn($item) => $this->resolveBpjsCostCenter($item));

                foreach ($groupedByCC as $ccName => $itemsInCC) {
                    $ccAcc = ["base" => 0, "k_jam" => 0, "jkk" => 0, "jkm" => 0, "jht" => 0, "k_pen" => 0, "jp" => 0];

                    foreach ($itemsInCC as $item) {
                        $rincian = $item->t_final_gaji_det_rincian;
                        if (!$rincian) continue;
                        $m_company = $item->m_kary->m_subcomp->m_company ?? null;

                        $komponenBPJS = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
                        $baseUpah = (int) $rincian->whereIn("name", $komponenBPJS)->sum("value");

                        $hasBpjsTk = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->count() > 0;
                        $hasBpjsPen = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'bpjs pensiun'))->count() > 0;

                        $iuranKaryawan = (int) ($rincian->where("nama_komponen", "BPJS Ketenagakerjaan")->first()?->nominal ?? ($hasBpjsTk ? round($baseUpah * 0.02) : 0));
                        $iuranPensiunKaryawan = (int) ($rincian->where("nama_komponen", "BPJS Pensiun")->first()?->nominal ?? ($hasBpjsPen ? round($baseUpah * 0.01) : 0));

                        $jkk = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkk ?? 0.24) / 100) * $baseUpah) : 0;
                        $jkm = $hasBpjsTk ? round(((float) ($m_company?->iuran_jkm ?? 0.3) / 100) * $baseUpah) : 0;
                        $jht = $hasBpjsTk ? round(((float) ($m_company?->iuran_jht ?? 3.7) / 100) * $baseUpah) : 0;
                        $jp = $hasBpjsPen ? round(((float) ($m_company?->iuran_jp ?? 2.0) / 100) * $baseUpah) : 0;

                        $ccAcc['base'] += $baseUpah;
                        $ccAcc['k_jam'] += $iuranKaryawan;
                        $ccAcc['jkk'] += $jkk;
                        $ccAcc['jkm'] += $jkm;
                        $ccAcc['jht'] += $jht;
                        $ccAcc['k_pen'] += $iuranPensiunKaryawan;
                        $ccAcc['jp'] += $jp;
                    }

                    $rowNo = $no++;
                    $qty = $itemsInCC->count();
                    $totJamsostek = $ccAcc['k_jam'] + $ccAcc['jkk'] + $ccAcc['jkm'] + $ccAcc['jht'];
                    $totPensiun = $ccAcc['k_pen'] + $ccAcc['jp'];

                    $rows[] = [
                        "NO" => $rowNo,
                        "COST_CENTER" => "      " . $ccName,
                        "JUMLAH_KARYAWAN" => $qty,
                        "BASE_UPAH" => $ccAcc['base'],
                        "IURAN_KARYAWAN_JAMSOSTEK" => $ccAcc['k_jam'],
                        "IURAN_JKK_CC" => $ccAcc['jkk'],
                        "IURAN_JKM_CC" => $ccAcc['jkm'],
                        "IURAN_JHT_CC" => $ccAcc['jht'],
                        "TOTAL_IURAN_JAMSOSTEK" => $totJamsostek,
                        "IURAN_KARYAWAN_PENSIUN" => $ccAcc['k_pen'],
                        "IURAN_JP_CC" => $ccAcc['jp'],
                        "TOTAL_IURAN_PENSIUN" => $totPensiun,
                    ];
                    $htmlRows[] = [
                        'type' => 'data',
                        'cells' => [$rowNo, $ccName, $qty, $ccAcc['base'], $ccAcc['k_jam'], $ccAcc['jkk'], $ccAcc['jkm'], $ccAcc['jht'], $totJamsostek, $ccAcc['k_pen'], $ccAcc['jp'], $totPensiun],
                    ];

                    $st['qty'] += $qty;
                    $st['base'] += $ccAcc['base'];
                    $st['k_jam'] += $ccAcc['k_jam'];
                    $st['jkk'] += $ccAcc['jkk'];
                    $st['jkm'] += $ccAcc['jkm'];
                    $st['jht'] += $ccAcc['jht'];
                    $st['k_pen'] += $ccAcc['k_pen'];
                    $st['jp'] += $ccAcc['jp'];
                }

                $subLabel = "SUB-TOTAL " . strtoupper($statusName);
                $stTotJamsostek = $st['k_jam'] + $st['jkk'] + $st['jkm'] + $st['jht'];
                $stTotPensiun = $st['k_pen'] + $st['jp'];
                $rows[] = [
                    "NO" => "", "COST_CENTER" => "   " . $subLabel,
                    "JUMLAH_KARYAWAN" => $st['qty'], "BASE_UPAH" => $st['base'],
                    "IURAN_KARYAWAN_JAMSOSTEK" => $st['k_jam'], "IURAN_JKK_CC" => $st['jkk'],
                    "IURAN_JKM_CC" => $st['jkm'], "IURAN_JHT_CC" => $st['jht'],
                    "TOTAL_IURAN_JAMSOSTEK" => $stTotJamsostek,
                    "IURAN_KARYAWAN_PENSIUN" => $st['k_pen'], "IURAN_JP_CC" => $st['jp'],
                    "TOTAL_IURAN_PENSIUN" => $stTotPensiun,
                ];
                $htmlRows[] = [
                    'type' => 'subtotal',
                    'cells' => ["", $subLabel, $st['qty'], $st['base'], $st['k_jam'], $st['jkk'], $st['jkm'], $st['jht'], $stTotJamsostek, $st['k_pen'], $st['jp'], $stTotPensiun],
                ];

                foreach ($st as $key => $val) {
                    $bt[$key] += $val;
                }
            }

            $totLabel = "TOTAL " . strtoupper($branchName);
            $btTotJamsostek = $bt['k_jam'] + $bt['jkk'] + $bt['jkm'] + $bt['jht'];
            $btTotPensiun = $bt['k_pen'] + $bt['jp'];
            $rows[] = [
                "NO" => "", "COST_CENTER" => $totLabel,
                "JUMLAH_KARYAWAN" => $bt['qty'], "BASE_UPAH" => $bt['base'],
                "IURAN_KARYAWAN_JAMSOSTEK" => $bt['k_jam'], "IURAN_JKK_CC" => $bt['jkk'],
                "IURAN_JKM_CC" => $bt['jkm'], "IURAN_JHT_CC" => $bt['jht'],
                "TOTAL_IURAN_JAMSOSTEK" => $btTotJamsostek,
                "IURAN_KARYAWAN_PENSIUN" => $bt['k_pen'], "IURAN_JP_CC" => $bt['jp'],
                "TOTAL_IURAN_PENSIUN" => $btTotPensiun,
            ];
            $htmlRows[] = [
                'type' => 'total',
                'cells' => ["", $totLabel, $bt['qty'], $bt['base'], $bt['k_jam'], $bt['jkk'], $bt['jkm'], $bt['jht'], $btTotJamsostek, $bt['k_pen'], $bt['jp'], $btTotPensiun],
            ];
            $rows[] = ["NO" => ""];

            foreach ($bt as $key => $val) {
                $grand[$key] += $val;
            }
        }

        return [
            'hasData' => $filteredDetails->isNotEmpty(),
            'excelRows' => $rows,
            'htmlRows' => $htmlRows,
            'grandTotalCells' => [
                $grand['qty'],
                $grand['base'],
                $grand['k_jam'],
                $grand['jkk'],
                $grand['jkm'],
                $grand['jht'],
                $grand['k_jam'] + $grand['jkk'] + $grand['jkm'] + $grand['jht'],
                $grand['k_pen'],
                $grand['jp'],
                $grand['k_pen'] + $grand['jp'],
            ],
        ];
    }

    private function buildBPJSTKKaryawanData(array $ids, $branch_id): array
    {
        $karyawan = t_final_gaji_det::with([
            "m_kary.m_kary_det_kartu",
            "m_kary.m_branch",
            "m_kary.m_subcomp.m_company",
            "m_kary.status_nikah",
            "t_final_gaji_det_rincian",
            "t_final_gaji"
        ])
        ->whereIn("t_final_gaji_id", $ids)
        ->when($branch_id, function ($query) use ($branch_id) {
            return $query->whereHas('m_kary', function ($q) use ($branch_id) {
                $q->where('m_branch_id', $branch_id);
            });
        })
        ->get();

        $groupedByBranch = $karyawan->groupBy(function ($item) {
            return $item->m_kary?->m_branch?->name ?? 'CABANG TIDAK TERDEFINISI';
        });

        $rows = [];
        $htmlRows = [];
        $grand = ["upah" => 0, "i_kary" => 0, "i_pt" => 0, "total" => 0];
        $globalNo = 1;

        foreach ($groupedByBranch as $branchName => $itemsInBranch) {
            $branchLabel = "CABANG: " . strtoupper($branchName);
            $rows[] = [
                "NO" => "", "NIP" => $branchLabel,
                "NO_BPJS" => "", "NAMA" => "", "STATUS" => "", "TGL_LAHIR" => "",
                "UPAH" => "", "IURAN_KARY" => "", "IURAN_PT" => "", "TOTAL" => ""
            ];
            $htmlRows[] = ['type' => 'branch', 'cells' => [$branchLabel]];

            $bt = ["upah" => 0, "i_kary" => 0, "i_pt" => 0, "total" => 0];

            foreach ($itemsInBranch as $row) {
                $kary = $row->m_kary;
                $rincian = $row->t_final_gaji_det_rincian;

                if (!$rincian) continue;

                $komponenBPJS = ["gaji_pokok", "tunjangan_produktifitas", "tunjangan_posisi", "tunjangan_transport", "tunjangan_fungsional"];
                $baseUpah = (int) $rincian->whereIn("name", $komponenBPJS)->sum("value");

                $hasPotongan = $rincian->where('factor', '-')->filter(fn($i) => str_contains(strtolower($i->name), 'jht') || str_contains(strtolower($i->name), 'bpjs ketenagakerjaan'))->count() > 0;

                $iuranKaryawan = (int) ($rincian->where("nama_komponen", "BPJS Ketenagakerjaan")->first()?->nominal ?? ($hasPotongan ? round($baseUpah * 0.02) : 0));

                $m_company = $kary->m_subcomp->m_company ?? null;
                $totalPresentasePT = $hasPotongan ? (
                    (float) ($m_company?->iuran_jkk ?? 0.24) +
                    (float) ($m_company?->iuran_jkm ?? 0.3) +
                    (float) ($m_company?->iuran_jht ?? 3.7)
                ) : 0;

                $iuranPerusahaan = round(($baseUpah * $totalPresentasePT) / 100);
                $totalIuran = $iuranKaryawan + $iuranPerusahaan;

                $rowNo = $globalNo++;
                $nip = $kary->kode ?? "-";
                $noBpjs = $kary?->m_kary_det_kartu?->first()?->bpjs_no_ketenagakerjaan ?? "-";
                $nama = $kary->nama_lengkap ?? "-";
                $statusKawin = $kary->status_nikah?->value ?? "BELUM KAWIN";
                $tglLahir = $kary?->tgl_lahir ? \Carbon\Carbon::parse($kary->tgl_lahir)->format("d-m-Y") : "-";

                $rows[] = [
                    "NO" => $rowNo,
                    "NIP" => $nip,
                    "NO_BPJS" => $noBpjs,
                    "NAMA_LENGKAP" => $nama,
                    "STATUS KAWIN" => $statusKawin,
                    "TGL LAHIR" => $tglLahir,
                    "UPAH TK" => $baseUpah,
                    "IURAN_KARYAWAN" => $iuranKaryawan,
                    "IURAN_PERUSAHAAN" => $iuranPerusahaan,
                    "TOTAL_IURAN" => $totalIuran,
                ];
                $htmlRows[] = [
                    'type' => 'data',
                    'cells' => [$rowNo, $nip, $noBpjs, $nama, $statusKawin, $tglLahir, $baseUpah, $iuranKaryawan, $iuranPerusahaan, $totalIuran],
                ];

                $bt['upah'] += $baseUpah;
                $bt['i_kary'] += $iuranKaryawan;
                $bt['i_pt'] += $iuranPerusahaan;
                $bt['total'] += $totalIuran;
            }

            $totLabel = "TOTAL " . strtoupper($branchName);
            $rows[] = [
                "NO" => "", "NIP" => $totLabel, "NO_BPJS" => "", "NAMA" => "", "STATUS" => "", "TGL_LAHIR" => "",
                "UPAH" => $bt['upah'], "IURAN_KARY" => $bt['i_kary'], "IURAN_PT" => $bt['i_pt'], "TOTAL" => $bt['total']
            ];
            $htmlRows[] = [
                'type' => 'total',
                'cells' => ["", $totLabel, "", "", "", "", $bt['upah'], $bt['i_kary'], $bt['i_pt'], $bt['total']],
            ];
            $rows[] = ["NO" => ""];

            $grand['upah'] += $bt['upah'];
            $grand['i_kary'] += $bt['i_kary'];
            $grand['i_pt'] += $bt['i_pt'];
            $grand['total'] += $bt['total'];
        }

        return [
            'hasData' => $karyawan->isNotEmpty(),
            'excelRows' => $rows,
            'htmlRows' => $htmlRows,
            'grandTotalCells' => [$grand['upah'], $grand['i_kary'], $grand['i_pt'], $grand['total']],
        ];
    }

    public function public_exportBPJSKesHtml($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            if (empty($ids)) {
                return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Harap memilih minimal satu periode final gaji terlebih dahulu.</div>', 422)->header('Content-Type', 'text/html');
            }

            $branch_id = $req->m_branch_id;
            $tipe_template = $req->tipe_template ?? 'Coscentre';
            $meta = $this->getBpjsMeta($ids, $branch_id);

            if ($tipe_template === 'Karyawan') {
                $data = $this->buildBPJSKesKaryawanData($ids, $branch_id);
                $headings = ["NO", "NIP", "NO BPJS KES", "NAMA KARYAWAN", "STATUS KAWIN", "TGL LAHIR", "UPAH TK", "IURAN 1% (KARY)", "IURAN 4% (PT)", "TOTAL IURAN"];
                $aligns = ['center', 'center', 'center', 'left', 'center', 'center', 'right', 'right', 'right', 'right'];
                $colspan = 6;
                $title = 'LAPORAN BPJS KESEHATAN (KARYAWAN)';
            } else {
                $data = $this->buildBPJSKesCCData($ids, $branch_id);
                $headings = ["NO", "COST CENTER", "JUMLAH KARYAWAN", "TOTAL UPAH", "IURAN 1% (KARYAWAN)", "IURAN 4% (PERUSAHAAN)", "TOTAL IURAN"];
                $aligns = ['center', 'left', 'center', 'right', 'right', 'right', 'right'];
                $colspan = 2;
                $title = 'LAPORAN BPJS KESEHATAN (COST CENTER)';
            }

            if (!$data['hasData']) {
                return response('<div style="padding:15px; background:#fef3c7; color:#92400e; border-radius:6px; font-weight:bold;">Tidak ada data BPJS Kesehatan yang ditemukan untuk periode dan cabang yang dipilih.</div>', 200)->header('Content-Type', 'text/html');
            }

            $html = $this->renderBpjsHtmlTable($title, $meta, $headings, $aligns, $data['htmlRows'], $data['grandTotalCells'], $colspan);
            return response($html, 200)->header('Content-Type', 'text/html');
        } catch (\Exception $e) {
            return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Error: ' . htmlspecialchars($e->getMessage()) . ' (Line: ' . $e->getLine() . ')</div>', 500)->header('Content-Type', 'text/html');
        }
    }

    public function public_exportBPJSTKHtml($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            if (empty($ids)) {
                return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Harap memilih minimal satu periode final gaji terlebih dahulu.</div>', 422)->header('Content-Type', 'text/html');
            }

            $branch_id = $req->m_branch_id;
            $tipe_template = $req->tipe_template ?? 'Coscentre';
            $meta = $this->getBpjsMeta($ids, $branch_id);

            if ($tipe_template === 'Karyawan') {
                $data = $this->buildBPJSTKKaryawanData($ids, $branch_id);
                $headings = ["NO", "NIP", "NO BPJS TK", "NAMA KARYAWAN", "STATUS KAWIN", "TGL LAHIR", "UPAH TK", "IURAN 2% (KARY)", "IURAN PT (JKK,JKM,JHT)", "TOTAL IURAN"];
                $aligns = ['center', 'center', 'center', 'left', 'center', 'center', 'right', 'right', 'right', 'right'];
                $colspan = 6;
                $title = 'LAPORAN BPJS KETENAGAKERJAAN (KARYAWAN)';
            } else {
                $data = $this->buildBPJSTKCCData($ids, $branch_id);
                $headings = ["NO", "COST CENTER", "JUMLAH KARYAWAN", "TOTAL UPAH", "IURAN JAMSOSTEK KARYAWAN (2%)", "JKK PERUSAHAAN", "JKM PERUSAHAAN", "JHT PERUSAHAAN", "TOTAL JAMSOSTEK", "IURAN PENSIUN KARYAWAN (1%)", "JP PERUSAHAAN", "TOT PENSIUN"];
                $aligns = ['center', 'left', 'center', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right'];
                $colspan = 2;
                $title = 'LAPORAN BPJS KETENAGAKERJAAN (COST CENTER)';
            }

            if (!$data['hasData']) {
                return response('<div style="padding:15px; background:#fef3c7; color:#92400e; border-radius:6px; font-weight:bold;">Tidak ada data BPJS Ketenagakerjaan yang ditemukan untuk periode dan cabang yang dipilih.</div>', 200)->header('Content-Type', 'text/html');
            }

            $html = $this->renderBpjsHtmlTable($title, $meta, $headings, $aligns, $data['htmlRows'], $data['grandTotalCells'], $colspan);
            return response($html, 200)->header('Content-Type', 'text/html');
        } catch (\Exception $e) {
            return response('<div style="padding:15px; background:#fee2e2; color:#b91c1c; border-radius:6px; font-weight:bold;">Error: ' . htmlspecialchars($e->getMessage()) . ' (Line: ' . $e->getLine() . ')</div>', 500)->header('Content-Type', 'text/html');
        }
    }


    public function public_exportBPJSKesCC($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            $branch_id = $req->m_branch_id;
            $data = $this->buildBPJSKesCCData($ids, $branch_id);
            $rows = $data['excelRows'];

            // Penamaan File
            $meta = $this->getBpjsMeta($ids, $branch_id);
            $fileName = "export-bpjs-kes-cc-" . $meta['fileDesc'] . "-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class (collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["NO", "COST CENTER", "JUMLAH KARYAWAN", "TOTAL UPAH", "IURAN 1% (KARYAWAN)", "IURAN 4% (PERUSAHAAN)", "TOTAL IURAN"];
                }
                public function columnFormats(): array {
                    return ["D" => "#,##0", "E" => "#,##0", "F" => "#,##0", "G" => "#,##0"];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function public_exportBPJSKes($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            $branch_id = $req->m_branch_id;
            $data = $this->buildBPJSKesKaryawanData($ids, $branch_id);
            $rows = $data['excelRows'];

            // Penamaan File
            $meta = $this->getBpjsMeta($ids, $branch_id);
            $fileName = "export-bpjs-kes-" . $meta['fileDesc'] . "-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class (collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["NO", "NIP", "NO BPJS KES", "NAMA KARYAWAN", "STATUS KAWIN", "TGL LAHIR", "UPAH TK", "IURAN 1% (KARY)", "IURAN 4% (PT)", "TOTAL IURAN"];
                }
                public function columnFormats(): array {
                    $fmt = "#,##0";
                    return ["G" => $fmt, "H" => $fmt, "I" => $fmt, "J" => $fmt];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => "Terjadi kesalahan: " . $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function public_exportBPJSTKCC($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            $branch_id = $req->m_branch_id;
            $data = $this->buildBPJSTKCCData($ids, $branch_id);
            $rows = $data['excelRows'];

            $meta = $this->getBpjsMeta($ids, $branch_id);
            $fileName = "export-tk-cc-" . $meta['fileDesc'] . "-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class (collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["NO", "COST CENTER", "JUMLAH KARYAWAN", "TOTAL UPAH", "IURAN JAMSOSTEK KARYAWAN (2%)", "JKK PERUSAHAAN", "JKM PERUSAHAAN", "JHT PERUSAHAAN", "TOTAL JAMSOSTEK", "IURAN PENSIUN KARYAWAN (1%)", "JP PERUSAHAAN", "TOT PENSIUN"];
                }
                public function columnFormats(): array {
                    $fmt = "#,##0";
                    return ["D" => $fmt, "E" => $fmt, "F" => $fmt, "G" => $fmt, "H" => $fmt, "I" => $fmt, "J" => $fmt, "K" => $fmt, "L" => $fmt];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function public_exportBPJSTK($req)
    {
        try {
            $ids = $this->parseFinalGajiIds($req->f_id);
            $branch_id = $req->m_branch_id;
            $data = $this->buildBPJSTKKaryawanData($ids, $branch_id);
            $rows = $data['excelRows'];

            $meta = $this->getBpjsMeta($ids, $branch_id);
            $fileName = "export-bpjs-tk-" . $meta['fileDesc'] . "-" . \Carbon\Carbon::now()->format("YmdHis") . ".xlsx";

            return Excel::download(new class (collect($rows)) implements FromCollection, WithHeadings, WithColumnFormatting {
                protected $data;
                public function __construct($data) { $this->data = $data; }
                public function collection() { return $this->data; }
                public function headings(): array {
                    return ["NO", "NIP", "NO BPJS TK", "NAMA KARYAWAN", "STATUS KAWIN", "TGL LAHIR", "UPAH TK", "IURAN 2% (KARY)", "IURAN PT (JKK,JKM,JHT)", "TOTAL IURAN"];
                }
                public function columnFormats(): array {
                    $fmt = "#,##0";
                    return ["G" => $fmt, "H" => $fmt, "I" => $fmt, "J" => $fmt];
                }
            }, $fileName);

        } catch (\Exception $e) {
            return response()->json(["error" => "Terjadi kesalahan: " . $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function custom_exportMandiri($req)
    {
        try {
            // 1. Handle Multi f_id
            $f_id_raw = $req->f_id;
            if (is_string($f_id_raw)) {
                $decoded = json_decode($f_id_raw, true);
                $ids = is_array($decoded) ? $decoded : explode(',', $f_id_raw);
            } else {
                $ids = is_array($f_id_raw) ? $f_id_raw : [$f_id_raw];
            }
            $ids = array_values(array_map('trim', array_filter((array) $ids)));

            // 2. Load data dengan relasi yang tepat
            $karyawan = t_final_gaji_det::with([
                'm_kary.m_kary_det_pemb', 
                't_final_gaji_det_rincian.t_potongan.jenis_potongan', 
                't_final_gaji'
            ])
            ->whereIn("t_final_gaji_id", $ids)
            ->get();
                
            $branch = m_branch::findOrFail($req->m_branch_id);

            $generalKoperasi = m_general::where('group', 'REK PINJAMAN KOPERASI')->where('key', '01')->first();
            $rekKoperasi = $generalKoperasi?->value ?? '987654321';
            $namaRekKoperasi = $generalKoperasi?->value_2 ?? 'KOPERASI';

            $generalKantor = m_general::where('group', 'REK PINJAMAN KANTOR')->where('key', '01')->first();
            $rekKantor = $generalKantor?->value ?? '123456789';
            $namaRekKantor = $generalKantor?->value_2 ?? 'KANTOR';
            $rows = [];
            $totalTransfer = 0;
            
            // Variabel penampung rekap total
            $grandTotalKoperasi = 0;
            $grandTotalKantor = 0;

            foreach ($karyawan as $row) {
                $rincian = $row->t_final_gaji_det_rincian;
                $periode = \Carbon\Carbon::parse($row->t_final_gaji->periode_akhir)->translatedFormat("F Y");

                // --- Hitung Potongan melalui relasi jenis_potongan ---
                $valKoperasi = $rincian->filter(function ($i) {
                    $jenis = $i->t_potongan?->jenis_potongan?->value ?? '';
                    return str_contains(strtolower($jenis), 'pinjaman koperasi');
                })->sum('value');

                $valKantor = $rincian->filter(function ($i) {
                    $jenis = $i->t_potongan?->jenis_potongan?->value ?? '';
                    return str_contains(strtolower($jenis), 'pinjaman kantor');
                })->sum('value');

                // Tambahkan ke akumulasi rekap
                $grandTotalKoperasi += $valKoperasi;
                $grandTotalKantor += $valKantor;

                // A. Row Transfer Gaji Netto ke Karyawan
                $valNetto = (int) ($row->total_gaji ?? 0);
                if ($valNetto > 0) {
                    $rows[] = [
                        $row->m_kary?->m_kary_det_pemb?->first()?->no_rek,
                        $row->m_kary?->m_kary_det_pemb?->first()?->atas_nama_rek,
                        "Surabaya", "", "", "IDR", $valNetto,
                        "GAJI " . strtoupper($periode), "", "", "IBU", "", "MANDIRI", "JAKARTA", 
                        "", "", "", "N", 
                        "","","","","","","","","","","","","","","","","","","","","","", "E" // Tepat 41 elemen
                    ];
                    $totalTransfer += $valNetto;
                }
            }

            // 4. Tambahkan Baris REKAP di paling bawah
            if ($grandTotalKoperasi > 0) {
                $rows[] = [
                    $rekKoperasi, $namaRekKoperasi, "Surabaya", "", "", "IDR", (int)$grandTotalKoperasi,
                    "GAJI " . strtoupper($periode), "", "", "IBU", "", "MANDIRI", "JAKARTA", 
                    "", "", "", "N", 
                    "","","","","","","","","","","","","","","","","","","","","","", "E" // Tepat 41 elemen
                ];
                $totalTransfer += $grandTotalKoperasi;
            }

            if ($grandTotalKantor > 0) {
                $rows[] = [
                    $rekKantor, $namaRekKantor, "Surabaya", "", "", "IDR", (int)$grandTotalKantor,
                    "GAJI " . strtoupper($periode), "", "", "IBU", "", "MANDIRI", "JAKARTA", 
                    "", "", "", "N", 
                    "","","","","","","","","","","","","","","","","","","","","","", "E" // Tepat 41 elemen
                ];
                $totalTransfer += $grandTotalKantor;
            }

            $fileName = "export-gaji-mandiri-rekap-" . \Carbon\Carbon::now()->format("YmdHis") . ".csv";
            $noRekSumber = $branch->no_rek_cabang ?? "2911777557";
            $tanggalGaji = \Carbon\Carbon::now()->format("Ymd");

            return response()->streamDownload(function () use ($rows, $totalTransfer, $noRekSumber, $tanggalGaji) {
                $file = fopen("php://output", "w");
                
                // Header Mandiri (P)
                // Berisi 5 elemen isi + 36 elemen kosong = Tepat 41 elemen
                fputcsv($file, [
                    "P", $tanggalGaji, $noRekSumber, count($rows), (int)$totalTransfer,
                    "","","","","","","","","","","","","","","","","","","","","","","","","","","","","","","","","","","",""
                ]);
                
                // Detail Transfer
                foreach ($rows as $r) {
                    fputcsv($file, $r);
                }
                
                fclose($file);
            }, $fileName, ["Content-Type" => "text/csv; charset=UTF-8"]);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage() . " line " . $e->getLine()], 500);
        }
    }

    public function scopeposted($model)
    {
        return $model->where('t_final_gaji.status', 'POSTED');
    }

    public function scopenondraft($model)
    {
        return $model->where('t_final_gaji.status', '!=', 'DRAFT');
    }

    public function scopeowndata($model)
    {
        //dd(auth()->user());
        $kary_id = auth()->user()->m_kary_id;
        return $model->whereHas("t_final_gaji_det", function ($q) use (
            $kary_id
        ) {
            $q->where("m_kary_id", $kary_id);
        });
    }

    public function custom_send_approval()
    {
        $id = req('id');
        if (!$id) {
            return $this->helper->customResponse("ID data finalisasi gaji diperlukan", 400);
        }

        $trx = t_final_gaji::find($id);
        if (!$trx) {
            return $this->helper->customResponse("Data finalisasi gaji tidak ditemukan", 404);
        }

        $currentStatus = strtoupper(trim($trx->status ?? ''));
        if (!in_array($currentStatus, ['DRAFT', 'REJECTED', ''])) {
            return $this->helper->customResponse("Hanya data berstatus DRAFT atau REJECTED yang dapat diajukan approval.", 400);
        }

        // Pastikan ada rincian detail karyawan
        $countDet = \DB::table('t_final_gaji_det')->where('t_final_gaji_id', $trx->id)->count();
        if ($countDet == 0) {
            return $this->helper->customResponse("Data finalisasi gaji tidak memiliki rincian karyawan. Tarik data gaji terlebih dahulu sebelum mengajukan approval.", 400);
        }

        $branchId = $trx->m_branch_id ?: (auth()->user()->m_branch_id ?? null);
        $ptOsName = '';
        if ($trx->m_company_outsourcing_id) {
            $ptOsName = \DB::table('m_company_outsourcing')->where('id', $trx->m_company_outsourcing_id)->value('name') ?? '';
        }

        $appName = $trx->is_os ? "APPROVAL FINALISASI GAJI OS" : "APPROVAL FINALISASI GAJI";
        $formName = $trx->is_os ? "t_finalisasi_gaji_os" : "t_finalisasi_gaji";

        $conf = [
            "app_name"        => $appName,
            "trx_id"          => $trx->id,
            "trx_table"       => $this->getTable(),
            "trx_name"        => "Pengajuan " . ($trx->is_os ? "Finalisasi Gaji OS " . ($ptOsName ? "($ptOsName) " : "") : "Finalisasi Gaji ") . "Periode " . $trx->periode_awal . " s/d " . $trx->periode_akhir,
            "form_name"       => $formName,
            "trx_nomor"       => $trx->nomor,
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
                return $this->helper->customResponse("Pengajuan approval finalisasi gaji berhasil dikirim ke HC Cabang", 200, $trx);
            } else {
                return $this->helper->customResponse("Gagal membuat tiket approval, pastikan konfigurasi approval cabang sudah tersedia.", 400);
            }
        } catch (\Throwable $e) {
            return $this->helper->customResponse("Terjadi kesalahan saat pengajuan approval: " . $e->getMessage(), 500);
        }
    }

    public function scopeos($model)
    {
        $req = app()->request;
        $authUser = auth()->user();
        $osId = $req->m_company_outsourcing_id ?: (request('m_os_id') ?: ($authUser->m_os_id ?? null));
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        $branchId = $req->m_branch_id ?: ($authUser->m_branch_id ?? null);

        return $model->where('t_final_gaji.is_os', true)
            ->when(!empty($osId), function ($q) use ($osId) {
                $q->where('t_final_gaji.m_company_outsourcing_id', $osId);
            })
            ->when(!empty($branchId), function ($q) use ($branchId) {
                $q->where('t_final_gaji.m_branch_id', $branchId);
            });
    }

    public function scopeinternal($model)
    {
        return $model->where(function ($q) {
            $q->where('t_final_gaji.is_os', false)
              ->orWhereNull('t_final_gaji.is_os');
        });
    }
}
