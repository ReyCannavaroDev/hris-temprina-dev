<?php

namespace App\Models\BasicModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Traits\ModelTrait;

class m_competency extends Model
{   
    use ModelTrait;

    protected $table    = 'm_competency';
    protected $guarded  = ['id'];
    protected $casts    = ['created_at'=> 'datetime:d-m-Y','updated_at'=>'datetime:d-m-Y'];
    protected $fillable = ["m_posisi_id","desc","is_active","creator_id","last_editor_id","created_at","updated_at","m_branch_id"];

    public $columns     = ["id","m_posisi_id","desc","is_active","creator_id","last_editor_id","created_at","updated_at","m_branch_id"];
    public $columnsFull = ["id:bigint","m_posisi_id:bigint","desc:text","is_active:boolean","creator_id:integer","last_editor_id:integer","created_at:datetime","updated_at:datetime","m_branch_id:bigint"];
    public $rules       = [];
    public $joins       = ["m_posisi.id=m_competency.m_posisi_id","m_branch.id=m_competency.m_branch_id"];
    public $details     = ["m_competency_d"];
    public $heirs       = [];
    public $detailsChild= [];
    public $detailsHeirs= [];
    public $unique      = [];
    public $required    = [""];
    public $createable  = ["m_posisi_id","desc","is_active","creator_id","last_editor_id","created_at","updated_at","m_branch_id"];
    public $updateable  = ["m_posisi_id","desc","is_active","creator_id","last_editor_id","created_at","updated_at","m_branch_id"];
    public $searchable  = ["m_posisi_id","desc","is_active","creator_id","last_editor_id","created_at","updated_at","m_branch_id"];
    public $deleteable  = true;
    public $cascade     = true;
    public $deleteOnUse = false;

    
    public function m_competency_d() :\HasMany
    {
        return $this->hasMany('App\Models\BasicModels\m_competency_d', 'm_competency_id', 'id');
    }
    
    
    public function m_posisi() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_posisi', 'm_posisi_id', 'id');
    }
    public function m_branch() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_branch', 'm_branch_id', 'id');
    }
}
