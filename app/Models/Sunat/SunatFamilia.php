<?php

namespace App\Models\Sunat;

use Illuminate\Database\Eloquent\Model;
use Hyn\Tenancy\Traits\UsesSystemConnection;

class SunatFamilia extends Model
{
    use UsesSystemConnection;    
    protected $table = "sunat_familias";    

    public function segmento()
    {
        return $this->belongsTo(SunatSegmento::class, 'segmento_id', 'id');
    }

    public function clases()
    {
        return $this->hasMany(SunatClase::class, 'familia_id', 'id');
    }
}
