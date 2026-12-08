<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Plantilla reutilizable de horario.
 *
 * Guarda la distribución de celdas (materia/docente/salón/día/bloque) para
 * precargarla al habilitar un grupo del mismo plan/semestre/área.
 */
class PlantillaHorario extends Model
{
    protected $table = 'plantillas_horario';
    protected $primaryKey = 'id_plantilla_horario';

    protected $fillable = [
        'nombre',
        'id_plan',
        'id_semestre',
        'id_area_propedeutica',
        'id_grupo',
        'celdas_json',
        'creado_por',
    ];

    protected $casts = [
        'celdas_json' => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaPropedeutica::class, 'id_area_propedeutica', 'id_area_propedeutica');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function celdas(): array
    {
        $celdas = $this->celdas_json;

        return is_array($celdas) ? array_values($celdas) : [];
    }
}
