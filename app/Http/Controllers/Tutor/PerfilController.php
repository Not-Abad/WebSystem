<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Models\Tutor;
use Illuminate\Support\Facades\Auth;

/**
 * Perfil ("Mis datos") del tutor autenticado.
 *
 * Responsabilidad: mostrar la información personal y de contacto del tutor,
 * junto con el número de alumnos que tiene vinculados.
 */
class PerfilController extends Controller
{
    /**
     * Obtiene el perfil de tutor del usuario en sesión.
     *
     * Un usuario sin perfil de tutor no puede entrar a este módulo, por eso se
     * responde 403 en lugar de dejar pasar valores nulos a la vista.
     */
    private function tutorAutenticado(): Tutor
    {
        $tutor = Auth::user()?->tutor;

        if (! $tutor) {
            abort(403, 'Tu cuenta no tiene un perfil de tutor.');
        }

        return $tutor;
    }

    /**
     * Muestra los datos personales del tutor.
     *
     * Incluye su usuario, el total de alumnos vinculados y las iniciales para el
     * avatar. Devuelve la vista del perfil del tutor.
     */
    public function index()
    {
        $tutor = $this->tutorAutenticado()->load('usuario');

        return view('tutor.perfil.index', [
            'titulo' => 'Mis datos',
            'subtitulo' => 'Consulta tu información personal y de contacto como tutor.',
            'icono' => 'fa-id-card',
            'etiqueta' => 'Tutor',
            'tutor' => $tutor,
            'totalAlumnos' => $tutor->alumnos()->count(),
            'iniciales' => $this->iniciales($this->nombreCompleto($tutor)),
        ]);
    }

    /** Une nombre y apellidos en un solo texto limpio de espacios sobrantes. */
    private function nombreCompleto(Tutor $tutor): string
    {
        return trim($tutor->nombre.' '.$tutor->apellido_paterno.' '.$tutor->apellido_materno);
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
