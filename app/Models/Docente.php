<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perfil de docente.
 *
 * Contiene sus datos personales, formación académica y adscripción; se vincula
 * con las clases que imparte y con las exportaciones de REINCO que genera.
 */
class Docente extends Model
{
    protected $table = 'docentes';
    protected $primaryKey = 'id_docente';

    protected $fillable = [
        'id_usuario',
        'id_capacitacion',
        'id_area_propedeutica',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'curp',
        'rfc',
        'matricula_rfc',
        'correo_institucional',
        'horas_semanales',
        'licenciatura',
        'especialidad',
        'maestria',
        'doctorado',
        'numero_personal_sep',
        'contacto',
        'nombramiento',
        'categoria',
        'plaza',
        'sindicato',
        'titulo',
        'cedula_profesional',
        'foto_perfil_ruta',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'horas_semanales' => 'integer',
    ];

    /**
     * Los perfiles anteriores guardaban el RFC en matricula_rfc.
     *
     * Si el campo rfc está vacío se usa matricula_rfc como respaldo.
     */
    public function getRfcAttribute(?string $value): string
    {
        return mb_strtoupper(trim((string) ($value ?: $this->matricula_rfc)));
    }

    /**
     * Formación académica del docente en líneas legibles.
     *
     * @return array<int, string>
     */
    public function formacionAcademica(): array
    {
        return array_values(array_filter([
            $this->licenciatura ? 'Licenciatura: '.$this->licenciatura : null,
            $this->especialidad ? 'Especialidad: '.$this->especialidad : null,
            $this->maestria ? 'Maestría: '.$this->maestria : null,
            $this->doctorado ? 'Doctorado: '.$this->doctorado : null,
        ]));
    }

    /** Usuario de acceso del docente. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }

    /** Capacitación asociada al docente, si aplica. */
    public function capacitacion(): BelongsTo
    {
        return $this->belongsTo(Capacitacion::class, 'id_capacitacion', 'id_capacitacion');
    }

    /** Área propedéutica en la que se desempeña el docente, si aplica. */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaPropedeutica::class, 'id_area_propedeutica', 'id_area_propedeutica');
    }

    /** Clases que imparte el docente. */
    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class, 'id_docente', 'id_docente');
    }

    /** Materias del catálogo que este docente puede impartir. */
    public function materiasCalificadas(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'materia_docente', 'id_docente', 'id_materia');
    }

    /** Bloques del horario de trabajo semanal del docente. */
    public function horarioTrabajo(): HasMany
    {
        return $this->hasMany(HorarioTrabajoDocente::class, 'id_docente', 'id_docente');
    }

    /** Exportaciones de REINCO generadas por el docente. */
    public function reincoExportaciones(): HasMany
    {
        return $this->hasMany(ReincoExportacion::class, 'id_docente', 'id_docente');
    }

    /** Nombre completo del docente listo para mostrar. */
    public function nombreCompleto(): string
    {
        return trim($this->nombre.' '.$this->apellido_paterno.' '.$this->apellido_materno);
    }

    /** URL pública de la foto de perfil, o null si no tiene. */
    public function fotoPerfilUrl(): ?string
    {
        $ruta = trim((string) $this->foto_perfil_ruta);

        return $ruta !== '' ? asset('storage/'.$ruta) : null;
    }
}
