<?php

namespace App\Models\CustomModels;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;

class generate_approval extends \App\Models\BasicModels\generate_approval
{    
    private $helper;
    private $approval;

    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore('Helper');
        $this->approval = getCore('Approval');
    }

    public function transformRowData(array $row)
    {
        if (($row['form_name'] ?? '') === 't_request_pelatihan' || ($row['trx_table'] ?? '') === 't_request_pelatihan') {
            $row['form_name'] = 't_req_pelatihan';
        }
        if (($row['form_name'] ?? '') === 't_hasil_tes' || ($row['trx_table'] ?? '') === 't_hasil_tes') {
            $row['form_name'] = 't_hasil_test';
        }
        return $row;
    }
    
    public $fileColumns    = [ /*file_column*/ ];

    public $createAdditionalData = ["creator_id"=>"auth:id"];
    public $updateAdditionalData = ["last_editor_id"=>"auth:id"];

    public function generate_approval_det(): HasMany
    {
        return $this->hasMany(generate_approval_det::class);
    }

    public function generate_approval_d()
    {
        return $this->hasMany(generate_approval_d::class);
    }

    public function custom_send_approval()
    {
        $conf = [
            'app_name'          => 'Contoh Approval',
            'trx_id'            => 1,
            'trx_table'         => $this->getTable(),
            'trx_name'          => 'Pengajuan Lembur', 
            'form_name'         => 't_lembur', 
            'trx_nomor'         => '123',           // isi dengan nomor transaksi, ini wajib!
            'trx_date'          => Date('Y-m-d'),   // isi dengan tanggal transaksi, ini wajib!
            'trx_creator_id'    => 1                // isi dengan user creator transaksi, ini wajib!
        ];

        $app = $this->helper->approvalCreateTicket($conf);
        if($app) {
            // disini update status transaksi
        }
        return $this->helper->customResponse('Permintaan approval berhasil dibuat');
    }   

    public function custom_progress()
    {
        $conf = [
            'app_id' => 1,
            'app_type' => 'APPROVED', // APPROVED, REVISED, REJECTED,
            'app_note' => 'Contoh Approve by sistem' // alasan approve
        ];

        $app = $this->helper->approvalProgress($conf);
        if($app->status) {
            if(!$app->finish){
                // approval berhasil -> namun masih ada approval lainnya

            }else{
                // approval berkahir -> waktunya update status header transaksi
            
            }
        }
        return $this->helper->customResponse('Proses approval berhasil');
    }   

    public function custom_detail()
    {
        $id = 1;
        $data = $this->helper->approvalDetail($id);
        return $this->helper->customResponse('OK', 200, $data);
    }

    public function custom_outstanding($req)
    {
        $outstanding = $this->approval->outstanding();
        if ($outstanding && method_exists($outstanding, 'getCollection')) {
            $user_id = auth()->user()->id;
            $user = \DB::table('default_users')->where('id', $user_id)->first();
            $myKaryId = $user ? $user->m_kary_id : null;

            $branchNames = \DB::table('m_branch')->pluck('name', 'id');

            $filtered = $outstanding->getCollection()->filter(function ($item) use ($myKaryId) {
                if (($item->trx_table ?? '') === 't_evaluasi_pelatihan') {
                    $eval = \DB::table('t_evaluasi_pelatihan')->where('id', $item->trx_id)->first();
                    // Jika data evaluasi tidak ada, atau status bukan DRAFT/REVISED, atau bukan milik karyawan ini:
                    if (!$eval || !in_array($eval->status, ['DRAFT', 'REVISED'])) {
                        try {
                            \DB::table('generate_approval_d')->where('generate_approval_id', $item->id)->delete();
                            \DB::table('generate_approval')->where('id', $item->id)->delete();
                        } catch (\Throwable $e) {}
                        return false;
                    }
                    if ($myKaryId && $eval->m_kary_id != $myKaryId) {
                        return false;
                    }
                }
                return true;
            })->transform(function ($item) use ($branchNames) {
                if (($item->form_name ?? '') === 't_request_pelatihan' || ($item->trx_table ?? '') === 't_request_pelatihan') {
                    $item->form_name = 't_req_pelatihan';
                }
                if (($item->form_name ?? '') === 't_hasil_tes' || ($item->trx_table ?? '') === 't_hasil_tes') {
                    $item->form_name = 't_hasil_test';
                }
                if (!empty($item->trx_date)) {
                    $item->tanggal_terbuat = Carbon::parse($item->trx_date)->format('d-m-Y');
                }
                if (empty($item->branch_name)) {
                    $branchId = $item->m_branch_id ?? null;
                    if (!$branchId && !empty($item->next_approve_det_id)) {
                        $branchId = \DB::table('generate_approval_d')->where('id', $item->next_approve_det_id)->value('m_branch_id');
                    }
                    $item->branch_name = $branchId ? ($branchNames[$branchId] ?? '-') : '-';
                }
                return $item;
            })->values();

            $outstanding->setCollection($filtered);
        }
        return response($outstanding);
    }
    // public function custom_outstanding($req)
    // {
    //     $m_branch_id  = request('m_branch_id');
    //     $m_subcomp_id = request('m_subcomp_id');

    //     $outstanding = $this->approval->outstanding();

    //     $filteredData = $outstanding->getCollection()->filter(function($item) use ($m_branch_id, $m_subcomp_id) {

    //         $branchMatch = is_null($m_branch_id)
    //             ? true
    //             : ($item->m_branch_id ?? null) == $m_branch_id;

    //         $subcompMatch = is_null($m_subcomp_id)
    //             ? true
    //             : ($item->m_subcomp_id ?? null) == $m_subcomp_id;

    //         return $branchMatch && $subcompMatch;

    //     })->values();

    //     $outstanding->setCollection($filteredData);

    //     return response($outstanding);   
    // }


    public function custom_outstandingDetail($request){
        $data = $this->helper->approvalDetail($request->id);
         if (isset($data->trx)) {
            $mappedTrx = new \stdClass();


            if($data->approval->trx_table === 't_spd'){
                $mappedTrx->nomor = $data->trx->nomor;
                $mappedTrx->tanggal = $data->trx->tanggal;
                $mappedTrx->tgl_acara_awal = $data->trx->tgl_acara_awal;
                $mappedTrx->tgl_acara_akhir = $data->trx->tgl_acara_akhir;
                $mappedTrx->jenis_spd_id = $data->trx->jenis_spd_id;
                $mappedTrx->jenis_spd = m_general::where('id', $data->trx->jenis_spd_id)->value('value');
                $mappedTrx->m_zona_asal_id = $data->trx->m_zona_asal_id;
                $mappedTrx->zona_asal = m_zona::where('id', $data->trx->m_zona_asal_id)->value('nama');
                $mappedTrx->m_zona_tujuan_id = $data->trx->m_zona_tujuan_id;
                $mappedTrx->zona_tujuan = m_zona::where('id', $data->trx->m_zona_tujuan_id)->value('nama');
                $mappedTrx->m_lokasi_tujuan_id = $data->trx->m_lokasi_tujuan_id;
                $mappedTrx->lokasi = m_lokasi::where('id', $data->trx->m_lokasi_tujuan_id)->value('nama');
                $mappedTrx->m_kary_id = $data->trx->m_kary_id;
                $mappedTrx->nama_kary = m_kary::where('id', $data->trx->m_kary_id)->value('nama_lengkap');
                $mappedTrx->pic_id = $data->trx->pic_id;
                $mappedTrx->nama_pic = default_users::where('id', $data->trx->pic_id)->value('name');
                $mappedTrx->total_biaya = $data->trx->total_biaya;
                $mappedTrx->kegiatan = $data->trx->kegiatan;
                $mappedTrx->keterangan = $data->trx->keterangan;
                $mappedTrx->status = $data->trx->status;
                $mappedTrx->interval = t_spd::where('id', $data->approval->trx_id)->value('interval');
                $mappedTrx->catatan_kend = $data->trx->catatan_kend;
            }
            elseif($data->approval->trx_table === 't_cuti')
            {
                $datas = \DB::select("select public.employee_attendance(?,?)",[Date('Y-m-d'),$data->trx->m_kary_id ??0]);
                $datas = json_decode($datas[0]->employee_attendance);
                $mappedTrx->nomor = $data->trx->nomor;
                $mappedTrx->alasan_id = $data->trx->alasan_id;
                $mappedTrx->alasan = m_general::where('id', $data->trx->alasan_id)->value('value');
                $mappedTrx->tipe_cuti_id = $data->trx->tipe_cuti_id;
                $mappedTrx->tipe_cuti = m_general::where('id', $data->trx->tipe_cuti_id)->value('value');
                $mappedTrx->date_from = $data->trx->date_from;
                $mappedTrx->date_to = $data->trx->date_to;
                $mappedTrx->time_from = $data->trx->time_from;
                $mappedTrx->time_to = $data->trx->time_to;
                $mappedTrx->keterangan = $data->trx->keterangan;
                $mappedTrx->status = $data->trx->status;
                $mappedTrx->interval = t_cuti::where('id', $data->approval->trx_id)->value('interval');
                $mappedTrx->interval_min = t_cuti::where('id', $data->approval->trx_id)->value('interval_min');
                $mappedTrx->attachment = $data->trx->attachment;
                $mappedTrx->cuti_sisa_panjang = $datas->sisa_cuti_reguler ?? 0;
                $mappedTrx->cuti_sisa_reguler = $datas->sisa_cuti_masa_kerja ?? 0;
                $mappedTrx->cuti_sisa_p24 = $datas->sisa_cuti_p24 ?? 0;
                $mappedTrx->info_cuti = $datas ?? [];

            }
            elseif($data->approval->trx_table === 't_rpd')
            {
                $t_spd = t_spd::leftJoin('m_divisi', 't_spd.m_divisi_id', '=', 'm_divisi.id')
                    ->leftJoin('m_dept', 't_spd.m_dept_id', '=', 'm_dept.id')
                    ->leftJoin('m_lokasi', 't_spd.m_lokasi_tujuan_id', '=', 'm_lokasi.id')
                    ->leftJoin('default_users', 't_spd.m_kary_id', '=', 'default_users.m_kary_id')
                    ->select('t_spd.*', 'm_divisi.nama as nama_divisi', 'm_dept.nama as nama_dept', 'm_lokasi.nama as lokasi_tujuan', 'default_users.name')
                    ->where('t_spd.id', $data->trx->t_spd_id)
                    ->first();
                $pic = m_kary::where('id', $t_spd->m_kary_id)->value('nama_lengkap');
                $mappedTrx->nomor = $data->trx->nomor;
                $mappedTrx->total_biaya_spd = $data->trx->total_biaya_spd;
                $mappedTrx->total_biaya_selisih = $data->trx->total_biaya_selisih;
                $mappedTrx->keterangan = $data->trx->keterangan;
                $mappedTrx->status = $data->trx->status;
                $mappedTrx->tgl_acara_awal = @$t_spd->tgl_acara_awal ?? null;
                $mappedTrx->tgl_acara_akhir = @$t_spd->tgl_acara_akhir ?? null; 
                $mappedTrx->nama_divisi = @$t_spd->nama_divisi ?? null;
                $mappedTrx->nama_dept = @$t_spd->nama_dept ?? null;
                $mappedTrx->lokasi_tujuan = @$t_spd->lokasi_tujuan ?? null;
                $mappedTrx->pic = @$pic ?? @$t_spd->name ?? null;
                $mappedTrx->interval = @$t_spd->interval ?? 0;
                $mappedTrx->kegiatan = @$t_spd->kegiatan ?? null;
                $mappedTrx->catatan_kend = @$t_spd->catatan_kend ?? null;
                $mappedTrx->t_rpd_det = t_rpd_det::leftJoin('m_general', 't_rpd_det.tipe_spd_id', '=', 'm_general.id')
                                        ->select('t_rpd_det.*', 'm_general.value as tipe_spd')
                                        ->where('t_rpd_det.t_rpd_id', $data->approval->trx_id)
                                        ->get() ?? [];
            }
            elseif($data->approval->trx_table === 't_evaluasi_pelatihan')
            {
                $eval = t_evaluasi_pelatihan::find($data->approval->trx_id);
                $prog = $eval && $eval->m_prog_pelatihan_id ? m_prog_pelatihan::find($eval->m_prog_pelatihan_id) : null;
                $mappedTrx->nomor = $eval ? $eval->kode : ($data->trx->kode ?? '-');
                $mappedTrx->tanggal = $eval ? $eval->tanggal : date('Y-m-d');
                $mappedTrx->tema_pelatihan = $prog ? $prog->tema_pelatihan : '-';
                $mappedTrx->keterangan = 'Pengisian Evaluasi Pelatihan';
                $mappedTrx->status = $eval ? $eval->status : 'DRAFT';
            }
            elseif($data->approval->trx_table === 't_hasil_tes')
            {
                $hasil = \DB::table('t_hasil_tes')->where('id', $data->approval->trx_id)->first();
                $pelamar = $hasil && $hasil->t_pelamar_id ? \DB::table('t_pelamar')->where('id', $hasil->t_pelamar_id)->first() : null;
                $loker = $hasil && $hasil->t_loker_id ? \DB::table('t_loker')->where('id', $hasil->t_loker_id)->first() : null;
                $tahapan = $hasil && $hasil->tahapan_id ? \DB::table('m_general')->where('id', $hasil->tahapan_id)->value('value') : '-';

                $mappedTrx->nomor = $hasil ? $hasil->nomor : ($data->trx->nomor ?? '-');
                $mappedTrx->tanggal = $data->approval->trx_date ?? date('Y-m-d');
                $mappedTrx->nama_pelamar = $pelamar ? trim(($pelamar->nama_depan ?? '') . ' ' . ($pelamar->nama_belakang ?? '')) : '-';
                $mappedTrx->loker = $loker ? $loker->title : '-';
                $mappedTrx->tahapan = $tahapan;
                $mappedTrx->keterangan = "Hasil Tes Pelamar: " . ($pelamar ? $pelamar->nama_depan : '-') . " (" . ($loker ? $loker->title : '-') . ")";
                $mappedTrx->status = $hasil ? $hasil->status : 'PROSES';
                $mappedTrx->details = \DB::table('t_hasil_tes_det')->where('t_hasil_tes_id', $data->approval->trx_id)->get();
            }
            elseif($data->approval->trx_table === 't_req_recruitment')
            {
                $reqRec = \DB::table('t_req_recruitment')->where('id', $data->approval->trx_id)->first();
                $mappedTrx->nomor = $reqRec ? $reqRec->nomor : ($data->trx->nomor ?? '-');
                $mappedTrx->tanggal = $data->approval->trx_date ?? date('Y-m-d');
                $mappedTrx->keterangan = $reqRec ? ($reqRec->keterangan ?? 'Permintaan Tenaga Kerja') : '-';
                $mappedTrx->status = $reqRec ? $reqRec->status : 'IN APPROVAL';
            }
            elseif($data->approval->trx_table === 't_loker')
            {
                $loker = \DB::table('t_loker')->where('id', $data->approval->trx_id)->first();
                $mappedTrx->nomor = $loker ? $loker->nomor : ($data->trx->nomor ?? '-');
                $mappedTrx->tanggal = $data->approval->trx_date ?? date('Y-m-d');
                $mappedTrx->keterangan = $loker ? ($loker->title ?? 'Lowongan Pekerjaan') : '-';
                $mappedTrx->status = $loker ? $loker->status : 'PROGRESS';
            }
            else{
                $mappedTrx->nomor = $data->trx->nomor ?? '-';
                $mappedTrx->tanggal = $data->trx->tanggal ?? date('Y-m-d');
                $mappedTrx->jam_mulai = $data->trx->jam_mulai ?? null;
                $mappedTrx->jam_selesai = $data->trx->jam_selesai ?? null;
                $mappedTrx->no_doc = $data->trx->no_doc ?? null;
                $mappedTrx->doc = $data->trx->doc ?? null;
                $mappedTrx->keterangan = $data->trx->keterangan ?? '-';
                $mappedTrx->status = $data->trx->status ?? '-';
                $mappedTrx->nama_pic = isset($data->trx->pic_id) ? default_users::where('id', $data->trx->pic_id)->value('name') : null;
                $mappedTrx->interval_min = \DB::table('t_lembur')->where('id', $data->approval->trx_id)->value('interval_min') ?? 0;
            }
            $data->trx = $mappedTrx;
        }
        return $this->helper->customResponse("OK", 200, $data);
    }

    public function custom_log()
    {
        $conf = [
            'trx_id' => 1,
            'trx_table' => $this->getTable()
        ];
        $data = $this->helper->approvalLog($conf);
        return response($data);
    }

    public function custom_progressing($req)
    {
        \DB::beginTransaction();

        try {
            $conf = [
                "app_id" => $req->id,
                "app_type" => $req->type, // APPROVED, REVISED, REJECTED,
                "app_note" => $req->note, // alasan approve
            ];
            $datas = generate_approval::where('id', $req->id)->first();

            if (!$datas) {
                return $this->helper->customResponse('errors', 404, "Data not found");
            }

            $cek = \DB::table($datas['trx_table'])->where('id', $datas['trx_id'])->first();
            if($cek->status === 'REJECTED' || $cek->status === 'REVISED'){
                return $this->helper->customResponse('Data Sudah Dalam Status Rejected atau Revised , Harap Ulangi atau Perbaiki Pengajuan', 422);
            }

            $app = $this->helper->approvalProgress($conf);
            if ($app->status) {
                $data = \DB::table($datas['trx_table'])->where('id',$app->trx_id);
                if ($app->finish) {
                    $targetStatus = (in_array($datas['trx_table'], ['m_standart_gaji_harian', 't_final_gaji']) && $req->type === 'APPROVED') ? 'POSTED' : $req->type;
                    $data->update([
                        "status" => $targetStatus,
                    ]);
                } else {
                    if($req->type != 'APPROVED'){                        
                        $data->update([
                            "status" => $req->type,
                        ]);
                    }else{
                        $data->update([
                            "status" => 'IN APPROVAL',
                        ]);
                    }
                }

                // Auto-sync pemotongan sisa cuti jika transaksi approval adalah cuti (t_cuti)
                if ($datas['trx_table'] === 't_cuti') {
                    try {
                        $trxCuti = \DB::table('t_cuti')->where('id', $app->trx_id)->first();
                        if ($trxCuti && !empty($trxCuti->m_kary_id)) {
                            \App\Models\CustomModels\m_kary::syncSisaCuti($trxCuti->m_kary_id);
                        }
                    } catch (\Throwable $e) {
                        \Log::error("Error sync sisa cuti in generate_approval: " . $e->getMessage());
                    }
                }
            }

            \DB::commit();

            return $this->helper->customResponse("Proses approval berhasil");
        } catch (\Exception $e) {
            \DB::rollback();

            return $this->helper->responseCatch($e);

        }
    }

    public function public_tes_object()
    {
        return $this->helper->customResponse('OK',200,[
            'nomor' => 'CT-231213-00000136',
            'tanggal' => '13/12/2023',
            'alasan' => 'Sakit',
            'tipe' => 'Cuti Tahunan',
            'status' => 'IN APPROVAL',
            'detail' => [
                [
                    'no' => 1,
                    'tipe' => 'Makan',
                    'biaya' => 50000,
                    'ket' => 'tes'
                ],
                [
                    'no' => 2,
                    'tipe' => 'Lain-lain',
                    'biaya' => 40000,
                    'ket' => 'aaa'
                ],
                [
                    'no' => 3,
                    'tipe' => 'Makan',
                    'biaya' => 20000,
                    'ket' => 'aaa'
                ]
            ]
        ]);
    }
}