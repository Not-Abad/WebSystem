<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cat?logo de semestres acad?micos.
 *
 * Representa los semestres 1-6 del plan y sirve para agrupar materias,
 * grupos y ret?cula del kardex.
 */
class Semestre extends Model
{
    protected $table = 'semestres';
    protected $primaryKey = 'id_semestre';
    public $timestamps = false;

    protected $fillable = ['numero_semestre', 'nombre'];

    public function nombreCompleto(): string
    {
        return $this->numero_semestre.'. '.$this->nombre;
    }
}
