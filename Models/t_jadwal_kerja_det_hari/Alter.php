<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class tjadwalkerjadethari extends Migration
{
    protected $tableName = "t_jadwal_kerja_det_hari";
    
    public function up()
    {
        Schema::table($this->tableName, function (Blueprint $table) {
            if (!Schema::hasColumn($this->tableName, 'desc')) {
                $table->text('desc')->nullable();
            }
        });
    }
}
