<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de capacitaciones para el trabajo.
 *
 * Cada alumno elige una capacitación y las materias pueden estar asociadas a ella.
 */
class Capacitacion extends Model
{
    protected $table = 'capacitaciones';
    protected $primaryKey = 'id_capacitacion';
    public $timestamps = false;

    protected $fillable = ['nombre', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
