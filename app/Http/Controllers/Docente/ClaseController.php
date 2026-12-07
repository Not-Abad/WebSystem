<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Models\AceptacionCriterio;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\Clase;
use App\Models\CriterioEvaluacion;
use App\Models\Docente;
use App\Models\Evaluacion;
use App\Models\KardexMateria;
use App\Models\ReincoExportacion;
use App\Services\RecursamientoService;
use App\Services\BitacoraService;
use App\Services\BoletaService;
use App\Support\CalificacionService;
use App\Support\FechaSegura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Controlador del portal docente para operar una clase asignada.
 *
 * Agrupa el registro de asistencia, la configuración de evaluaciones y
 * criterios ponderados, la captura de calificaciones y la exportación de
 * formatos REINCO y boletas oficiales. Cada acción comprueba que la clase
 * pertenezca al docente autenticado y que siga activa.
 */
class ClaseController extends Controller
{
    /** Banco institucional de criterios seleccionables en cada evaluación. */
    public const BANCO_EVIDENCIAS = [
        'Examen',
        'Tareas',
        'Asistencia',
        'Proyecto',
        'Actividades en clase',
        'Participación en clase',
        'Cuaderno de trabajo',
        'Portafolio de evidencias',
        'Investigación documental',
        'Presentación oral',
        'Informe de laboratorio',
        'Trabajo colaborativo',
        'Ejercicios y prácticas',
        'Evaluación continua',
    ];

    /** Los porcentajes seleccionados pueden sumar como máximo este valor. */
    public const PORCENTAJE_MAXIMO_EVALUACION = 100.0;

    /** @var array<int, string> */
    public const ESTATUS_REINCO = ['ordinaria', 'final', 'R1', 'R2', 'R3'];

    /** @var array<int, string> */
    public const FORMATO_CALIFICACION = ['entero', 'decimal'];

    /** @var array<int, string> */
    public const ESTATUS_ASISTENCIA = [
        Asistencia::PRESENTE,
        Asistencia::FALTA,
        Asistencia::RETARDO,
        Asistencia::JUSTIFICADA,
    ];

    /**
     * Docente vinculado al usuario autenticado.
     * Rechaza con 403 cuando el perfil docente está inactivo.
     */
    private function docente(): Docente
    {
        $docente = Auth::user()->docente()->firstOrFail();
        abort_unless($docente->is_active, 403, 'Tu perfil docente está inactivo.');

        return $docente;
    }

    /** Comprueba que la clase pertenezca al docente y siga activa (404 si no). */
    private function clase(Docente $docente, Clase $clase): Clase
    {
        abort_unless(
            $clase->id_docente === $docente->id_docente && $clase->is_active,
            404
        );

        return $clase;
    }

    /** Comprueba que la evaluación pertenezca a la clase indicada (404 si no). */
    private function evaluacion(Clase $clase, Evaluacion $evaluacion): Evaluacion
    {
        abort_unless($evaluacion->id_clase === $clase->id_clase, 404);

        return $evaluacion;
    }

    /**
     * Consulta la ficha operativa de la clase: alumnos activos, asistencia de
     * una fecha, evaluaciones con sus criterios y el estado de aceptación de
     * los criterios por alumno.
     *
     * Recibe opcionalmente `horario` (horario seleccionado) y `fecha`; si la
     * fecha falta se usa la del día.
     */
    public function show(Request $request, Clase $clase)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase)->load([
            'materia',
            'grupo.semestre',
            'grupo.plan',
            'horarios.salon',
            'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            'evaluaciones.criterios' => fn ($q) => $q->orderBy('id_criterio'),
            'evaluaciones.criterios.calificaciones',
            'reincoExportaciones' => fn ($q) => $q->orderByDesc('id_exportacion'),
        ]);

        $horarioSeleccionado = null;
        if ($request->filled('horario')) {
            $horarioSeleccionado = $clase->horarios->firstWhere('id_horario', (int) $request->input('horario'));
            abort_if($horarioSeleccionado === null, 404, 'El horario seleccionado no pertenece a esta clase.');
        }

        $fecha = $request->date('fecha')?->toDateString() ?? now()->toDateString();
        $alumnos = $clase->alumnosActivos();
        $asistencias = $clase->asistencias()
            ->whereDate('fecha', $fecha)
            ->get()
            ->keyBy('id_alumno');

        $idsEvaluacion = $clase->evaluaciones->pluck('id_evaluacion');
        $aceptacionesPorAlumno = AceptacionCriterio::query()
            ->whereIn('id_evaluacion', $idsEvaluacion)
            ->get()
            ->groupBy('id_alumno')
            ->map(fn ($aceptaciones) => $aceptaciones->pluck('id_evaluacion')->all());

        $aceptaronCriterios = collect();
        $pendientesAceptacion = collect();

        // Sin evaluaciones publicadas no hay criterios que aceptar: no se muestra el aviso.
        if ($idsEvaluacion->isNotEmpty()) {
            foreach ($alumnos as $alumno) {
                $aceptadas = $aceptacionesPorAlumno->get($alumno->id_alumno, []);
                $aceptoTodo = $idsEvaluacion->every(
                    fn ($idEvaluacion) => in_array($idEvaluacion, $aceptadas, true)
                );

                ($aceptoTodo ? $aceptaronCriterios : $pendientesAceptacion)->push($alumno);
            }
        }

        return view('docente.clases.show', [
            'titulo' => $clase->materia->nombre,
            'subtitulo' => $clase->grupo->etiqueta().' · '.$clase->materia->clave,
            'icono' => 'fa-chalkboard-user',
            'etiqueta' => 'Docente',
            'docente' => $docente,
            'clase' => $clase,
            'alumnos' => $alumnos,
            'aceptaronCriterios' => $aceptaronCriterios,
            'pendientesAceptacion' => $pendientesAceptacion,
            'asistencias' => $asistencias,
            'fechaAsistencia' => $fecha,
            'horarioSeleccionado' => $horarioSeleccionado,
            'bancoEvidencias' => self::BANCO_EVIDENCIAS,
            'estatusAsistencia' => self::ESTATUS_ASISTENCIA,
            'columnasBoleta' => (array) config('boleta.columnas'),
            'columnaBoletaSugerida' => BoletaService::columnaSugerida($clase->materia->nombre),
            'periodoBoleta' => now()->format('y').'-'.now()->addYear()->format('y'),
        ]);
    }

    /**
     * Registra o actualiza la asistencia del grupo en una fecha.
     *
     * Recibe la fecha en formato AAAA-MM-DD (no futura) y una lista de alumnos
     * con su estatus (presente, falta, retardo o justificada). Cada registro se
     * asocia al parcial cuya evaluación ya ocurrió en esa fecha.
     */
    public function guardarAsistencia(Request $request, Clase $clase)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);
        $alumnos = $clase->alumnosActivos()->keyBy('id_alumno');

        Validator::make($request->all(), [
            'fecha' => array_merge(FechaSegura::reglas(), ['before_or_equal:today']),
            'asistencias' => ['required', 'array', 'min:1'],
            'asistencias.*.id_alumno' => ['required', 'integer'],
            'asistencias.*.estatus' => ['required', Rule::in(self::ESTATUS_ASISTENCIA)],
            'asistencias.*.observaciones' => ['nullable', 'string', 'max:200'],
        ], array_merge([
            'fecha.required' => 'Selecciona la fecha de la asistencia.',
            'fecha.before_or_equal' => 'No se puede registrar asistencia en una fecha futura.',
            'asistencias.required' => 'No se recibieron registros de asistencia.',
            'asistencias.*.estatus.in' => 'El estatus de asistencia no es válido.',
        ], FechaSegura::mensajes('fecha')))->validate();

        $fecha = FechaSegura::normalizar($request->input('fecha'));
        $request->merge(['fecha' => $fecha]);
        $registros = $request->input('asistencias', []);
        foreach ($registros as $registro) {
            abort_unless($alumnos->has((int) ($registro['id_alumno'] ?? 0)), 422, 'El alumno no pertenece al grupo de esta clase.');
        }

        $parcial = $this->parcialParaFecha($clase, (string) $request->input('fecha'));

        DB::transaction(function () use ($registros, $clase, $request, $parcial) {
            foreach ($registros as $registro) {
                Asistencia::updateOrCreate(
                    [
                        'id_clase' => $clase->id_clase,
                        'id_alumno' => (int) $registro['id_alumno'],
                        'fecha' => $request->input('fecha'),
                    ],
                    [
                        'parcial' => $parcial,
                        'estatus' => $registro['estatus'],
                        'observaciones' => trim((string) ($registro['observaciones'] ?? '')) ?: null,
                    ]
                );
            }
        });

        BitacoraService::registrar(
            'asistencias',
            'ALTA',
            sprintf('Asistencia registrada para la clase %d con fecha %s.', $clase->id_clase, $request->input('fecha')),
            $clase->id_clase
        );

        return back()->with('status', 'Asistencia guardada correctamente.');
    }

    /**
     * Configura las fechas de las tres evaluaciones parciales de la clase.
     *
     * Cada parcial elige su tipo (examen, proyecto o ambos) y solo conserva las
     * fechas que corresponden a ese tipo. Los tres parciales deben ser distintos.
     */
    public function guardarEvaluaciones(Request $request, Clase $clase)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);

        // Solo se guardan las fechas que corresponden al tipo indicado. Así,
        // una evaluación de examen no arrastra una fecha de proyecto previa.
        $filas = collect($request->input('evaluaciones', []))
            ->map(function ($fila) {
                $tipo = $fila['tipo'] ?? 'examen';

                return [
                    'parcial' => $fila['parcial'] ?? null,
                    'tipo' => $tipo,
                    'fecha_examen' => in_array($tipo, ['examen', 'ambos'], true)
                        ? FechaSegura::normalizar($fila['fecha_examen'] ?? null)
                        : null,
                    'fecha_entrega_proyecto' => in_array($tipo, ['proyecto', 'ambos'], true)
                        ? FechaSegura::normalizar($fila['fecha_entrega_proyecto'] ?? null)
                        : null,
                ];
            })
            ->values()
            ->all();
        $request->merge(['evaluaciones' => $filas]);

        $validator = Validator::make($request->all(), [
            'evaluaciones' => ['required', 'array', 'size:3'],
            'evaluaciones.*.parcial' => ['required', 'integer', Rule::in([1, 2, 3])],
            'evaluaciones.*.tipo' => ['required', Rule::in(['examen', 'proyecto', 'ambos'])],
            'evaluaciones.*.fecha_examen' => FechaSegura::reglas(false),
            'evaluaciones.*.fecha_entrega_proyecto' => FechaSegura::reglas(false),
        ], array_merge([
            'evaluaciones.size' => 'Deben configurarse las tres evaluaciones.',
            'evaluaciones.*.tipo.in' => 'El tipo de evaluación no es válido.',
        ], FechaSegura::mensajes('evaluaciones.*.fecha_examen'), FechaSegura::mensajes('evaluaciones.*.fecha_entrega_proyecto')));

        $validator->after(function ($validator) use ($filas) {
            foreach ($filas as $indice => $fila) {
                if (in_array($fila['tipo'], ['examen', 'ambos'], true) && empty($fila['fecha_examen'])) {
                    $validator->errors()->add(
                        'evaluaciones.'.$indice.'.fecha_examen',
                        'Selecciona la fecha de examen de esta evaluación.'
                    );
                }
                if (in_array($fila['tipo'], ['proyecto', 'ambos'], true) && empty($fila['fecha_entrega_proyecto'])) {
                    $validator->errors()->add(
                        'evaluaciones.'.$indice.'.fecha_entrega_proyecto',
                        'Selecciona la fecha de entrega del proyecto de esta evaluación.'
                    );
                }
            }
        });
        $validator->validate();

        $parciales = collect($request->input('evaluaciones'))
            ->pluck('parcial')
            ->map(fn ($parcial) => (int) $parcial)
            ->all();
        abort_unless(count(array_unique($parciales)) === 3, 422, 'Cada evaluación debe tener un parcial distinto.');

        DB::transaction(function () use ($request, $clase, $docente) {
            foreach ($request->input('evaluaciones') as $fila) {
                Evaluacion::updateOrCreate(
                    [
                        'id_clase' => $clase->id_clase,
                        'parcial' => (int) $fila['parcial'],
                    ],
                    [
                        'tipo' => $fila['tipo'],
                        'fecha_examen' => $fila['fecha_examen'] ?: null,
                        'fecha_entrega_proyecto' => $fila['fecha_entrega_proyecto'] ?: null,
                    ]
                );
            }
        });

        BitacoraService::registrar(
            'evaluaciones',
            'EDICION',
            'Fechas de exámenes y entregas actualizadas para la clase '.$clase->id_clase.'.',
            $clase->id_clase
        );

        return back()->with('status', 'Fechas de evaluación guardadas correctamente.');
    }

    /**
     * Reemplaza los criterios ponderados de una evaluación.
     *
     * Solo toma las filas marcadas del banco de evidencias. Cada criterio debe
     * tener un porcentaje de 1 a 100 y la suma de todos no puede exceder 100 %;
     * tampoco se permite repetir el mismo rubro dentro de la evaluación.
     */
    public function guardarCriterios(Request $request, Clase $clase, Evaluacion $evaluacion)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);
        $this->evaluacion($clase, $evaluacion);

        // La fecha de cada criterio es la fecha de la evaluación final del
        // parcial, configurada arriba; no se captura por evidencia.
        $fechaEvaluacion = $evaluacion->fecha_examen?->toDateString()
            ?? $evaluacion->fecha_entrega_proyecto?->toDateString();

        // Solo se consideran los criterios marcados en el banco; las filas sin
        // seleccionar se ignoran aunque el navegador envíe sus campos.
        $filas = collect($request->input('criterios', []))
            ->filter(fn ($fila) => ! empty($fila['seleccionado']))
            ->map(fn ($fila) => [
                'nombre_rubro' => $fila['nombre_rubro'] ?? $fila['tipo_evidencia'] ?? '',
                'tipo_evidencia' => $fila['tipo_evidencia'] ?? '',
                'porcentaje' => $fila['porcentaje'] ?? '',
                'fecha_entrega' => $fechaEvaluacion,
            ])
            ->values()
            ->all();
        $request->merge(['criterios' => $filas]);

        $validator = Validator::make($request->all(), [
            'criterios' => ['required', 'array', 'min:1'],
            'criterios.*.nombre_rubro' => ['required', 'string', 'max:60'],
            'criterios.*.tipo_evidencia' => ['required', 'string', 'max:60', Rule::in(self::BANCO_EVIDENCIAS)],
            'criterios.*.porcentaje' => ['required', 'numeric', 'min:1', 'max:'.self::PORCENTAJE_MAXIMO_EVALUACION],
        ], [
            'criterios.required' => 'Selecciona al menos un criterio del banco de evaluación.',
            'criterios.min' => 'Selecciona al menos un criterio del banco de evaluación.',
            'criterios.*.porcentaje.min' => 'Cada criterio debe tener un porcentaje mínimo de 1.',
            'criterios.*.porcentaje.max' => 'Ningún criterio puede superar el 100 %.',
            'criterios.*.tipo_evidencia.in' => 'Selecciona una evidencia del banco institucional.',
        ]);

        $validator->after(function ($validator) use ($filas) {
            $total = collect($filas)->sum(fn ($fila) => (float) ($fila['porcentaje'] ?? 0));
            if ($total > self::PORCENTAJE_MAXIMO_EVALUACION + 0.009) {
                $validator->errors()->add('criterios', 'La suma de los porcentajes no puede ser mayor a 100.');
            }

            $rubros = collect($filas)->pluck('nombre_rubro')->map(fn ($rubro) => mb_strtolower(trim((string) $rubro)));
            if ($rubros->count() !== $rubros->unique()->count()) {
                $validator->errors()->add('criterios', 'No se puede repetir el mismo rubro dentro de una evaluación.');
            }
        });
        $validator->validate();

        DB::transaction(function () use ($request, $clase, $evaluacion) {
            $ids = $evaluacion->criterios()->pluck('id_criterio')->all();
            if ($ids !== []) {
                Calificacion::whereIn('id_criterio', $ids)->delete();
                CriterioEvaluacion::whereIn('id_criterio', $ids)->delete();
            }

            foreach ($request->input('criterios') as $fila) {
                CriterioEvaluacion::create([
                    'id_clase' => $clase->id_clase,
                    'parcial' => $evaluacion->parcial,
                    'id_evaluacion' => $evaluacion->id_evaluacion,
                    'nombre_rubro' => trim($fila['nombre_rubro']),
                    'tipo_evidencia' => $fila['tipo_evidencia'],
                    'porcentaje' => (float) $fila['porcentaje'],
                    'fecha_entrega' => $fila['fecha_entrega'] ?: null,
                ]);
            }
        });

        BitacoraService::registrar(
            'criterios_evaluacion',
            'EDICION',
            'Criterios de la evaluación '.$evaluacion->parcial.' actualizados para la clase '.$clase->id_clase.'.',
            $clase->id_clase
        );

        return back()->with('status', 'Criterios de evaluación guardados correctamente.');
    }

    /**
     * Captura el porcentaje obtenido por cada alumno en cada criterio.
     *
     * Cada valor va de 0 a 100 y no puede ser menor a 50 % (mínimo por
     * criterio). La nota del criterio se convierte a escala 0–10 y se pondera
     * por su peso, requiriendo que la suma de ponderaciones no exceda 100 %.
     */
    public function guardarCalificaciones(Request $request, Clase $clase, Evaluacion $evaluacion)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);
        $this->evaluacion($clase, $evaluacion);

        $criterios = $evaluacion->criterios()->orderBy('id_criterio')->get();
        abort_unless($criterios->isNotEmpty(), 422, 'Primero captura los criterios de esta evaluación.');
        abort_if(
            (float) $criterios->sum('porcentaje') > self::PORCENTAJE_MAXIMO_EVALUACION + 0.009,
            422,
            'La suma de los porcentajes de la evaluación no puede ser mayor a 100.'
        );

        $alumnos = $clase->alumnosActivos();
        $reglas = [
            'calificaciones' => ['required', 'array', 'min:1'],
        ];
        foreach ($alumnos as $alumno) {
            foreach ($criterios as $criterio) {
                $reglas['calificaciones.'.$alumno->id_alumno.'.'.$criterio->id_criterio] = ['required', 'numeric', 'min:50', 'max:100'];
            }
        }

        Validator::make($request->all(), $reglas, [
            'calificaciones.required' => 'Captura las calificaciones de la evaluación.',
            'calificaciones.*.*.min' => 'El porcentaje obtenido por criterio no puede ser menor a 50 %.',
            'calificaciones.*.*.max' => 'El porcentaje obtenido no puede ser mayor a 100.',
        ])->validate();

        $idsAlumnos = $alumnos->pluck('id_alumno');
        foreach (array_keys($request->input('calificaciones', [])) as $idAlumno) {
            abort_unless($idsAlumnos->contains((int) $idAlumno), 422, 'El alumno no pertenece al grupo de esta clase.');
        }

        $ponderacionTotal = CalificacionService::ponderacionTotal($criterios);

        DB::transaction(function () use ($request, $criterios, $ponderacionTotal) {
            foreach ($request->input('calificaciones') as $idAlumno => $filas) {
                foreach ($criterios as $criterio) {
                    $porcentaje = (float) $filas[$criterio->id_criterio];
                    abort_if($porcentaje < 50, 422, 'El porcentaje obtenido por criterio no puede ser menor a 50 %.');

                    Calificacion::updateOrCreate(
                        [
                            'id_criterio' => $criterio->id_criterio,
                            'id_alumno' => (int) $idAlumno,
                        ],
                        [
                            'porcentaje_obtenido' => $porcentaje,
                            'puntaje_obtenido' => CalificacionService::aportacionCriterio(
                                CalificacionService::notaCriterio($porcentaje),
                                (float) $criterio->porcentaje,
                                $ponderacionTotal
                            ),
                        ]
                    );
                }
            }
        });

        $recursamientosAbiertos = $this->abrirRecursamientosAutomaticos($clase->fresh([
            'grupo.semestre',
            'materia',
            'evaluaciones' => fn ($q) => $q->orderBy('parcial'),
            'evaluaciones.criterios' => fn ($q) => $q->orderBy('id_criterio'),
            'evaluaciones.criterios.calificaciones',
        ]));

        BitacoraService::registrar(
            'calificaciones',
            'EDICION',
            'Calificaciones de la evaluación '.$evaluacion->parcial.' capturadas para la clase '.$clase->id_clase.'.',
            $clase->id_clase
        );

        $mensaje = 'Calificaciones guardadas correctamente.';
        if ($recursamientosAbiertos > 0) {
            $mensaje .= ' '.$recursamientosAbiertos.' alumno(s) con promedio final menor a 6 fueron enviados a R1 automáticamente.';
        }

        return back()->with('status', $mensaje);
    }

    /**
     * Abre R1 automáticamente cuando un alumno ya tiene las 3 evaluaciones
     * capturadas y su calificación final de la clase es menor a 6.
     *
     * Se ejecuta al guardar calificaciones para no esperar al cierre del grupo.
     * No duplica R1 si ya existe o si la materia ya quedó aprobada.
     */
    private function abrirRecursamientosAutomaticos(Clase $clase): int
    {
        $grupo = $clase->grupo;
        $materia = $clase->materia;
        if (! $grupo || ! $materia) {
            return 0;
        }

        $numeroSemestre = (int) ($grupo->semestre?->numero_semestre ?? 0);
        $alumnos = $clase->alumnosActivos();
        $abiertos = 0;
        $servicio = app(RecursamientoService::class);

        foreach ($alumnos as $alumno) {
            $parciales = $clase->evaluaciones->map(function (Evaluacion $evaluacion) use ($alumno) {
                $calificaciones = $evaluacion->criterios->flatMap->calificaciones
                    ->where('id_alumno', $alumno->id_alumno)
                    ->values();
                $criterios = $evaluacion->criterios->map(function ($criterio) use ($calificaciones) {
                    $copia = clone $criterio;
                    $copia->setRelation(
                        'calificaciones',
                        $calificaciones->where('id_criterio', $criterio->id_criterio)->values()
                    );
                    return $copia;
                });

                return CalificacionService::calificacionParcial($criterios, $alumno);
            });

            $final = CalificacionService::calificacionFinal($parciales, false);
            if ($final === null || $final >= \App\Models\Recursamiento::CALIFICACION_MINIMA_APROBATORIA) {
                continue;
            }

            $kardex = KardexMateria::firstOrCreate(
                [
                    'id_alumno' => $alumno->id_alumno,
                    'id_materia' => $materia->id_materia,
                ],
                [
                    'id_plan' => $grupo->id_plan ?: $alumno->id_plan,
                    'semestre' => $numeroSemestre,
                    'estatus' => KardexMateria::CURSADA,
                    'calificacion_final' => $final,
                    'fecha_finalizacion' => now()->toDateString(),
                    'id_grupo' => $grupo->id_grupo,
                ]
            );

            // Si ya está aprobada (>=6) o ya está en flujo de recursamiento, no abrir R1.
            $enFlujoR = in_array($kardex->estatus, [
                KardexMateria::R1, KardexMateria::R2, KardexMateria::R3, KardexMateria::R4,
                KardexMateria::APROBADA_R, KardexMateria::BAJA_TEMPORAL,
            ], true);
            $aprobada = $kardex->calificacion_final !== null
                && (float) $kardex->calificacion_final >= \App\Models\Recursamiento::CALIFICACION_MINIMA_APROBATORIA
                && ! $enFlujoR;
            if ($enFlujoR || $aprobada) {
                continue;
            }

            if ($kardex->calificacion_final === null || $kardex->estatus === KardexMateria::CURSADA) {
                $kardex->update([
                    'id_plan' => $kardex->id_plan ?: ($grupo->id_plan ?: $alumno->id_plan),
                    'semestre' => $kardex->semestre ?: $numeroSemestre,
                    'calificacion_final' => $final,
                    'fecha_finalizacion' => $kardex->fecha_finalizacion ?: now()->toDateString(),
                    'id_grupo' => $kardex->id_grupo ?: $grupo->id_grupo,
                ]);
            }

            $servicio->abrirPrimeraRonda($kardex->fresh(), (int) $clase->id_docente);
            $abiertos++;
        }

        return $abiertos;
    }

    /** Lista los formatos REINCO que el docente autenticado generó y guardó. */
    public function exportaciones()
    {
        $docente = $this->docente();

        $exportaciones = $docente->reincoExportaciones()
            ->with(['clase.materia', 'clase.grupo'])
            ->orderByDesc('id_exportacion')
            ->get();

        return view('docente.reinco.index', [
            'titulo' => 'Formatos REINCO',
            'subtitulo' => 'Formatos de control escolar generados desde tus evaluaciones.',
            'icono' => 'fa-file-excel',
            'etiqueta' => 'Docente',
            'exportaciones' => $exportaciones,
        ]);
    }

    /**
     * Genera el formato REINCO de una evaluación y lo descarga o lo guarda.
     *
     * Recibe el destino (`descargar` o `guardar`) y opciones de presentación
     * (estatus, formato de calificación, turno, periodo, CCT y plantel). Al
     * guardarlo, registra la exportación en el gestor de archivos del docente.
     */
    public function generarReinco(Request $request, Clase $clase, Evaluacion $evaluacion)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);
        $this->evaluacion($clase, $evaluacion);

        Validator::make($request->all(), [
            'destino' => ['required', Rule::in(['descargar', 'guardar'])],
            'estatus' => ['sometimes', 'required', Rule::in(self::ESTATUS_REINCO)],
            'formato_calificacion' => ['sometimes', 'required', Rule::in(self::FORMATO_CALIFICACION)],
            'turno' => ['sometimes', 'nullable', 'string', 'max:20'],
            'periodo_escolar' => ['sometimes', 'nullable', 'string', 'max:16'],
            'cct' => ['sometimes', 'nullable', 'string', 'max:16'],
            'plantel' => ['sometimes', 'nullable', 'string', 'max:150'],
        ], [
            'destino.in' => 'Selecciona un destino válido para el formato REINCO.',
            'estatus.in' => 'Selecciona un estatus válido para el formato REINCO.',
            'formato_calificacion.in' => 'Selecciona un formato de calificación válido.',
        ])->validate();

        // Las opciones vacías se descartan para aplicar los valores por defecto
        // definidos en config/reinco.php.
        $opciones = array_filter(
            $request->only(['estatus', 'formato_calificacion', 'turno', 'periodo_escolar', 'cct', 'plantel']),
            fn ($valor) => $valor !== null && $valor !== ''
        );

        $nombre = $this->nombreArchivo($clase, $evaluacion);
        $temporal = tempnam(sys_get_temp_dir(), 'reinco_');
        abort_if($temporal === false, 500, 'No se pudo preparar el archivo REINCO.');
        $contenido = null;

        try {
            app(\App\Services\ReincoService::class)->generar($clase, $evaluacion, $temporal, $opciones);
            $contenido = (string) file_get_contents($temporal);

            if ($request->input('destino') !== 'descargar') {
                $ruta = 'reinco/'.now()->year.'/'.$nombre;
                Storage::disk('local')->put($ruta, $contenido, 'private');

                $configuracion = config('reinco');
                ReincoExportacion::create([
                    'id_docente' => $docente->id_docente,
                    'id_clase' => $clase->id_clase,
                    'id_evaluacion' => $evaluacion->id_evaluacion,
                    'parcial' => $evaluacion->parcial,
                    'estatus' => $opciones['estatus'] ?? ($evaluacion->estatus ?: $configuracion['estatus']),
                    'formato_calificacion' => $opciones['formato_calificacion'] ?? ($evaluacion->formato_calificacion ?: $configuracion['formato_calificacion']),
                    'turno' => $opciones['turno'] ?? $configuracion['turno'],
                    'periodo_escolar' => $opciones['periodo_escolar'] ?? null,
                    'cct' => $opciones['cct'] ?? $configuracion['cct'],
                    'plantel' => $opciones['plantel'] ?? $configuracion['plantel'],
                    // El formato REINCO consta de cinco hojas.
                    'hojas' => 5,
                    'titulo' => 'REINCO '.$evaluacion->parcial.' · '.$clase->materia->nombre.' · '.$clase->grupo->etiqueta(),
                    'archivo_ruta' => $ruta,
                    'tamano_bytes' => strlen($contenido),
                ]);

                BitacoraService::registrar(
                    'reinco_exportaciones',
                    'ALTA',
                    'Formato REINCO generado y guardado: '.$ruta,
                    $clase->id_clase
                );
            }
        } finally {
            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }

        if ($request->input('destino') === 'descargar') {
            return response()->streamDownload(function () use ($contenido) {
                echo $contenido;
            }, $nombre, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        return back()->with('status', 'Formato REINCO guardado en el gestor de archivos.');
    }

    /**
     * Genera la boleta oficial a partir de las calificaciones ya capturadas.
     * El docente elige la columna de la boleta que corresponde a su materia.
     */
    public function generarBoleta(Request $request, Clase $clase, Evaluacion $evaluacion)
    {
        $docente = $this->docente();
        $clase = $this->clase($docente, $clase);
        $this->evaluacion($clase, $evaluacion);

        Validator::make($request->all(), [
            'columna' => ['required', 'string', Rule::in(array_keys((array) config('boleta.columnas')))],
            'periodo_escolar' => ['nullable', 'string', 'max:16'],
            'director' => ['nullable', 'string', 'max:120'],
            'subdirector' => ['nullable', 'string', 'max:120'],
        ], [
            'columna.required' => 'Selecciona la unidad de aprendizaje de la boleta.',
            'columna.in' => 'La unidad de aprendizaje seleccionada no es válida.',
        ])->validate();

        $servicio = app(BoletaService::class);
        $nombre = $servicio->nombreArchivo($clase, $evaluacion);
        $temporal = tempnam(sys_get_temp_dir(), 'boleta_');
        abort_if($temporal === false, 500, 'No se pudo preparar el archivo de la boleta.');
        $contenido = null;

        try {
            $servicio->generar($clase, $evaluacion, $temporal, $request->only([
                'columna',
                'periodo_escolar',
                'director',
                'subdirector',
            ]));
            $contenido = (string) file_get_contents($temporal);
        } finally {
            if (is_file($temporal)) {
                @unlink($temporal);
            }
        }

        BitacoraService::registrar(
            'calificaciones',
            'EDICION',
            'Boleta oficial de la evaluación '.$evaluacion->parcial.' exportada para la clase '.$clase->id_clase.'.',
            $clase->id_clase
        );

        return response()->streamDownload(function () use ($contenido) {
            echo $contenido;
        }, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Descarga un REINCO guardado, solo si pertenece al docente autenticado. */
    public function descargarReinco(ReincoExportacion $exportacion)
    {
        $docente = $this->docente();
        abort_unless($exportacion->id_docente === $docente->id_docente, 404);
        abort_unless(Storage::disk('local')->fileExists($exportacion->archivo_ruta), 404);

        return Storage::disk('local')->download(
            $exportacion->archivo_ruta,
            basename($exportacion->archivo_ruta)
        );
    }

    /**
     * Asocia una fecha de asistencia al parcial cuya evaluación ya ocurrió o
     * ocurre en esa fecha. Si aún no hay fechas capturadas, queda sin parcial
     * y se reporta en el concentrado general.
     */
    private function parcialParaFecha(Clase $clase, string $fecha): ?int
    {
        $evaluaciones = $clase->evaluaciones()->orderBy('parcial')->get();
        foreach ($evaluaciones as $evaluacion) {
            $limite = $evaluacion->fecha_examen ?? $evaluacion->fecha_entrega_proyecto;
            if ($limite && $fecha <= $limite->toDateString()) {
                return (int) $evaluacion->parcial;
            }
        }

        return null;
    }

    /** Arma el nombre del archivo REINCO con materia, grupo, parcial y fecha. */
    private function nombreArchivo(Clase $clase, Evaluacion $evaluacion): string
    {
        $materia = \Illuminate\Support\Str::of($clase->materia->clave)
            ->ascii()
            ->replaceMatches('/[^A-Za-z0-9_-]+/', '_')
            ->toString();
        $grupo = \Illuminate\Support\Str::of($clase->grupo->etiqueta())
            ->ascii()
            ->replaceMatches('/[^A-Za-z0-9_-]+/', '_')
            ->toString();

        return sprintf(
            'REINCO_%s_%s_P%d_%s.xlsx',
            $materia,
            $grupo,
            $evaluacion->parcial,
            now()->format('Ymd_His')
        );
    }
}
