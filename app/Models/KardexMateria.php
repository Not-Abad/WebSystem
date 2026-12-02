<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón del kardex: la situación de un alumno en una materia.
 *
 * Registra si la materia está cursada, en alguna ronda de recursamiento
 * (R1-R4), aprobada en recursamiento o en baja temporal, junto con la
 * calificación final.
 */
class KardexMateria extends Model
{
    /** Materia cursada y aprobada en su primera oportunidad. */
    public const CURSADA = 'cursada';
    /** Primera ronda de recursamiento. */
    public const R1 = 'r1';
    /** Segunda ronda de recursamiento. */
    public const R2 = 'r2';
    /** Tercera ronda de recursamiento. */
    public const R3 = 'r3';
    /** Cuarta ronda (máxima) de recursamiento. */
    public const R4 = 'r4';
    /** Materia aprobada durante alguna ronda de recursamiento. */
    public const APROBADA_R = 'aprobada_r';
    /** Materia en baja temporal. */
    public const BAJA_TEMPORAL = 'baja_temporal';

    protected $table = 'kardex_materias';
    protected $primaryKey = 'id_kardex';

    protected $fillable = [
        'id_alumno',
        'id_materia',
        'id_plan',
        'semestre',
        'estatus',
        'calificacion_final',
        'fecha_finalizacion',
        'id_grupo',
    ];

    protected $casts = [
        'semestre' => 'integer',
        'calificacion_final' => 'float',
        'fecha_finalizacion' => 'date:Y-m-d',
    ];

    /** Alumno al que pertenece el renglón del kardex. */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    /** Materia registrada en el kardex. */
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia', 'id_materia');
    }

    /** Plan de estudios con el que se cursó la materia. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    /** Grupo en el que se cursó la materia. */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    /**
     * Estatus que cuentan como materia aprobada.
     *
     * @return array<int, string>
     */
    public static function estatusAprobados(): array
    {
        return [self::CURSADA, self::APROBADA_R];
    }

    /** Número de ronda (1-4) si el estatus es R1-R4; null en otro caso. */
    public function rondaActual(): ?int
    {
        if (preg_match('/^r([1-4])$/', (string) $this->estatus, $coincidencia) === 1) {
            return (int) $coincidencia[1];
        }

        return null;
    }

    /** Etiqueta legible del estatus para la interfaz. */
    public function etiquetaEstatus(): string
    {
        return match ($this->estatus) {
            self::CURSADA => 'Cursada',
            self::R1 => 'R1',
            self::R2 => 'R2',
            self::R3 => 'R3',
            self::R4 => 'R4',
            self::APROBADA_R => 'Aprobada en R',
            self::BAJA_TEMPORAL => 'Baja temporal',
            default => 'Sin cursar',
        };
    }
}
