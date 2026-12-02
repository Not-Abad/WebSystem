<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de estados escolares del alumno.
 *
 * Los valores de las constantes se usan en toda la aplicación para filtrar
 * alumnos activos y disparar procesos de reinscripción o egreso.
 */
class EstadoAlumno extends Model
{
    /** Alumno con solicitud de ingreso, aún no inscrito. */
    public const PREINSCRITO = 1;
    /** Alumno inscrito y cursando. */
    public const ACTIVO = 2;
    /** Baja temporal: el alumno puede reincorporarse. */
    public const BAJA_TEMPORAL = 3;
    /** Baja definitiva: el alumno no continúa sus estudios. */
    public const BAJA_DEFINITIVA = 4;
    /** Alumno que concluyó su plan de estudios. */
    public const GRADUADO = 5;
    /** Alumno que debe reinscribirse para continuar. */
    public const REINSCRIPCION = 6;

    protected $table = 'estados_alumno';
    protected $primaryKey = 'id_estado_alumno';
    public $timestamps = false;

    protected $fillable = ['nombre'];
}
