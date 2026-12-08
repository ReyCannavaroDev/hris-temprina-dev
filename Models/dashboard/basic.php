<?php

namespace App\Models\BasicModels;

use Illuminate\Database\Eloquent\Model;
use App\Traits\ModelTrait;

/**
 * Model tanpa tabel sendiri, hanya wadah endpoint custom dashboard (GET operation/dashboard/{fungsi}).
 * Dibuat manual (bukan hasil generate tabel). Operasi CRUD standar ditolak di CustomModels\dashboard.
 */
class dashboard extends Model
{
    use ModelTrait;

    protected $table    = "dashboard"; // tidak ada tabel fisik; fungsi dashboard memakai query langsung
    protected $guarded  = ["id"];
    protected $fillable = [];

    public $columns     = ["id"];
    public $columnsFull = ["id:bigint"];
    public $rules       = [];
    public $joins       = [];
    public $details     = [];
    public $heirs       = [];
    public $detailsChild= [];
    public $detailsHeirs= [];
    public $unique      = [];
    public $required    = [];
    public $createable  = [];
    public $updateable  = [];
    public $searchable  = [];
    public $deleteable  = false;
    public $cascade     = false;
    public $deleteOnUse = false;
    public $tanpaTabel  = true; // tampil di sidebar editor walau tanpa file migrasi (lihat LaradevController::modelTanpaTabel)
}
