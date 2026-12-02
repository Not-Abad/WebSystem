<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivote del vínculo tutor-alumno.
 *
 * Es la fuente de verdad de la relación (no la columna alumnos.id_tutor) y
 * admite como máximo 3 tutores por alumno.
 */
class AlumnoTutor extends Pivot
{
    /** Límite de tutores que puede tener un mismo alumno. */
    public const MAXIMO_TUTORES_POR_ALUMNO = 3;

    protected $table = 'alumno_tutores';
    protected $primaryKey = 'id_alumno_tutor';
    public $incrementing = true;

    protected $fillable = [
        'id_alumno',
        'id_tutor',
    ];

    /** Alumno del vínculo. */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    /** Tutor del vínculo. */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'id_tutor', 'id_tutor');
    }
}
