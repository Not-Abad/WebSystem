<?php

namespace App\Http\Controllers\Tutor;

use App\Http\Controllers\Controller;
use App\Models\AceptacionCriterio;
use App\Models\Alumno;
use App\Models\Clase;
use App\Models\Evaluacion;
use App\Models\Tutor;
use App\Services\KardexService;
use App\Services\TutorVinculacionService;
use App\Support\CalificacionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Seguimiento académico de los alumnos vinculados al tutor autenticado.
 *
 * Responsabilidad: listar y buscar a sus alumnos, mostrar su expediente, kardex
 * y el detalle de cada materia. Toda consulta se limita a los alumnos con
 * vinculación vigente con el tutor en sesión.
 */
class AlumnosController extends Controller
{
    /** El servicio de vinculación centraliza la regla tutor-alumno (pivote). */
    public function __construct(private readonly TutorVinculacionService $vinculacion)
    {
    }

    /**
     * Obtiene el tutor del usuario en sesión.
     *
     * Un usuario sin perfil de tutor no puede operar este módulo, por eso se
     * responde 403 en lugar de continuar con valores nulos.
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
     * Verifica que el tutor tenga vinculado al alumno solicitado.
     *
     * Se responde 404 (no 403) para no revelar la existencia de alumnos ajenos.
     */
    private function alumnoAutorizado(Alumno $alumno, Tutor $tutor): Alumno
    {
        abort_unless($this->vinculacion->estaVinculado($alumno, $tutor), 404);

        return $alumno;
    }

    /**
     * Lista los alumnos vinculados al tutor, con búsqueda opcional.
     *
     * Recibe la petición con el parámetro "q". Busca por nombre, apellidos,
     * correo o CURP y paginado de 20 en 20. Devuelve la vista del listado.
     */
    public function index(Request $request)
    {
        $tutor = $this->tutorAutenticado();
        $busqueda = trim((string) $request->input('q', ''));

        // Se escapan los comodines de LIKE para que el texto del usuario se trate
        // como literal y no altere el patrón de búsqueda.
        $like = '%'.addcslashes($busqueda, '%_\\').'%';

        // whereHas restringe el listado a los alumnos con vinculación real con el
        // tutor, evitando exponer expedientes de otros.
        $alumnos = Alumno::whereHas('tutores', function ($query) use ($tutor) {
                $query->where('tutores.id_tutor', $tutor->id_tutor);
            })
            ->with(['estado', 'plan', 'semestre'])
            ->when($busqueda !== '', function ($query) use ($like) {
                $query->where(function ($query) use ($like) {
                    $query->where('nombre', 'like', $like)
                        ->orWhere('apellido_paterno', 'like', $like)
                        ->orWhere('apellido_materno', 'like', $like)
                        ->orWhere('correo', 'like', $like)
                        ->orWhere('curp', 'like', $like);
                });
            })
            ->orderBy('apellido_paterno')
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        return view('tutor.alumnos.index', [
            'titulo' => 'Mis alumnos',
            'subtitulo' => 'Estudiantes bajo tu tutela: '.$tutor->nombre.' '.$tutor->apellido_paterno.'.',
            'icono' => 'fa-users',
            'etiqueta' => 'Tutor',
            'alumnos' => $alumnos,
            'busqueda' => $busqueda,
        ]);
    }

    /**
     * Muestra el expediente básico del alumno y sus clases activas.
     *
     * Valida la vinculación antes de cargar nada. Devuelve la vista con el alumno
     * y las clases vigentes de su grupo.
     */
    public function show(Alumno $alumno)
    {
        $tutor = $this->tutorAutenticado();
        $alumno = $this->alumnoAutorizado($alumno, $tutor);

        $alumno->load(['grupo', 'estado', 'plan', 'semestre', 'capacitacion', 'area', 'tutor', 'tutores']);

        $clases = Clase::where('id_grupo', $alumno->id_grupo)
            ->where('is_active', true)
            ->with([
                'materia',
                'docente',
                'grupo.semestre',
                'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            ])
            ->orderBy('id_clase')
            ->get();

        return view('tutor.alumnos.show', [
            'titulo' => 'Expediente de '.$alumno->nombre,
            'subtitulo' => 'Información académica del estudiante bajo tu tutela.',
            'icono' => 'fa-address-card',
            'etiqueta' => 'Tutor',
            'alumno' => $alumno,
            'clases' => $clases,
        ]);
    }

    /**
     * Muestra el kardex del alumno con su retícula y recursamientos.
     *
     * Usa KardexService para armar la retícula y el promedio final. Devuelve la
     * vista del kardex con ambos datos.
     */
    public function kardex(Alumno $alumno, KardexService $kardex)
    {
        $tutor = $this->tutorAutenticado();
        $alumno = $this->alumnoAutorizado($alumno, $tutor);

        $alumno->load(['plan', 'estado', 'tutores']);
        $reticula = $kardex->reticula($alumno);
        $recursamientos = $alumno->recursamientos()
            ->with('materia')
            ->orderBy('id_materia')
            ->orderBy('ronda')
            ->get();

        return view('tutor.alumnos.kardex', [
            'titulo' => 'Kardex de '.$alumno->nombre,
            'subtitulo' => 'Retícula, avance y recursamientos del estudiante bajo tu tutela.',
            'icono' => 'fa-file-archive',
            'etiqueta' => 'Tutor',
            'tutor' => $tutor,
            'alumno' => $alumno,
            'reticula' => $reticula,
            'recursamientos' => $recursamientos,
            'promedio' => $kardex->promedioFinal($alumno),
        ]);
    }

    public function materia(Alumno $alumno, Clase $clase)
    {
        $tutor = $this->tutorAutenticado();
        $alumno = $this->alumnoAutorizado($alumno, $tutor);

        abort_unless($clase->id_grupo === $alumno->id_grupo && $clase->is_active, 404);

        $clase->load([
            'materia.semestre',
            'grupo.semestre',
            'docente',
            'horarios.salon',
            'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            'evaluaciones.criterios' => fn ($q) => $q->orderBy('id_criterio'),
            'evaluaciones.criterios.calificaciones' => fn ($q) => $q->where('id_alumno', $alumno->id_alumno),
        ]);

        $aceptaciones = AceptacionCriterio::query()
            ->where('id_alumno', $alumno->id_alumno)
            ->whereIn('id_evaluacion', $clase->evaluaciones->pluck('id_evaluacion'))
            ->get()
            ->keyBy('id_evaluacion');

        $parciales = $clase->evaluaciones->map(function (Evaluacion $evaluacion) use ($alumno, $aceptaciones) {
            $resumen = CalificacionService::resumenEvaluacion(
                $evaluacion,
                $alumno,
                $aceptaciones->get($evaluacion->id_evaluacion)
            );

            if (! $resumen['aceptada']) {
                $resumen['criterios'] = collect($resumen['criterios'])->map(fn (array $criterio) => array_merge($criterio, [
                    'porcentaje_obtenido' => null,
                    'calificacion' => null,
                    'aportacion' => null,
                ]));
                $resumen['calificacion'] = null;
                $resumen['tieneCalificacion'] = false;
            }

            return array_merge(['evaluacion' => $evaluacion], $resumen);
        });

        $calificacionFinal = CalificacionService::calificacionFinal($parciales, true);

        return view('tutor.alumnos.materia', [
            'titulo' => $clase->materia->nombre,
            'subtitulo' => 'Seguimiento de '.$alumno->nombreCompleto().' · '.$clase->materia->clave,
            'icono' => 'fa-book-open',
            'etiqueta' => 'Tutor',
            'tutor' => $tutor,
            'alumno' => $alumno,
            'clase' => $clase,
            'parciales' => $parciales,
            'calificacionFinal' => $calificacionFinal,
        ]);
    }
}
