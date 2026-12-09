<?php

namespace App\Models\Sunat;

use Illuminate\Database\Eloquent\Model;
use Hyn\Tenancy\Traits\UsesSystemConnection;

class SunatClase extends Model
{
    use UsesSystemConnection;
    protected $table = "sunat_clases";

    public function familia()
    {
        return $this->belongsTo(SunatFamilia::class, 'familia_id', 'id');
    }

    public function productos()
    {
        return $this->hasMany(SunatProducto::class, 'clase_id', 'id');
    }
}
