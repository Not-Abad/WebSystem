<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\AceptacionCriterio;
use App\Models\Alumno;
use App\Models\Clase;
use App\Models\CriterioEvaluacion;
use App\Models\EstadoAlumno;
use App\Models\Evaluacion;
use App\Models\KardexMateria;
use App\Services\BitacoraService;
use App\Services\KardexService;
use App\Support\CalificacionService;
use App\Services\PlanEstudioPdfService;
use App\Support\HorariosPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Materias del alumno autenticado.
 *
 * Responsabilidad: listar las clases activas de su grupo, mostrar el detalle de
 * cada materia (criterios, calificaciones y asistencia), registrar la aceptación
 * de criterios de evaluación y entregar el programa de estudios en PDF.
 */
class MateriasController extends Controller
{
    /**
     * Obtiene el alumno del usuario en sesión y valida que su expediente siga activo.
     *
     * Se bloquea a los alumnos de baja definitiva porque ya no cursan materias.
     */
    private function alumno(): Alumno
    {
        $alumno = Auth::user()->alumno()->firstOrFail();
        abort_unless($alumno->id_estado_alumno !== EstadoAlumno::BAJA_DEFINITIVA, 403, 'Tu expediente no está activo.');

        return $alumno;
    }

    /**
     * Verifica que el alumno pueda acceder a la clase solicitada.
     *
     * Reglas: la clase debe ser de su mismo grupo y estar activa; un egresado ya
     * no consulta materias, y no se permite volver a una materia de un semestre
     * que ya cursó. Devuelve la misma clase cuando el acceso es válido.
     */
    private function claseAutorizada(Clase $clase, Alumno $alumno): Clase
    {
        // Compara grupo y vigencia para evitar que se consulte una clase ajena.
        abort_unless($clase->id_grupo === $alumno->id_grupo && $clase->is_active, 404);
        abort_if((int) $alumno->id_estado_alumno === EstadoAlumno::GRADUADO, 404);

        $clase->loadMissing('materia.semestre');
        $numeroSemestre = (int) ($clase->materia?->semestre?->numero_semestre ?? 0);
        abort_if(app(KardexService::class)->semestreYaCursado($alumno, $numeroSemestre), 404);

        return $clase;
    }

    /**
     * Lista las materias activas del grupo del alumno y arma su horario.
     *
     * Solo se muestran materias de semestres posteriores al último registrado en
     * el kardex, de modo que el alumno vea lo que cursa y no materias ya concluidas.
     * Devuelve la vista con las clases y las asignaciones por día y bloque.
     */
    public function index()
    {
        $alumno = $this->alumno();

        $clases = Clase::where('id_grupo', $alumno->id_grupo)
            ->where('is_active', true)
            ->with([
                'materia.semestre',
                'grupo.semestre',
                'docente',
                'horarios.salon',
                'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            ])
            ->orderBy('id_clase')
            ->get();

        $semestreMax = (int) (KardexMateria::where('id_alumno', $alumno->id_alumno)->max('semestre') ?? 0);
        if ($semestreMax > 0) {
            // Se conservan solo las materias de semestres aún no cursados.
            $clases = $clases->filter(function (Clase $clase) use ($semestreMax) {
                return (int) ($clase->materia?->semestre?->numero_semestre ?? 0) > $semestreMax;
            })->values();
        }

        // Índice día/hora -> clase para que la vista pinte el horario sin recorrer
        // la colección por cada celda.
        $asignaciones = [];
        foreach ($clases as $clase) {
            foreach ($clase->horarios as $horario) {
                $clave = HorariosPortal::claveCelda(
                    $horario->dia_semana,
                    $horario->hora_inicio,
                    $horario->hora_fin
                );
                $asignaciones[$clave] = [
                    'clase' => $clase,
                    'horario' => $horario,
                ];
            }
        }

        return view('alumno.materias.index', [
            'titulo' => 'Mis materias',
            'subtitulo' => 'Horario de tu grupo, criterios, fechas de evaluación y calificaciones publicadas.',
            'icono' => 'fa-book-open',
            'etiqueta' => 'Alumno',
            'alumno' => $alumno,
            'clases' => $clases,
            'dias' => HorariosPortal::DIAS,
            'bloques' => HorariosPortal::BLOQUES,
            'asignaciones' => $asignaciones,
        ]);
    }

    /**
     * Muestra el detalle de una materia: criterios, calificaciones y asistencia.
     *
     * Recibe la clase por route model binding y la valida con claseAutorizada.
     * Devuelve la vista con el resumen por parcial, la calificación final y las
     * asistencias registradas del alumno.
     */
    public function show(Clase $clase)
    {
        $alumno = $this->alumno();
        $clase = $this->claseAutorizada($clase, $alumno);

        $clase->load([
            'materia.plan',
            'materia.semestre',
            'grupo.semestre',
            'docente',
            'horarios.salon',
            'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            'evaluaciones.criterios' => fn ($q) => $q->orderBy('id_criterio'),
            'evaluaciones.criterios.calificaciones' => fn ($q) => $q->where('id_alumno', $alumno->id_alumno),
        ]);

        // Se consultan las aceptaciones del alumno para esta clase: sin aceptar
        // los criterios no debe mostrarse la calificación de la evaluación.
        $aceptaciones = AceptacionCriterio::query()
            ->where('id_alumno', $alumno->id_alumno)
            ->whereIn('id_evaluacion', $clase->evaluaciones->pluck('id_evaluacion'))
            ->get()
            ->keyBy('id_evaluacion');

        $parciales = $clase->evaluaciones->map(function (Evaluacion $evaluacion) use ($alumno, $aceptaciones) {
            $aceptacion = $aceptaciones->get($evaluacion->id_evaluacion);

            return array_merge(
                [
                    'evaluacion' => $evaluacion,
                    'aceptacion' => $aceptacion,
                ],
                CalificacionService::resumenEvaluacion($evaluacion, $alumno, $aceptacion)
            );
        });

        // CalificacionService concentra el cálculo de porcentajes y aportaciones.
        $calificacionFinal = CalificacionService::calificacionFinal($parciales);

        $asistencias = $clase->asistencias()
            ->where('id_alumno', $alumno->id_alumno)
            ->orderByDesc('fecha')
            ->get();

        return view('alumno.materias.show', [
            'titulo' => $clase->materia->nombre,
            'subtitulo' => $clase->materia->clave.' · '.$clase->docenteNombre(),
            'icono' => 'fa-book-open',
            'etiqueta' => 'Alumno',
            'alumno' => $alumno,
            'clase' => $clase,
            'parciales' => $parciales,
            'calificacionFinal' => $calificacionFinal,
            'asistencias' => $asistencias,
        ]);
    }

    /**
     * Registra la aceptación de los criterios de una evaluación por el alumno.
     *
     * Recibe la petición con el campo "acepto", la clase y la evaluación. Valida
     * que la evaluación pertenezca a la clase, que ya tenga criterios publicados y
     * que el alumno confirme la aceptación. Evita duplicados y guarda la aceptación
     * junto con su registro en bitácora dentro de una transacción.
     */
    public function aceptarCriterios(Request $request, Clase $clase, Evaluacion $evaluacion)
    {
        $alumno = $this->alumno();
        $clase = $this->claseAutorizada($clase, $alumno);

        // Impide aceptar criterios de una evaluación que no es de esta clase.
        abort_unless($evaluacion->id_clase === $clase->id_clase, 404);

        // Sin criterios publicados no hay nada que aceptar ni calificar.
        abort_if($evaluacion->criterios()->count() === 0, 422, 'Esta evaluación aún no tiene criterios publicados.');

        $request->validate([
            'acepto' => ['required', 'accepted'],
        ], [
            'acepto.required' => 'Debes aceptar los criterios de evaluación.',
            'acepto.accepted' => 'Debes aceptar los criterios de evaluación.',
        ]);

        // Una sola aceptación por evaluación: si ya existe, no se duplica.
        if ($evaluacion->aceptaciones()->where('id_alumno', $alumno->id_alumno)->exists()) {
            return back()->with('status', 'Ya aceptaste los criterios de esta evaluación.');
        }

        // Se guarda una copia de los criterios vigentes: si el docente los cambia
        // después, queda evidencia de lo que el alumno aceptó realmente.
        $criterios = $evaluacion->criterios()
            ->orderBy('id_criterio')
            ->get()
            ->map(fn (CriterioEvaluacion $criterio) => CalificacionService::criterioArreglo($criterio))
            ->all();

        // La transacción garantiza que la aceptación y su bitácora se guarden juntas.
        DB::transaction(function () use ($alumno, $clase, $evaluacion, $criterios) {
            AceptacionCriterio::create([
                'id_alumno' => $alumno->id_alumno,
                'id_clase' => $clase->id_clase,
                'id_evaluacion' => $evaluacion->id_evaluacion,
                'criterios' => $criterios,
                'fecha_aceptacion' => now(),
            ]);

            BitacoraService::registrar(
                'aceptaciones_criterios',
                'ALTA',
                'El alumno aceptó los criterios de '.$evaluacion->etiqueta().'.',
                $evaluacion->id_evaluacion
            );
        });

        return back()->with('status', 'Aceptaste los criterios de evaluación. Ya puedes consultar tus calificaciones.');
    }

    /**
     * Entrega el programa de estudios de la materia en PDF.
     *
     * Si existe un archivo cargado en el disco público se sirve tal cual; en caso
     * contrario se genera al vuelo con PlanEstudioPdfService. Valida antes que la
     * clase corresponda al alumno autenticado.
     */
    public function programaPdf(Clase $clase)
    {
        $alumno = $this->alumno();
        $clase = $this->claseAutorizada($clase, $alumno);

        $ruta = $this->rutaPublicaSegura($clase->materia->programa_pdf_ruta);
        $nombre = 'programa-'.$clase->materia->clave.'.pdf';

        if ($ruta !== null && Storage::disk('public')->exists($ruta)) {
            return Storage::disk('public')->response(
                $ruta,
                $nombre,
                ['Content-Type' => 'application/pdf']
            );
        }

        $pdf = app(PlanEstudioPdfService::class)->generar(
            $clase->loadMissing(['materia.plan', 'materia.semestre', 'grupo.semestre', 'docente'])
        );

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$nombre.'"');
    }

    /**
     * Normaliza una ruta del disco público y descarta valores inseguros.
     *
     * Devuelve null si la ruta está vacía o intenta salir del directorio
     * (rutas absolutas o con "..") para evitar lecturas fuera del almacenamiento.
     */
    private function rutaPublicaSegura(?string $ruta): ?string
    {
        $ruta = trim((string) $ruta);
        if ($ruta === '') {
            return null;
        }

        $ruta = str_replace('\\', '/', $ruta);
        if (str_starts_with($ruta, '/') || preg_match('/(^|\/)\.\.(\/|$)/', $ruta)) {
            return null;
        }

        return $ruta;
    }
}
