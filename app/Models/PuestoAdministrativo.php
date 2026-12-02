<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de puestos administrativos.
 *
 * Se asigna a los administradores para identificar el cargo que desempeñan.
 */
class PuestoAdministrativo extends Model
{
    protected $table = 'puestos_administrativos';
    protected $primaryKey = 'id_puesto';
    public $timestamps = false;

    protected $fillable = ['nombre'];
}
