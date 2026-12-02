<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\EstadoAlumno;
use Illuminate\Support\Facades\Auth;

/**
 * Perfil ("Mis datos") del alumno autenticado.
 *
 * Responsabilidad: cargar el expediente del alumno y sus relaciones escolares
 * (grupo, plan, semestre, tutor) para mostrarlos en modo solo lectura.
 */
class PerfilController extends Controller
{
    /**
     * Obtiene el alumno del usuario en sesión y valida que el expediente siga activo.
     *
     * Se niega el acceso a la baja definitiva porque el expediente ya está cerrado.
     */
    private function alumno(): Alumno
    {
        $alumno = Auth::user()->alumno()->firstOrFail();
        abort_unless($alumno->id_estado_alumno !== EstadoAlumno::BAJA_DEFINITIVA, 403, 'Tu expediente no está activo.');

        return $alumno;
    }

    /**
     * Muestra los datos personales y escolares del alumno.
     *
     * Precarga las relaciones que pinta la vista y calcula las iniciales para el
     * avatar. Devuelve la vista del perfil del alumno.
     */
    public function index()
    {
        $alumno = $this->alumno()->load([
            'usuario',
            'estado',
            'grupo.semestre',
            'grupo.plan',
            'plan',
            'semestre',
            'tutor',
            'capacitacion',
            'area',
        ]);

        return view('alumno.perfil.index', [
            'titulo' => 'Mis datos',
            'subtitulo' => 'Consulta tu expediente y tus datos escolares.',
            'icono' => 'fa-id-card',
            'etiqueta' => 'Alumno',
            'alumno' => $alumno,
            'iniciales' => $this->iniciales($alumno->nombreCompleto()),
        ]);
    }

    /**
     * Construye las iniciales del nombre para el avatar.
     *
     * Toma las dos primeras palabras no vacías y usa solo su primera letra.
     */
    private function iniciales(string $nombre): string
    {
        return collect(preg_split('/\s+/', trim($nombre)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn ($palabra) => mb_strtoupper(mb_substr($palabra, 0, 1)))
            ->implode('');
    }
}
