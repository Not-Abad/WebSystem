<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grupo escolar de un plan de estudios.
 *
 * Agrupa alumnos y clases; puede tener área propedéutica, cupo máximo y una
 * fecha de conclusión que se procesa automáticamente al vencer.
 */
class Grupo extends Model
{
    protected $table = 'grupos';
    protected $primaryKey = 'id_grupo';
    public $timestamps = false;

    protected $fillable = [
        'id_semestre',
        'id_plan',
        'id_area_propedeutica',
        'nombre',
        'cupo_maximo',
        'fecha_conclusion',
        'vencimiento_procesado_at',
    ];

    protected $casts = [
        'cupo_maximo' => 'integer',
        'fecha_conclusion' => 'date:Y-m-d',
        // Marca de cuándo se ejecutó el proceso automático de vencimiento del grupo.
        'vencimiento_procesado_at' => 'datetime',
    ];

    /** Área propedéutica del grupo, si aplica. */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaPropedeutica::class, 'id_area_propedeutica', 'id_area_propedeutica');
    }

    /** Semestre al que pertenece el grupo. */
    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }

    /** Plan de estudios del grupo. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    /** Clases que se imparten en el grupo. */
    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class, 'id_grupo', 'id_grupo');
    }

    /** Alumnos asignados al grupo. */
    public function alumnos(): HasMany
    {
        return $this->hasMany(Alumno::class, 'id_grupo', 'id_grupo');
    }

    /** Etiqueta legible del grupo con su área o semestre. */
    public function etiqueta(): string
    {
        if ($this->area) {
            return $this->nombre.' de '.$this->area->nombre;
        }

        return $this->nombre.' · '.($this->semestre?->numero_semestre ?? 'Sin semestre');
    }
}
