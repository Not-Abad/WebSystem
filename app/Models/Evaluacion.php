<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Evaluación (parcial) de una clase.
 *
 * Define el tipo, estatus, formato de calificación y fechas de examen o
 * entrega; agrupa los criterios y las aceptaciones correspondientes.
 */
class Evaluacion extends Model
{
    protected $table = 'evaluaciones';
    protected $primaryKey = 'id_evaluacion';

    protected $fillable = [
        'id_clase',
        'parcial',
        'tipo',
        'estatus',
        'formato_calificacion',
        'fecha_examen',
        'fecha_entrega_proyecto',
    ];

    protected $casts = [
        'parcial' => 'integer',
        'fecha_examen' => 'date:Y-m-d',
        'fecha_entrega_proyecto' => 'date:Y-m-d',
    ];

    /** Clase evaluada. */
    public function clase(): BelongsTo
    {
        return $this->belongsTo(Clase::class, 'id_clase', 'id_clase');
    }

    /** Criterios de evaluación que componen este parcial. */
    public function criterios(): HasMany
    {
        return $this->hasMany(CriterioEvaluacion::class, 'id_evaluacion', 'id_evaluacion');
    }

    /** Aceptaciones de criterios registradas para esta evaluación. */
    public function aceptaciones(): HasMany
    {
        return $this->hasMany(AceptacionCriterio::class, 'id_evaluacion', 'id_evaluacion');
    }

    /** Etiqueta legible del parcial (primera, segunda, tercera evaluación, etc.). */
    public function etiqueta(): string
    {
        return match ((int) $this->parcial) {
            1 => 'Primera evaluación',
            2 => 'Segunda evaluación',
            3 => 'Tercera evaluación',
            default => 'Evaluación '.$this->parcial,
        };
    }
}
