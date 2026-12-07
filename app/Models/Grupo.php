<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grupo escolar de un plan de estudios.
 *
 * Agrupa alumnos y clases; puede tener area propedeutica, cupo maximo y una
 * fecha de conclusion que se procesa automaticamente al vencer.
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
        'habilitado',
        'vencimiento_procesado_at',
    ];

    protected $casts = [
        'cupo_maximo' => 'integer',
        'habilitado' => 'boolean',
        'fecha_conclusion' => 'date:Y-m-d',
        // Marca de cuando se ejecuto el proceso automatico de vencimiento del grupo.
        'vencimiento_procesado_at' => 'datetime',
    ];

    /** Area propedeutica del grupo, si aplica. */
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

    /** Clases asignadas al grupo. */
    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class, 'id_grupo', 'id_grupo');
    }

    /** Alumnos inscritos en el grupo. */
    public function alumnos(): HasMany
    {
        return $this->hasMany(Alumno::class, 'id_grupo', 'id_grupo');
    }

    /**
     * Etiqueta legible del grupo (nombre y, si aplica, area propedeutica).
     */
    public function etiqueta(): string
    {
        $nombre = (string) $this->nombre;
        if ($this->relationLoaded('area') ? $this->area : $this->area()->exists()) {
            $area = $this->relationLoaded('area') ? $this->area?->nombre : $this->area()->value('nombre');

            return $nombre.' de '.$area;
        }

        $semestre = $this->relationLoaded('semestre')
            ? $this->semestre?->numero_semestre
            : $this->semestre()->value('numero_semestre');

        return $nombre.' - '.($semestre ? $semestre.'o. semestre' : 'Sin semestre');
    }

    /**
     * Temporada academica derivada del semestre (regla institucional).
     */
    public function temporada(): ?string
    {
        $numero = $this->relationLoaded('semestre')
            ? $this->semestre?->numero_semestre
            : $this->semestre()->value('numero_semestre');

        if (! $numero) {
            return null;
        }

        return ((int) $numero % 2) === 1 ? 'AGO_ENE' : 'FEB_JUL';
    }

    public static function etiquetaTemporada(?string $temporada): string
    {
        return match ($temporada) {
            'AGO_ENE' => 'Agosto-Enero (1.o, 3.o, 5.o)',
            'FEB_JUL' => 'Febrero-Julio (2.o, 4.o, 6.o)',
            default => 'Sin temporada',
        };
    }
}
