<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alumno inscrito en la institución.
 *
 * Es la entidad central del proceso escolar: concentra su grupo, plan de
 * estudios, semestre, estado, capacitación y área propedéutica, además de sus
 * asistencias, calificaciones, kardex y recursamientos.
 */
class Alumno extends Model
{
    protected $table = 'alumnos';
    protected $primaryKey = 'id_alumno';

    protected $fillable = [
        'id_usuario',
        'id_tutor',
        'id_grupo',
        'id_estado_alumno',
        'id_plan',
        'id_semestre',
        'id_capacitacion',
        'id_area_propedeutica',
        'actividad_escolar_apa',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'curp',
        'acta_nacimiento_ruta',
        'boleta_secundaria_ruta',
        'correo',
        'promedio_general',
    ];

    protected $casts = [
        'promedio_general' => 'float',
    ];

    /** Usuario de acceso del alumno. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Tutor principal histórico (columna alumnos.id_tutor).
     *
     * Se conserva por compatibilidad; el vínculo vigente se consulta en tutores().
     */
    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class, 'id_tutor', 'id_tutor');
    }

    /**
     * Tutores vinculados mediante la tabla pivote alumno_tutores.
     *
     * Es la fuente de verdad del vínculo tutor-alumno (máximo 3 tutores).
     *
     * @return BelongsToMany<Tutor, $this>
     */
    public function tutores(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'alumno_tutores', 'id_alumno', 'id_tutor')
            ->using(AlumnoTutor::class)
            ->withTimestamps();
    }

    /** Grupo al que está asignado el alumno. */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    /** Estado escolar actual (preinscrito, activo, baja, graduado, reinscripción, etc.). */
    public function estado(): BelongsTo
    {
        return $this->belongsTo(EstadoAlumno::class, 'id_estado_alumno', 'id_estado_alumno');
    }

    /** Plan de estudios que cursa el alumno. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan', 'id_plan');
    }

    /** Semestre que cursa actualmente. */
    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }

    /** Capacitación para el trabajo elegida por el alumno. */
    public function capacitacion(): BelongsTo
    {
        return $this->belongsTo(Capacitacion::class, 'id_capacitacion', 'id_capacitacion');
    }

    /** Área propedéutica elegida por el alumno. */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaPropedeutica::class, 'id_area_propedeutica', 'id_area_propedeutica');
    }

    /** Registros de asistencia del alumno por clase y fecha. */
    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class, 'id_alumno', 'id_alumno');
    }

    /** Calificaciones obtenidas por criterio de evaluación. */
    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class, 'id_alumno', 'id_alumno');
    }

    /** Aceptaciones de criterios de evaluación firmadas por el alumno. */
    public function aceptacionesCriterios(): HasMany
    {
        return $this->hasMany(AceptacionCriterio::class, 'id_alumno', 'id_alumno');
    }

    /** Historial académico del alumno por materia. */
    public function kardexMaterias(): HasMany
    {
        return $this->hasMany(KardexMateria::class, 'id_alumno', 'id_alumno');
    }

    /** Recursamientos (rondas R1-R4) registrados para el alumno. */
    public function recursamientos(): HasMany
    {
        return $this->hasMany(Recursamiento::class, 'id_alumno', 'id_alumno');
    }

    /** Nombre completo del alumno listo para mostrar. */
    public function nombreCompleto(): string
    {
        return trim($this->nombre.' '.$this->apellido_paterno.' '.$this->apellido_materno);
    }
}
