<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Criterio (rubro) de evaluación de una clase para un parcial.
 *
 * Define el nombre del rubro, el tipo de evidencia, su porcentaje y la fecha
 * de entrega; sobre él se capturan las calificaciones de los alumnos.
 */
class CriterioEvaluacion extends Model
{
    protected $table = 'criterios_evaluacion';
    protected $primaryKey = 'id_criterio';
    public $timestamps = false;

    protected $fillable = [
        'id_clase',
        'parcial',
        'id_evaluacion',
        'nombre_rubro',
        'tipo_evidencia',
        'porcentaje',
        'fecha_entrega',
    ];

    protected $casts = [
        'parcial' => 'integer',
        'porcentaje' => 'float',
        'fecha_entrega' => 'date:Y-m-d',
    ];

    /** Clase a la que pertenece el criterio. */
    public function clase(): BelongsTo
    {
        return $this->belongsTo(Clase::class, 'id_clase', 'id_clase');
    }

    /** Evaluación (parcial) en la que se aplica el criterio. */
    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class, 'id_evaluacion', 'id_evaluacion');
    }

    /** Calificaciones capturadas para este criterio. */
    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class, 'id_criterio', 'id_criterio');
    }
}
