<?php

namespace App\Models\CustomModels;

class m_cost_center extends \App\Models\BasicModels\m_cost_center
{    
    public function __construct()
    {
        parent::__construct();
        if (app()->request->isMethod('GET')) {
            $this->details = [];
        }
    }
    
    public $fileColumns    = [ /*file_column*/ ];

    public $createAdditionalData = ["creator_id"=>"auth:id"];
    public $updateAdditionalData = ["last_editor_id"=>"auth:id"];
    public $details = [];

    public function m_cost_center_d()
    {
        return $this->hasMany(\App\Models\CustomModels\m_cost_center_d::class, 'm_cost_center_id', 'id');
    }

    private function validateDetails($details): ?array
    {
        if (!is_array($details)) {
            return null;
        }
        foreach ($details as $idx => $row) {
            $divisiId = is_array($row) ? ($row['m_divisi_id'] ?? null) : ($row->m_divisi_id ?? null);
            $levelId  = is_array($row) ? ($row['m_level_posisi_id'] ?? null) : ($row->m_level_posisi_id ?? null);
            if (empty($divisiId) || empty($levelId)) {
                continue;
            }
            if (empty($divisiId) || empty($levelId)) {
                $rowNum = $idx + 1;
                return ["Baris detail ke-{$rowNum}: Divisi dan Level wajib diisi lengkap"];
            }
        }
        return null;
    }

    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        $this->details = [];
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? ($arrayData['m_cost_center_d'] ?? []));
        if ($errors = $this->validateDetails($details)) {
            return [
                "model"  => $model,
                "data"   => $arrayData,
                "errors" => $errors,
            ];
        }

        return [
            "model" => $model,
            "data"  => $arrayData,
        ];
    }

    public function updateBefore( $model, $arrayData, $metaData, $id=null )
    {
        $this->details = [];
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? ($arrayData['m_cost_center_d'] ?? []));
        if ($errors = $this->validateDetails($details)) {
            return [
                "model"  => $model,
                "data"   => $arrayData,
                "errors" => $errors,
            ];
        }

        $newArrayData  = array_merge( $arrayData,[] );
        return [
            "model"  => $model,
            "data"   => $newArrayData,
            // "errors" => ['error1']
        ];
    }

    public function createAfter($model, $arrayData, $metaData, $id = null)
    {
        $realId = is_object($model) ? $model->id : ($model['id'] ?? $id);
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? ($arrayData['m_cost_center_d'] ?? []));
        $this->syncDetails($realId, $details);
        return true;
    }

    public function updateAfter($model, $arrayData, $metaData, $id = null)
    {
        $realId = is_object($model) ? $model->id : ($model['id'] ?? $id);
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? ($arrayData['m_cost_center_d'] ?? []));
        $this->syncDetails($realId, $details);
        return true;
    }

    private function syncDetails($costCenterId, $details)
    {
        if (empty($costCenterId)) {
            return;
        }
        if (!is_array($details)) {
            $details = [];
        }

        \DB::table('m_cost_center_d')->where('m_cost_center_id', $costCenterId)->delete();

        $userId = auth()->user()?->id ?? null;
        $now = \Carbon\Carbon::now();

        foreach ($details as $row) {
            $divisiId = is_array($row) ? ($row['m_divisi_id'] ?? null) : ($row->m_divisi_id ?? null);
            $levelId  = is_array($row) ? ($row['m_level_posisi_id'] ?? null) : ($row->m_level_posisi_id ?? null);

            if (empty($divisiId) || empty($levelId)) {
                continue;
            }

            \DB::table('m_cost_center_d')->insert([
                'm_cost_center_id'  => $costCenterId,
                'm_divisi_id'       => $divisiId,
                'm_level_posisi_id' => $levelId,
                'creator_id'        => $userId,
                'last_editor_id'    => $userId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
        }
    }

    public function transformRowData(array $row)
    {
        $id = $row['this.id'] ?? $row['id'] ?? null;
        if ($id) {
            $details = \DB::table('m_cost_center_d')
                ->where('m_cost_center_id', $id)
                ->orderBy('id', 'asc')
                ->get();
            $row['m_cost_center_d'] = json_decode(json_encode($details), true) ?? [];
        }
        return $row;
    }
    
}