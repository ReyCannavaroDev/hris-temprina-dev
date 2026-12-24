<?php

namespace App\Models\CustomModels;
use App\Cores\Approval;
use App\Cores\Helper;
use App\Cores\Respo;
use Carbon\Carbon;

class t_laporan_pekerjaan extends \App\Models\BasicModels\t_laporan_pekerjaan
{    
    private $helper;
    private $approval;
    public function __construct()
    {
        parent::__construct();
        $this->helper = new Helper();
        $this->approval = new Approval();
        $this->joins = [
            "t_pengajuan_pekerjaan.id=t_laporan_pekerjaan.t_pengajuan_pekerjaan_id",
            "m_branch.id=t_laporan_pekerjaan.m_branch_id",
            "m_kary.id=t_laporan_pekerjaan.request_id",
            "m_kary.id=t_laporan_pekerjaan.pic_id",
            "m_general.id=t_laporan_pekerjaan.jenis_pekerjaan_id",
            "m_divisi.id=t_laporan_pekerjaan.m_divisi_id",
            "m_divisi.id=t_laporan_pekerjaan.m_divisi_pic_id",
        ];
    }

    public function t_pengajuan_pekerjaan(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\t_pengajuan_pekerjaan', 't_pengajuan_pekerjaan_id', 'id');
    }

    public function m_branch(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_branch', 'm_branch_id', 'id');
    }

    public function request(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_kary', 'request_id', 'id');
    }

    public function pic(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_kary', 'pic_id', 'id');
    }

    public function jenis_pekerjaan(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_general', 'jenis_pekerjaan_id', 'id');
    }

    public function m_divisi(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_divisi', 'm_divisi_id', 'id');
    }

    public function m_divisi_pic(): \BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_divisi', 'm_divisi_pic_id', 'id');
    }
    
    public $fileColumns    = [ /*file_column*/ ];

    //public $createAdditionalData = ["creator_id"=>"auth:id"];
    //public $updateAdditionalData = ["last_editor_id"=>"auth:id"];
    public function createBefore( $model, $arrayData, $metaData, $id=null )
    {
      $newArrayData  = array_merge( $arrayData,[
        "creator_id" => auth()->user()->id
      ] );

      return [
          "model"  => $model,
          "data"   => $newArrayData,
          // "errors" => ['error1']
      ];
    }

    public function updateBefore( $model, $arrayData, $metaData, $id=null )
    {
        $existing = $id ? $this->find($id) : null;
        if ($existing && !in_array(strtoupper($existing->status), ['DRAFT', 'REVISED'])) {
            return [
                "model"  => $model,
                "data"   => $arrayData,
                "errors" => ["Data dengan status " . $existing->status . " tidak dapat diubah."]
            ];
        }

        return [
            "model"  => $model,
            "data"   => $arrayData,
        ];
    }

    public function deleteBefore($model, $arrayData, $metaData, $id = null)
    {
        $existing = $id ? $this->find($id) : null;
        if ($existing && strtoupper($existing->status) !== 'DRAFT') {
            return [
                "model"  => $model,
                "data"   => $arrayData,
                "errors" => ["Data dengan status " . $existing->status . " tidak dapat dihapus."]
            ];
        }

        return [
            "model"  => $model,
            "data"   => $arrayData,
        ];
    }

    public function transformRowData(array $row)
    {
        $branchId = $row['m_branch_id'] ?? null;
        $requestId = $row['request_id'] ?? null;
        $picId = $row['pic_id'] ?? null;
        $jenisId = $row['jenis_pekerjaan_id'] ?? null;

        // Fallback ke t_pengajuan_pekerjaan jika id tertentu belum terisi
        if ((empty($branchId) || empty($requestId) || empty($picId) || empty($jenisId)) && !empty($row['t_pengajuan_pekerjaan_id'])) {
            $pengajuan = \DB::table('t_pengajuan_pekerjaan')->where('id', $row['t_pengajuan_pekerjaan_id'])->first();
            if (empty($branchId)) $branchId = $pengajuan->m_branch_id ?? null;
            if (empty($requestId)) $requestId = $pengajuan->request_id ?? null;
            if (empty($picId)) $picId = $pengajuan->pic_id ?? null;
            if (empty($jenisId)) $jenisId = $pengajuan->jenis_pekerjaan_id ?? null;
        }

        $branch = !empty($branchId) ? \DB::table('m_branch')->where('id', $branchId)->first() : null;
        $requestUser = !empty($requestId) ? \DB::table('m_kary')->where('id', $requestId)->first() : null;
        $picUser = !empty($picId) ? \DB::table('m_kary')->where('id', $picId)->first() : null;
        $jenisPekerjaan = !empty($jenisId) ? \DB::table('m_general')->where('id', $jenisId)->first() : null;

        $branchName = $branch->name ?? '-';
        $requestNama = $requestUser->nama_lengkap ?? '-';
        $picNama = $picUser->nama_lengkap ?? '-';
        $jenisPekerjaanNama = $jenisPekerjaan->value ?? '-';

        return array_merge($row, [
            // Cabang
            'm_branch' => $branch ? (array)$branch : null,
            'm_branch.name' => $branchName,
            'branch_name' => $branchName,

            // User / Pemohon
            'request' => $requestUser ? (array)$requestUser : null,
            'request.nama_lengkap' => $requestNama,
            'request_nama' => $requestNama,

            // PIC
            'pic' => $picUser ? (array)$picUser : null,
            'pic.nama_lengkap' => $picNama,
            'pic_nama' => $picNama,

            // Jenis Pekerjaan
            'jenis_pekerjaan' => $jenisPekerjaan ? (array)$jenisPekerjaan : null,
            'jenis_pekerjaan.value' => $jenisPekerjaanNama,
            'jenis_pekerjaan_nama' => $jenisPekerjaanNama,
        ]);
    }
    

    public function custom_send_approval()
    {
        $data = $this->find(req("id"));
        if (!$data) {
            return $this->helper->customResponse(
                "Data laporan pekerjaan tidak ditemukan",
                404
            );
        }

        $target_id = $data->request_id;
        if (empty($target_id) && !empty($data->t_pengajuan_pekerjaan_id)) {
            $target_id = \DB::table('t_pengajuan_pekerjaan')
                ->where('id', $data->t_pengajuan_pekerjaan_id)
                ->value('request_id');
        }

        if (!$target_id) {
            return $this->helper->customResponse(
                "User pemohon (yang mendapat pelayanan) belum dipilih",
                422
            );
        }

        $user_target = default_users::where('m_kary_id', $target_id)
            ->where('is_active', true)
            ->value('id');

        if (!$user_target) {
            return $this->helper->customResponse(
                "Akun user aktif untuk karyawan pemohon (yang mendapat pelayanan) tidak ditemukan",
                422
            );
        }

        $app = $this->createAppTicket(req("id"), $user_target);
        if (!$app) {
            return $this->helper->customResponse(
                "Terjadi kesalahan, coba kembali nanti",
                400
            );
        }

        if (app()->request->header("Source") != "mobile") {
            $spd = t_laporan_pekerjaan::find(req("id"));
            if ($spd) {
                $spd->update([
                    "status" => "IN APPROVAL",
                ]);
            }
        }

        return $this->helper->customResponse(
            "Permintaan approval berhasil dibuat"
        );
    }

    private function createAppTicket($id, $target_id = null)
    {
        $tempId = $id;
        $trx = $this->find($tempId);
        $conf = [
            "app_name" => "APPROVAL LAPORAN PEKERJAAN",
            "trx_id" => $trx->id,
            "trx_table" => $this->getTable(),
            "trx_name" => "Pengajuan Laporan Pekerjaan",
            "form_name" => "t_laporan_pekerjaan",
            "trx_nomor" => $trx->kode,
            "trx_date" => Date("Y-m-d"),
            "trx_creator_id" => $trx->creator_id ?? auth()->user()->id,
            "target_id" => $target_id,
            "force_target" => true,
        ];

        $app = $this->helper->approvalCreateTicket($conf);
        if ($app) {
            return true;
        } else {
            return false;
        }
    }

    public function custom_progress($req)
    {
        // Start a database transaction
        \DB::beginTransaction();

        try {
            $conf = [
                "app_id" => $req->id,
                "app_type" => $req->type, // APPROVED, REVISED, REJECTED,
                "app_note" => $req->note, // alasan approve
                "score" => $req->score,
            ];
            // dd($conf);

            $app = $this->helper->approvalProgress($conf, true);
            if ($app->status) {
                $data = $this->find($app->trx_id);
                if ($app->finish) {
                    $data->update([
                        "status" => $req->type,
                        "score" => $req->score,
                        "catatan_penilaian" => $req->note,
                    ]);
                   
                } else {
                    $data->update([
                        "status" => "IN APPROVAL",
                        "score" => $req->score,
                        "catatan_penilaian" => $req->note,
                    ]);
                }
            }

            \DB::commit();

            return $this->helper->customResponse("Proses approval berhasil");
        } catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_app_detail($req)
    {
        $id = $req->id ?? 1;
        $data = $this->approval->detail($id);
        return $this->helper->customResponse("OK", 200, $data);
    }

    public function custom_app_log($req)
    {
        $conf = [
            "trx_id" => $req->id ?? 0,
            "trx_table" => $this->getTable(),
        ];
        $data = $this->helper->approvalLog($conf);
        return response($data);
    }

    
    public function custom_posted($req)
    {

        \DB::beginTransaction();
        try{

            $data = $this->find($req->id);
            $data->status = 'POSTED';
            $data->save();

         \DB::commit();
         return $this->helper->customResponse("Data berhasil diposting");
        }catch (\Exception $e) {
            \DB::rollback();
            return $this->helper->responseCatch($e);
        }
    }

    public function custom_approveHC()
    {
        $req = app()->request;

        try {
            \DB::beginTransaction();

            $data = $this->find($req->id);

            if (!$data) {
                return $this->helper->customResponse("Data tidak ditemukan", 404);
            }

            $data->update([
                'status' => 'APPROVED'
            ]);

            $log = $this->logHc($data->id);

            \DB::commit();
            return $this->helper->customResponse("Approval berhasil", 200);

        } catch (\Exception $e) {
            \DB::rollBack();

            \Log::error("Error Approve HC: " . $e->getMessage());

            return $this->helper->customResponse(
                "Terjadi kesalahan sistem: " . $e->getMessage(), 
                500
            );
        }
    }

    public function logHc($trxId)
    {
        $prevLog = generate_approval_log::where('trx_id', $trxId)->where('action_type', 'HALF APPROVED');
        if($check = $prevLog->exists()){
            $prev = $prevLog->first();
            $log_insert = generate_approval_log::create([
                'nomor'                     => $prev->nomor,
                'generate_approval_id'      => $prev->id,
                'generate_approval_det_id'  => null,
                'trx_id'                    => $prev->trx_id,
                'trx_table'                 => $prev->trx_table,
                'trx_name'                  => $prev->trx_name,
                'trx_nomor'                 => $prev->trx_nomor,
                'trx_date'                  => $prev->trx_date,
                'form_name'                 => $prev->form_name,
                'trx_creator_id'            => $prev->trx_creator_id,
                'action_type'               => 'APPROVED',
                'action_user_id'            => auth()->user()->id,
                'creator_id'                => auth()->user()->id,
                'action_at'                 => Carbon::now(),
                'action_note'               => 'APPROVED BY HC'
            ]); 
        }
    }    
}