<?php

namespace App\Models\CustomModels;

class t_kbs extends \App\Models\BasicModels\t_kbs
{    
    private $helper;
    public function __construct()
    {
        parent::__construct();
        $this->helper = getCore("Helper");

    }
    
    public $fileColumns    = [ /*file_column*/ ];
    public $joins       = ["m_kary.id=t_kbs.m_kary_id"];

    //public $createAdditionalData = ["creator_id"=>"auth:id"];
    //public $updateAdditionalData = ["last_editor_id"=>"auth:id"];

    public function m_kary() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_kary', 'm_kary_id', 'id');
    }

    public function createBefore( $model, $arrayData, $metaData, $id=null )
    {
      $newArrayData  = array_merge( $arrayData,[
        "nomor" => $this->helper->generateNomor("KODE KBS"),
      ] );
      
      return [
          "model"  => $model,
          "data"   => $newArrayData,
          // "errors" => ['error1']
      ];
    }

    public function scoperespo($model)
    {
        $bersih = function ($v) {
            return (empty($v) || in_array($v, ['null', 'undefined', '[object Object]'], true)) ? null : $v;
        };
        $m_subcomp_id = $bersih(request('m_subcomp_id'));
        $m_branch_id  = $bersih(request('m_branch_id'));

        $authUser = auth()->user();
        $osId = $bersih(request('m_os_id')) ?: ($authUser->m_os_id ?? null);
        if (!$osId && $authUser && !empty($authUser->m_kary_id)) {
            $osId = \DB::table('m_kary')->where('id', $authUser->m_kary_id)->value('m_company_outsourcing_id');
        }

        if (!$m_subcomp_id && !$m_branch_id && empty($osId)) {
            return $model;
        }

        return $model->whereExists(function ($q) use ($m_subcomp_id, $m_branch_id, $osId) {
            $q->select(\DB::raw(1))
              ->from('m_kary as mk_respo')
              ->whereColumn('mk_respo.id', 't_kbs.m_kary_id')
              ->when($m_subcomp_id, function ($sub) use ($m_subcomp_id) {
                  is_array($m_subcomp_id)
                      ? $sub->whereIn('mk_respo.m_subcomp_id', $m_subcomp_id)
                      : $sub->where('mk_respo.m_subcomp_id', $m_subcomp_id);
              })
              ->when($m_branch_id, function ($sub) use ($m_branch_id) {
                  is_array($m_branch_id)
                      ? $sub->whereIn('mk_respo.m_branch_id', $m_branch_id)
                      : $sub->where('mk_respo.m_branch_id', $m_branch_id);
              })
              ->when(!empty($osId), function ($sub) use ($osId) {
                  $sub->where('mk_respo.m_company_outsourcing_id', $osId);
              });
        });
    }
}