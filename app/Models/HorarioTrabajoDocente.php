<?php

namespace App\Models;

use App\Support\HorariosPortal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bloque del horario de trabajo semanal de un docente.
 *
 * Cada fila representa un bloque de clase (d&iacute;a, hora de inicio y fin) en el
 * que el docente est&aacute; disponible para impartir clase. La cuadr&iacute;cula usa
 * los mismos d&iacute;as y bloques que el horario de los alumnos.
 */
class HorarioTrabajoDocente extends Model
{
    protected $table = 'horarios_trabajo_docente';
    protected $primaryKey = 'id_horario_trabajo';

    protected $fillable = [
        'id_docente',
        'dia_semana',
        'hora_inicio',
        'hora_fin',
    ];

    /** Docente al que pertenece el bloque. */
    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    /** Clave &uacute;nica del bloque, con el mismo formato que usa el horario de alumnos. */
    public function clave(): string
    {
        return HorariosPortal::claveCelda(
            $this->dia_semana,
            substr((string) $this->hora_inicio, 0, 8),
            substr((string) $this->hora_fin, 0, 8)
        );
    }
}
