<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de áreas propedéuticas.
 *
 * Define la orientación de bachillerato que puede elegir el alumno y a la que
 * se asocian grupos y materias.
 */
class AreaPropedeutica extends Model
{
    protected $table = 'areas_propedeuticas';
    protected $primaryKey = 'id_area_propedeutica';
    public $timestamps = false;

    protected $fillable = ['nombre', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
