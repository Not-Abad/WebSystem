<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aceptación de los criterios de evaluación de una clase por parte de un alumno.
 *
 * Funciona como evidencia de que el alumno conoció los rubros y porcentajes
 * antes de ser evaluado; se guarda por evaluación (parcial) y clase.
 */
class AceptacionCriterio extends Model
{
    protected $table = 'aceptaciones_criterios';
    protected $primaryKey = 'id_aceptacion';

    protected $fillable = [
        'id_alumno',
        'id_clase',
        'id_evaluacion',
        'criterios',
        'fecha_aceptacion',
    ];

    protected $casts = [
        // Copia de los criterios vigentes al momento de aceptar (se guardan como JSON).
        'criterios' => 'array',
        'fecha_aceptacion' => 'datetime',
    ];

    /** Alumno que aceptó los criterios. */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    /** Clase a la que pertenecen los criterios aceptados. */
    public function clase(): BelongsTo
    {
        return $this->belongsTo(Clase::class, 'id_clase', 'id_clase');
    }

    /** Evaluación (parcial) sobre la que se realizó la aceptación. */
    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class, 'id_evaluacion', 'id_evaluacion');
    }
}
