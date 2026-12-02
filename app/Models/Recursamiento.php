<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recursamiento de una materia por un alumno.
 *
 * Cada registro representa una ronda (R1-R4) con su docente, grupo original,
 * estatus y calificación final.
 */
class Recursamiento extends Model
{
    /** Ronda máxima permitida de recursamiento. */
    public const RONDA_MAXIMA = 4;
    /** Calificación mínima para aprobar. */
    public const CALIFICACION_MINIMA_APROBATORIA = 6.0;
    /** Porcentaje máximo de calificación en la primera ronda. */
    public const MAXIMO_PRIMERA_RONDA = 100;
    /** Porcentaje máximo de calificación en rondas posteriores. */
    public const MAXIMO_RONDAS_POSTERIORES = 80;

    /** Recursamiento aún sin resultado. */
    public const PENDIENTE = 'pendiente';
    /** Recursamiento aprobado. */
    public const APROBADA = 'aprobada';
    /** Recursamiento reprobado. */
    public const REPROBADA = 'reprobada';
    /** Recursamiento interrumpido por baja temporal. */
    public const BAJA_TEMPORAL = 'baja_temporal';

    protected $table = 'recursamientos';
    protected $primaryKey = 'id_recursamiento';

    protected $fillable = [
        'id_alumno',
        'id_materia',
        'id_plan',
        'semestre',
        'id_grupo_original',
        'id_docente',
        'ronda',
        'estatus',
        'calificacion_final',
        'fecha_examen',
    ];

    protected $casts = [
        'semestre' => 'integer',
        'ronda' => 'integer',
        'calificacion_final' => 'float',
        'fecha_examen' => 'date:Y-m-d',
    ];

    /** Alumno que recursa. */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    /** Materia recursada. */
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia', 'id_materia');
    }

    /** Plan de estudios de la materia. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    /** Grupo en el que se cursó originalmente la materia. */
    public function grupoOriginal(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo_original', 'id_grupo');
    }

    /** Docente que atiende el recursamiento. */
    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    /** Etiqueta de la ronda (R1, R2, ...). */
    public function etiquetaRonda(): string
    {
        return 'R'.$this->ronda;
    }

    /** Etiqueta legible del estatus. */
    public function etiquetaEstatus(): string
    {
        return [
            self::PENDIENTE => 'Pendiente',
            self::APROBADA => 'Aprobada',
            self::REPROBADA => 'Reprobada',
            self::BAJA_TEMPORAL => 'Baja temporal',
        ][$this->estatus] ?? (string) $this->estatus;
    }

    /**
     * Porcentaje máximo de calificación según la ronda.
     *
     * La primera ronda permite 100% y las posteriores solo 80%.
     */
    public function maximoPorcentaje(): int
    {
        return $this->ronda === 1
            ? self::MAXIMO_PRIMERA_RONDA
            : self::MAXIMO_RONDAS_POSTERIORES;
    }
}
