<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Materia del plan de estudios.
 *
 * Puede ser de tronco común o estar asociada a una capacitación o área
 * propedéutica; las clases se generan a partir de ella.
 */
class Materia extends Model
{
    protected $table = 'materias';
    protected $primaryKey = 'id_materia';
    public $timestamps = false;

    protected $fillable = [
        'id_plan',
        'id_semestre',
        'id_capacitacion',
        'id_area_propedeutica',
        'clave',
        'nombre',
        'tipo_materia',
        'es_tronco_comun',
        'horas_semana',
        'descripcion',
        'objetivo',
        'programa_pdf_ruta',
        'is_active',
    ];

    protected $casts = [
        'horas_semana' => 'integer',
        'es_tronco_comun' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** Plan de estudios al que pertenece la materia. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    /** Semestre en el que se cursa la materia. */
    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }

    /** Capacitación a la que pertenece la materia, si aplica. */
    public function capacitacion(): BelongsTo
    {
        return $this->belongsTo(Capacitacion::class, 'id_capacitacion', 'id_capacitacion');
    }

    /** Área propedéutica a la que pertenece la materia, si aplica. */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaPropedeutica::class, 'id_area_propedeutica', 'id_area_propedeutica');
    }

    /** Clases generadas a partir de esta materia. */
    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class, 'id_materia', 'id_materia');
    }

    /** Docentes calificados/asignados para impartir esta materia. */
    public function docentes(): BelongsToMany
    {
        return $this->belongsToMany(Docente::class, 'materia_docente', 'id_materia', 'id_docente');
    }

    /** Etiqueta legible de la materia (clave y nombre). */
    public function etiqueta(): string
    {
        return trim($this->clave.' · '.$this->nombre);
    }
}
