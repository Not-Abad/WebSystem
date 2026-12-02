<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Horario semanal de una clase.
 *
 * Indica día, hora de inicio y fin, y el aula o salón donde se imparte.
 */
class Horario extends Model
{
    protected $table = 'horarios';
    protected $primaryKey = 'id_horario';
    public $timestamps = false;

    protected $fillable = [
        'id_clase',
        'dia_semana',
        'hora_inicio',
        'hora_fin',
        'aula',
        'id_salon',
    ];

    /** Clase a la que pertenece el horario. */
    public function clase(): BelongsTo
    {
        return $this->belongsTo(Clase::class, 'id_clase', 'id_clase');
    }

    /** Salón asignado, si se registró como catálogo. */
    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'id_salon', 'id_salon');
    }
}
