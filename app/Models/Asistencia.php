<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de asistencia de un alumno a una clase en una fecha y parcial.
 *
 * El estatus se guarda como texto usando las constantes de abajo.
 */
class Asistencia extends Model
{
    /** El alumno asistió. */
    public const PRESENTE = 'presente';
    /** El alumno no asistió. */
    public const FALTA = 'falta';
    /** El alumno llegó tarde. */
    public const RETARDO = 'retardo';
    /** La falta fue justificada. */
    public const JUSTIFICADA = 'justificada';

    protected $table = 'asistencias';
    protected $primaryKey = 'id_asistencia';

    protected $fillable = [
        'id_clase',
        'id_alumno',
        'fecha',
        'parcial',
        'estatus',
        'observaciones',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'parcial' => 'integer',
    ];

    /** Clase a la que corresponde la asistencia. */
    public function clase(): BelongsTo
    {
        return $this->belongsTo(Clase::class, 'id_clase', 'id_clase');
    }

    /** Alumno que asistió o faltó. */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }
}
