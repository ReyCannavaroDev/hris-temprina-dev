<?php

namespace App\Models\BasicModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Traits\ModelTrait;

class m_competency_d extends Model
{   
    use ModelTrait;

    protected $table    = 'm_competency_d';
    protected $guarded  = ['id'];
    protected $casts    = ['created_at'=> 'datetime:d-m-Y','updated_at'=>'datetime:d-m-Y'];
    protected $fillable = ["m_competency_id","competency","is_active","creator_id","last_editor_id","created_at","updated_at","m_kompetensi_kamus_id","level_standar"];

    public $columns     = ["id","m_competency_id","competency","is_active","creator_id","last_editor_id","created_at","updated_at","m_kompetensi_kamus_id","level_standar"];
    public $columnsFull = ["id:bigint","m_competency_id:bigint","competency:text","is_active:boolean","creator_id:integer","last_editor_id:integer","created_at:datetime","updated_at:datetime","m_kompetensi_kamus_id:bigint","level_standar:integer"];
    public $rules       = [];
    public $joins       = ["m_competency.id=m_competency_d.m_competency_id","m_kompetensi_kamus.id=m_competency_d.m_kompetensi_kamus_id"];
    public $details     = [];
    public $heirs       = [];
    public $detailsChild= [];
    public $detailsHeirs= [];
    public $unique      = [];
    public $required    = [""];
    public $createable  = ["m_competency_id","competency","is_active","creator_id","last_editor_id","created_at","updated_at","m_kompetensi_kamus_id","level_standar"];
    public $updateable  = ["m_competency_id","competency","is_active","creator_id","last_editor_id","created_at","updated_at","m_kompetensi_kamus_id","level_standar"];
    public $searchable  = ["m_competency_id","competency","is_active","creator_id","last_editor_id","created_at","updated_at","m_kompetensi_kamus_id","level_standar"];
    public $deleteable  = true;
    public $cascade     = true;
    public $deleteOnUse = false;

    
    
    
    public function m_competency() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_competency', 'm_competency_id', 'id');
    }
    public function m_kompetensi_kamus() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_kompetensi_kamus', 'm_kompetensi_kamus_id', 'id');
    }
}
