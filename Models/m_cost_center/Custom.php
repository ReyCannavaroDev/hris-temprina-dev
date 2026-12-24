<?php

namespace App\Models\CustomModels;

class m_cost_center extends \App\Models\BasicModels\m_cost_center
{    
    public function __construct()
    {
        parent::__construct();
        $this->details = ["m_cost_center_d"];
    }
    
    public $fileColumns    = [ /*file_column*/ ];

    public $createAdditionalData = ["creator_id"=>"auth:id"];
    public $updateAdditionalData = ["last_editor_id"=>"auth:id"];
    public $details = ["m_cost_center_d"];

    public function m_cost_center_d()
    {
        return $this->hasMany(\App\Models\CustomModels\m_cost_center_d::class, 'm_cost_center_id', 'id');
    }

    public function createBefore($model, $arrayData, $metaData, $id = null)
    {
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? []);
        $this->details = (!empty($details) && is_array($details)) ? ["m_cost_center_d"] : [];

        return [
            "model" => $model,
            "data"  => $arrayData,
        ];
    }

    public function updateBefore( $model, $arrayData, $metaData, $id=null )
    {
        $req = app()->request;
        $details = $req->input('m_cost_center_d', $req->m_cost_center_d ?? []);
        if (!empty($details) && is_array($details)) {
            $this->details = ["m_cost_center_d"];
        } else {
            if (!empty($id)) {
                \DB::table('m_cost_center_d')->where('m_cost_center_id', $id)->delete();
            }
            $this->details = [];
        }

        $newArrayData  = array_merge( $arrayData,[] );
        return [
            "model"  => $model,
            "data"   => $newArrayData,
            // "errors" => ['error1']
        ];
    }

    public function onRetrieved($model)
    {
        if (!empty($model->id)) {
            $details = \DB::table('m_cost_center_d')
                ->where('m_cost_center_id', $model->id)
                ->orderBy('id', 'asc')
                ->get();
            $model->setRelation('m_cost_center_d', $details);
        }
    }

    public function transformRowData(array $row)
    {
        $id = $row['this.id'] ?? $row['id'] ?? null;
        if ($id && (!isset($row['m_cost_center_d']) || empty($row['m_cost_center_d']))) {
            $details = \DB::table('m_cost_center_d')
                ->where('m_cost_center_id', $id)
                ->orderBy('id', 'asc')
                ->get();
            $row['m_cost_center_d'] = json_decode(json_encode($details), true) ?? [];
        }
        return $row;
    }
    
}