<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\EstadoAlumno;
use App\Models\KardexMateria;
use App\Services\KardexService;
use Illuminate\Support\Facades\Auth;

/**
 * Kardex escolar del alumno autenticado.
 *
 * Responsabilidad: mostrar la retícula de su plan de estudios, el avance
 * académico y los recursamientos, calculando los promedios a partir de sus
 * calificaciones registradas.
 */
class KardexController extends Controller
{
    /**
     * Muestra el kardex del alumno en sesión.
     *
     * Recibe el servicio de kardex por inyección de dependencias. Toma al alumno
     * del usuario autenticado y bloquea el acceso si su expediente está de baja
     * definitiva, ya que un expediente cerrado no debe consultarse. Devuelve la
     * vista con la retícula, los recursamientos y los promedios.
     */
    public function index(KardexService $kardex)
    {
        $alumno = Auth::user()->alumno()->firstOrFail();

        // La baja definitiva cierra el expediente: no se permite consultar el kardex.
        abort_unless($alumno->id_estado_alumno !== EstadoAlumno::BAJA_DEFINITIVA, 403, 'Tu expediente no está activo.');

        $reticula = $kardex->reticula($alumno);
        $graduado = (int) $alumno->id_estado_alumno === EstadoAlumno::GRADUADO;

        // Solo las materias aprobadas cuentan para el promedio; las notas nulas
        // (sin calificación capturada) se excluyen para no distorsionarlo.
        $cursadas = $reticula->whereIn('estatus', KardexMateria::estatusAprobados());
        $notas = $cursadas->pluck('calificacion_final')->filter(fn ($nota) => $nota !== null);
        $recursamientos = $alumno->recursamientos()
            ->with('materia')
            ->orderBy('id_materia')
            ->orderBy('ronda')
            ->get();

        return view('alumno.kardex.index', [
            'titulo' => 'Kardex escolar',
            'subtitulo' => 'Retícula del plan de estudios y progreso acumulado.',
            'icono' => 'fa-file-archive',
            'etiqueta' => 'Alumno',
            'alumno' => $alumno,
            'reticula' => $reticula,
            'recursamientos' => $recursamientos,
            'graduado' => $graduado,
            // Al egresar se usa el promedio oficial del expediente; mientras cursa
            // se calcula un promedio parcial únicamente con lo ya aprobado.
            'promedioFinal' => $graduado ? (float) $alumno->promedio_general : null,
            'promedioParcial' => $notas->isNotEmpty() ? round((float) $notas->avg(), 2) : null,
            'totales' => [
                'cursadas' => $cursadas->count(),
                'en_curso' => $reticula->where('estatus', 'en_curso')->count(),
                'pendientes' => $reticula->where('estatus', 'pendiente')->count(),
            ],
        ]);
    }
}
