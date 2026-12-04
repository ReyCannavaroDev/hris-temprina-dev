<?php

namespace App\Models\BasicModels;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Traits\ModelTrait;

class presensi_lokasi extends Model
{   
    use ModelTrait;

    protected $table    = 'presensi_lokasi';
    protected $guarded  = ["id"];
    protected $casts    = [
    "created_at"=> "datetime:d\/m\/Y H:i",
    "updated_at"=> "datetime:d\/m\/Y H:i"
	];
    protected $fillable = ["comp_id","default_user_id","nama","lat","long","is_active","creator_id","last_editor_id","branch_id","ip_address"];

    public $columns     = ["id","comp_id","default_user_id","nama","lat","long","is_active","creator_id","last_editor_id","created_at","updated_at","branch_id","ip_address"];
    public $columnsFull = ["id:bigint","comp_id:bigint","default_user_id:bigint","nama:string:191","lat:float","long:float","is_active:boolean","creator_id:bigint","last_editor_id:bigint","created_at:datetime","updated_at:datetime","branch_id:bigint","ip_address:text"];
    public $rules       = [];
    public $joins       = ["m_comp.id=presensi_lokasi.comp_id","default_users.id=presensi_lokasi.default_user_id","default_users.id=presensi_lokasi.creator_id","default_users.id=presensi_lokasi.last_editor_id","m_branch.id=presensi_lokasi.branch_id"];
    public $details     = [];
    public $heirs       = ["m_kary_d_lokasi","m_kary"];
    public $detailsChild= [];
    public $detailsHeirs= [];
    public $unique      = [];
    public $required    = ["nama","lat","long","is_active"];
    public $createable  = ["comp_id","default_user_id","nama","lat","long","is_active","creator_id","last_editor_id","branch_id","ip_address"];
    public $updateable  = ["comp_id","default_user_id","nama","lat","long","is_active","creator_id","last_editor_id","branch_id","ip_address"];
    public $searchable  = ["id","comp_id","default_user_id","nama","lat","long","is_active","creator_id","last_editor_id","created_at","updated_at","branch_id","ip_address"];
    public $deleteable  = true;
    public $cascade     = true;
    public $deleteOnUse = false;

    
    
    
    public function comp() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_comp', 'comp_id', 'id');
    }
    public function default_user() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\default_users', 'default_user_id', 'id');
    }
    public function creator() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\default_users', 'creator_id', 'id');
    }
    public function last_editor() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\default_users', 'last_editor_id', 'id');
    }
    public function branch() :\BelongsTo
    {
        return $this->belongsTo('App\Models\BasicModels\m_branch', 'branch_id', 'id');
    }
}
