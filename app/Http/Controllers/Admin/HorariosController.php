<?php

namespace App\Http\Controllers\Admin;

/**
 * Asignaci?n de horarios por grupo.
 *
 * Construye la cuadr?cula lunes-viernes con bloques fijos y recesos,
 * validando solapamientos de sal?n, docente y grupo.
 */
use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Clase;
use App\Models\Docente;
use App\Models\EstadoAlumno;
use App\Models\Grupo;
use App\Models\Horario;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\PlanEstudio;
use App\Models\PlantillaHorario;
use App\Models\Salon;
use App\Services\BitacoraService;
use App\Services\PlantillaHorarioService;
use App\Support\HorariosPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class HorariosController extends Controller
{
    private const DIAS = HorariosPortal::DIAS;

    private const BLOQUES = HorariosPortal::BLOQUES;

    public function __construct(private readonly PlantillaHorarioService $plantillas)
    {
    }

    public function index(Request $request)
    {
        $filtros = $request->only(['id_plan', 'id_grupo']);
        $periodo = Periodo::where('habilitado', true)->first();

        $planes = PlanEstudio::orderBy('clave')->pluck('nombre', 'id_plan');

        $grupos = collect();
        if ($periodo) {
            // Solo los grupos de los semestres que pertenecen al periodo habilitado.
            $grupos = Grupo::with(['semestre', 'area'])
                ->when($filtros['id_plan'] ?? null, fn ($query, $id) => $query->where('id_plan', $id))
                ->whereHas('semestre', fn ($query) => $query->whereIn('numero_semestre', $periodo->numerosSemestre()))
                ->orderBy('id_semestre')
                ->orderBy('nombre')
                ->get()
                ->mapWithKeys(fn (Grupo $grupo) => [
                    $grupo->id_grupo => $grupo->etiqueta(),
                ]);
        }

        $grupo = null;
        if (! empty($filtros['id_grupo'])) {
            $grupo = Grupo::with(['plan', 'semestre', 'area'])->find($filtros['id_grupo']);

            if ($grupo && $periodo && ! $periodo->contieneSemestre($grupo->semestre)) {
                return redirect()
                    ->route('admin.horarios.index', array_filter(['id_plan' => $filtros['id_plan'] ?? null]))
                    ->withErrors(['id_grupo' => 'El grupo no pertenece a los semestres del periodo habilitado.']);
            }
        }

        $materias = collect();
        if ($grupo) {
            $materias = $this->materiasDisponibles($grupo)
                ->get(['id_materia', 'clave', 'nombre', 'horas_semana', 'es_tronco_comun']);
        }

        $docentes = Docente::where('is_active', true)
            ->with(['materiasCalificadas:id_materia'])
            ->orderBy('apellido_paterno')
            ->orderBy('nombre')
            ->get([
                'id_docente', 'nombre', 'apellido_paterno', 'apellido_materno',
                'horas_semanales', 'licenciatura', 'especialidad', 'maestria', 'doctorado',
            ])
            ->map(fn (Docente $docente) => [
                'id' => $docente->id_docente,
                'nombre' => $docente->nombreCompleto(),
                'formacion' => $this->formacionDocente($docente),
                'horas_semanales' => $docente->horas_semanales,
                'carga' => $this->cargaDocente($docente->id_docente),
                'materias' => $docente->materiasCalificadas->pluck('id_materia')->map(fn ($id) => (int) $id)->values()->all(),
            ])
            ->values();

        $disponibilidadDocentes = $docentes->isEmpty()
            ? []
            : DB::table('horarios_trabajo_docente')
                ->whereIn('id_docente', $docentes->pluck('id')->all())
                ->get(['id_docente', 'dia_semana', 'hora_inicio', 'hora_fin'])
                ->groupBy('id_docente')
                ->map(fn ($filas) => $filas->map(fn ($fila) => HorariosPortal::claveCelda(
                    $fila->dia_semana,
                    substr((string) $fila->hora_inicio, 0, 8),
                    substr((string) $fila->hora_fin, 0, 8)
                ))->values()->all())
                ->all();

        $docentesPorMateria = $materias->isNotEmpty()
            ? DB::table('materia_docente')
                ->whereIn('id_materia', $materias->pluck('id_materia')->all())
                ->select('id_materia', 'id_docente')
                ->get()
                ->groupBy('id_materia')
                ->map(fn ($rows) => $rows->pluck('id_docente')->map(fn ($id) => (int) $id)->values()->all())
                ->all()
            : [];

        $salones = Salon::where('is_active', true)
            ->orderBy('clave')
            ->get(['id_salon', 'clave', 'nombre', 'capacidad'])
            ->map(fn (Salon $salon) => [
                'id' => $salon->id_salon,
                'nombre' => $salon->clave.' · '.$salon->nombre,
                'referencia' => 'Capacidad: '.$salon->capacidad,
            ])
            ->values();

        $asignaciones = $grupo ? $this->asignacionesDeGrupo($grupo) : [];
        $cantidades = collect($asignaciones)->countBy(fn ($asignacion) => $asignacion['id_materia'])->all();
        $alumnosGrupo = $grupo ? $this->alumnosDelGrupo($grupo) : 0;

        [$ocupacionesDocentes, $ocupacionesSalones] = $this->ocupacionesOtrosGrupos($grupo);

        return view('admin.horarios.index', [
            'titulo' => 'Horarios',
            'subtitulo' => 'Elige materia, docente y salón; luego haz clic en la celda correspondiente.',
            'icono' => 'fa-calendar-day',
            'etiqueta' => 'Administrador',
            'periodo' => $periodo,
            'planes' => $planes,
            'grupos' => $grupos,
            'grupo' => $grupo,
            'materias' => $materias,
            'docentes' => $docentes,
            'docentesPorMateria' => $docentesPorMateria,
            'disponibilidad_docentes' => $disponibilidadDocentes,
            'salones' => $salones,
            'asignaciones' => $asignaciones,
            'cantidades' => $cantidades,
            'alumnos_grupo' => $alumnosGrupo,
            'ocupaciones_docentes' => $ocupacionesDocentes,
            'ocupaciones_salones' => $ocupacionesSalones,
            'plantillas' => $this->plantillasParaMostrar($grupo, $filtros['id_plan'] ?? null),
            'dias' => self::DIAS,
            'bloques' => self::BLOQUES,
            'filtros' => $filtros,
        ]);
    }

    public function guardar(Request $request)
    {
        $grupo = Grupo::with('semestre')->find($request->input('id_grupo'));
        $bloquesClase = array_values(array_filter(self::BLOQUES, fn ($bloque) => $bloque['tipo'] === 'clase'));
        $inicios = array_column($bloquesClase, 'inicio');
        $fines = array_column($bloquesClase, 'fin');

        $validator = Validator::make($request->all(), [
            'id_plan' => ['required', 'exists:planes_estudio,id_plan'],
            'id_grupo' => ['required', 'exists:grupos,id_grupo'],
            'celdas' => ['nullable', 'array'],
            'celdas.*.dia' => ['required', Rule::in(self::DIAS)],
            'celdas.*.inicio' => ['required', Rule::in($inicios)],
            'celdas.*.fin' => ['required', Rule::in($fines)],
            'celdas.*.id_materia' => ['required', 'exists:materias,id_materia'],
            'celdas.*.id_docente' => ['required', 'exists:docentes,id_docente'],
            'celdas.*.id_salon' => [
                'required',
                Rule::exists('salones', 'id_salon')->where('is_active', true),
            ],
        ], [
            'id_plan.required' => 'Selecciona el plan de estudios.',
            'id_grupo.required' => 'Selecciona el grupo.',
            'celdas.*.dia.required' => 'Cada celda necesita un día.',
            'celdas.*.inicio.required' => 'Cada celda necesita una hora de inicio.',
            'celdas.*.fin.required' => 'Cada celda necesita una hora de fin.',
            'celdas.*.id_materia.required' => 'Selecciona una materia para cada celda.',
            'celdas.*.id_docente.required' => 'Selecciona un docente para cada celda.',
            'celdas.*.id_salon.required' => 'Selecciona un salón para cada celda.',
            'celdas.*.id_salon.exists' => 'El salón seleccionado no está activo.',
        ]);

        $validator->after(function ($validator) use ($request, $grupo, $inicios, $fines) {
            if (! $grupo) {
                return;
            }

            $periodo = Periodo::where('habilitado', true)->first();
            if ($periodo && ! $periodo->contieneSemestre($grupo->semestre)) {
                $validator->errors()->add(
                    'id_grupo',
                    'El grupo no pertenece a los semestres del periodo habilitado.'
                );
            }

            $alumnosGrupo = $this->alumnosDelGrupo($grupo);

            if ((int) $request->input('id_plan') !== $grupo->id_plan) {
                $validator->errors()->add('id_plan', 'El plan seleccionado no corresponde al grupo.');
            }

            $celdas = is_array($request->input('celdas')) ? $request->input('celdas') : [];

            $claves = collect($celdas)->map(fn ($celda) => implode('|', [
                $celda['dia'] ?? '',
                $celda['inicio'] ?? '',
                $celda['fin'] ?? '',
            ]));

            if ($claves->count() !== $claves->unique()->count()) {
                $validator->errors()->add('celdas', 'Hay celdas repetidas en el horario.');
            }

            $clavesDocentesEnviadas = [];
            $clavesSalonesEnviadas = [];

            $materiasIds = collect($celdas)->pluck('id_materia')->filter()->map(fn($id)=>(int)$id)->unique()->values()->all();
            $docentesCalificadosPorMateria = empty($materiasIds)
                ? collect()
                : DB::table('materia_docente')->whereIn('id_materia', $materiasIds)->get()
                    ->groupBy('id_materia')
                    ->map(fn($rows) => $rows->pluck('id_docente')->map(fn($id)=>(int)$id)->unique()->values()->all());

            $docentesIds = collect($celdas)
                ->pluck('id_docente')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $disponibilidadPorDocente = empty($docentesIds)
                ? collect()
                : DB::table('horarios_trabajo_docente')
                    ->whereIn('id_docente', $docentesIds)
                    ->get(['id_docente', 'dia_semana', 'hora_inicio', 'hora_fin'])
                    ->groupBy('id_docente')
                    ->map(fn ($filas) => $filas->map(fn ($fila) => HorariosPortal::claveCelda(
                        $fila->dia_semana,
                        substr((string) $fila->hora_inicio, 0, 8),
                        substr((string) $fila->hora_fin, 0, 8)
                    ))->unique()->values()->all());

            foreach ($celdas as $index => $celda) {
                $inicio = $celda['inicio'] ?? null;
                $fin = $celda['fin'] ?? null;

                if ($inicio && $fin && array_search($inicio, $inicios, true) !== array_search($fin, $fines, true)) {
                    $validator->errors()->add("celdas.{$index}.fin", 'La hora de fin no corresponde al bloque.');
                }

                $idMateria = $celda['id_materia'] ?? null;
                if ($idMateria && ! $this->materiasDisponibles($grupo)->whereKey($idMateria)->exists()) {
                    $validator->errors()->add(
                        "celdas.{$index}.id_materia",
                        'La materia no pertenece al plan, semestre y área del grupo.'
                    );
                }

                $idDocente = $celda['id_docente'] ?? null;
                if ($idDocente && ! Docente::whereKey($idDocente)->where('is_active', true)->exists()) {
                    $validator->errors()->add("celdas.{$index}.id_docente", 'El docente seleccionado no está activo.');
                }

                if ($idDocente && ($celda['dia'] ?? null) && $inicio) {
                    $disponibles = $disponibilidadPorDocente->get(
                        (int) $idDocente,
                        $disponibilidadPorDocente->get((string) $idDocente, [])
                    );

                    if (! empty($disponibles) && ! in_array($claves[$index], $disponibles, true)) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_docente",
                            'El docente no tiene ese bloque dentro de su horario de trabajo.'
                        );
                    }
                }

                if ($idDocente && $idMateria) {
                    $calificados = $docentesCalificadosPorMateria->get(
                        (int) $idMateria,
                        $docentesCalificadosPorMateria->get((string) $idMateria, [])
                    );

                    if (empty($calificados)) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_docente",
                            'La materia seleccionada no tiene docentes calificados en el catálogo del plan de estudios.'
                        );
                    } elseif (! in_array((int) $idDocente, $calificados, true)) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_docente",
                            'El docente seleccionado no está calificado para esta materia.'
                        );
                    }
                }

                if ($idDocente && ($celda['dia'] ?? null) && $inicio) {
                    $claveDocente = $idDocente.'@'.$claves[$index];
                    if (isset($clavesDocentesEnviadas[$claveDocente])) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_docente",
                            'El mismo docente no puede impartir dos clases en ese día y hora.'
                        );
                    }
                    $clavesDocentesEnviadas[$claveDocente] = true;

                    $solapado = Horario::where('dia_semana', $celda['dia'])
                        ->where('hora_inicio', $inicio)
                        ->whereHas('clase', function ($query) use ($idDocente, $grupo) {
                            $query->where('id_docente', $idDocente)
                                ->where('id_grupo', '!=', $grupo->id_grupo)
                                ->where('is_active', true);
                        })
                        ->exists();

                    if ($solapado) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_docente",
                            'El docente ya tiene clase asignada en ese día y hora en otro horario.'
                        );
                    }
                }

                $idSalon = $celda['id_salon'] ?? null;
                if ($idSalon) {
                    $salon = Salon::find($idSalon);
                    if ($salon && $salon->capacidad < $alumnosGrupo) {
                        $validator->errors()->add(
                            "celdas.{$index}.id_salon",
                            "El salón solo tiene capacidad para {$salon->capacidad} alumnos y el grupo tiene "
                                ."{$alumnosGrupo} alumnos activos."
                        );
                    }

                    if ($salon && ($celda['dia'] ?? null) && $inicio) {
                        $claveSalon = $idSalon.'@'.$claves[$index];
                        if (isset($clavesSalonesEnviadas[$claveSalon])) {
                            $validator->errors()->add(
                                "celdas.{$index}.id_salon",
                                'El mismo salón no puede asignarse a dos clases en ese día y hora.'
                            );
                        }
                        $clavesSalonesEnviadas[$claveSalon] = true;

                        $ocupado = Horario::where('dia_semana', $celda['dia'])
                            ->where('hora_inicio', $inicio)
                            ->where('id_salon', $idSalon)
                            ->whereHas('clase', function ($query) use ($grupo) {
                                $query->where('id_grupo', '!=', $grupo->id_grupo)
                                    ->where('is_active', true);
                            })
                            ->exists();

                        if ($ocupado) {
                            $validator->errors()->add(
                                "celdas.{$index}.id_salon",
                                'El salón ya está ocupado en ese día y hora en otro horario.'
                            );
                        }
                    }
                }
            }

            $conteoDocentes = collect($celdas)->countBy(fn ($celda) => $celda['id_docente'] ?? null);
            foreach ($conteoDocentes as $idDocente => $total) {
                if (! $idDocente) {
                    continue;
                }

                $docente = Docente::find($idDocente);
                if (! $docente) {
                    continue;
                }

                $externas = Horario::whereHas('clase', function ($query) use ($idDocente, $grupo) {
                    $query->where('id_docente', $idDocente)
                        ->where('id_grupo', '!=', $grupo->id_grupo)
                        ->where('is_active', true);
                })->count();

                if ($externas + $total > $docente->horas_semanales) {
                    $validator->errors()->add(
                        'celdas',
                        $docente->nombreCompleto().' supera su tope de '.$docente->horas_semanales
                            .' horas semanales ('.$total.' en este horario + '.$externas.' en otros grupos).'
                    );
                }
            }

            $conteo = collect($celdas)->countBy(fn ($celda) => $celda['id_materia'] ?? null);
            foreach ($conteo as $idMateria => $total) {
                if (! $idMateria) {
                    continue;
                }

                $materia = Materia::find($idMateria);
                if ($materia && $total > $materia->horas_semana) {
                    $validator->errors()->add(
                        'celdas',
                        "{$materia->nombre} supera el límite de {$materia->horas_semana} horas semanales ({$total} asignadas)."
                    );
                }
            }

            // Una materia solo puede tener un docente en este horario: todas sus
            // horas deben impartirlas el mismo profesor.
            $docentesPorMateria = collect($celdas)
                ->filter(fn ($celda) => ! empty($celda['id_materia']) && ! empty($celda['id_docente']))
                ->groupBy(fn ($celda) => (int) $celda['id_materia'])
                ->map(fn ($filas) => $filas->pluck('id_docente')->map(fn ($id) => (int) $id)->unique());

            foreach ($docentesPorMateria as $idMateria => $idsDocente) {
                if ($idsDocente->count() <= 1) {
                    continue;
                }

                $materia = Materia::find($idMateria);
                $validator->errors()->add(
                    'celdas',
                    'La materia '.($materia?->nombre ?? 'seleccionada').' solo puede tener un docente en este horario.'
                );
            }
        });

        $validator->validate();

        $celdas = is_array($request->input('celdas')) ? $request->input('celdas') : [];

        DB::transaction(function () use ($celdas, $grupo) {
            $clasesAnteriores = Clase::where('id_grupo', $grupo->id_grupo)->get();

            if ($clasesAnteriores->isNotEmpty()) {
                $ids = $clasesAnteriores->pluck('id_clase')->all();
                Horario::whereIn('id_clase', $ids)->delete();

                $clasesAnteriores->each(function (Clase $clase) {
                    if (DB::table('criterios_evaluacion')->where('id_clase', $clase->id_clase)->exists()) {
                        $clase->update(['is_active' => false]);
                    } else {
                        $clase->delete();
                    }
                });
            }

            foreach ($celdas as $celda) {
                $clase = Clase::firstOrCreate([
                    'id_materia' => (int) $celda['id_materia'],
                    'id_docente' => (int) $celda['id_docente'],
                    'id_grupo' => $grupo->id_grupo,
                ], ['is_active' => true]);

                if (! $clase->is_active) {
                    $clase->update(['is_active' => true]);
                }

                Horario::create([
                    'id_clase' => $clase->id_clase,
                    'dia_semana' => $celda['dia'],
                    'hora_inicio' => $celda['inicio'],
                    'hora_fin' => $celda['fin'],
                    'id_salon' => (int) $celda['id_salon'],
                ]);
            }

            BitacoraService::registrar(
                'horarios',
                'EDICION',
                'Horario guardado para el grupo '.$grupo->nombre.' ('.count($celdas).' celdas).',
                $grupo->id_grupo
            );
        });

        return redirect()->route('admin.horarios.index', [
            'id_plan' => $grupo->id_plan,
            'id_grupo' => $grupo->id_grupo,
        ])->with('status', 'Horario guardado correctamente.');
    }

    public function guardarPlantilla(Request $request)
    {
        $grupo = Grupo::with(['semestre', 'plan', 'area'])->find($request->input('id_grupo'));
        if (! $grupo) {
            return back()->withErrors(['id_grupo' => 'Selecciona un grupo válido.']);
        }

        $celdas = is_array($request->input('celdas')) ? array_values($request->input('celdas')) : [];
        if (empty($celdas)) {
            return back()->withErrors(['celdas' => 'No hay celdas para guardar como plantilla. Asigna el horario primero.']);
        }

        $nombre = trim((string) $request->input('nombre_plantilla', ''));
        if ($nombre === '') {
            $nombre = 'Plantilla '.($grupo->plan?->clave ?? 'plan').' - '.($grupo->semestre?->nombre ?? 'semestre').($grupo->area ? ' - '.$grupo->area->nombre : '');
        }

        $payload = collect($celdas)->map(function ($celda) {
            return [
                'dia' => $celda['dia'] ?? null,
                'inicio' => $celda['inicio'] ?? null,
                'fin' => $celda['fin'] ?? null,
                'id_materia' => isset($celda['id_materia']) ? (int) $celda['id_materia'] : null,
                'id_docente' => isset($celda['id_docente']) ? (int) $celda['id_docente'] : null,
                'id_salon' => isset($celda['id_salon']) ? (int) $celda['id_salon'] : null,
            ];
        })->filter(fn ($c) => $c['dia'] && $c['inicio'] && $c['fin'] && $c['id_materia'] && $c['id_docente'] && $c['id_salon'])->values()->all();

        $plantilla = \App\Models\PlantillaHorario::updateOrCreate(
            [
                'id_grupo' => $grupo->id_grupo,
                'nombre' => $nombre,
            ],
            [
                'id_plan' => $grupo->id_plan,
                'id_semestre' => $grupo->id_semestre,
                'id_area_propedeutica' => $grupo->id_area_propedeutica,
                'celdas_json' => $payload,
                'creado_por' => auth()->id(),
            ]
        );

        BitacoraService::registrar(
            'plantillas_horario',
            'EDICION',
            'Plantilla de horario guardada para el grupo '.$grupo->etiqueta().': '.$plantilla->nombre.' ('.count($payload).' celdas).',
            $plantilla->id_plantilla_horario
        );

        return redirect()->route('admin.horarios.index', [
            'id_plan' => $grupo->id_plan,
            'id_grupo' => $grupo->id_grupo,
        ])->with('status', 'Plantilla de horario guardada para este grupo.');    }

    /**
     * Carga una plantilla guardada en el grupo seleccionado.
     */
    public function cargarPlantilla(Request $request, PlantillaHorario $plantilla)
    {
        $datos = $request->validate([
            'id_grupo' => ['required', 'exists:grupos,id_grupo'],
        ], [
            'id_grupo.required' => 'Selecciona el grupo donde se cargará la plantilla.',
            'id_grupo.exists' => 'El grupo seleccionado no es válido.',
        ]);

        $grupo = Grupo::with(['semestre', 'plan', 'area'])->findOrFail($datos['id_grupo']);
        $periodo = Periodo::where('habilitado', true)->first();

        if ($periodo && ! $periodo->contieneSemestre($grupo->semestre)) {
            return redirect()
                ->route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo])
                ->withErrors(['plantilla' => 'El grupo no pertenece a los semestres del periodo habilitado.']);
        }

        if ($plantilla->id_grupo && (int) $plantilla->id_grupo !== (int) $grupo->id_grupo) {
            return redirect()
                ->route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo])
                ->withErrors(['plantilla' => 'La plantilla pertenece a otro grupo. Cada grupo tiene sus propias plantillas.']);
        }

        if (! $plantilla->id_grupo && ((int) $plantilla->id_plan !== (int) $grupo->id_plan
            || (int) $plantilla->id_semestre !== (int) $grupo->id_semestre
            || (int) ($plantilla->id_area_propedeutica ?? 0) !== (int) ($grupo->id_area_propedeutica ?? 0))) {
            return redirect()
                ->route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo])
                ->withErrors(['plantilla' => 'La plantilla no corresponde al grupo seleccionado.']);
        }

        $aplicadas = $this->plantillas->aplicar($grupo, $plantilla);

        BitacoraService::registrar(
            'horarios',
            'EDICION',
            "Plantilla {$plantilla->nombre} cargada en el grupo {$grupo->etiqueta()} ({$aplicadas} bloques).",
            $grupo->id_grupo
        );

        return redirect()->route('admin.horarios.index', [
            'id_plan' => $grupo->id_plan,
            'id_grupo' => $grupo->id_grupo,
        ])->with('status', "Plantilla cargada: {$aplicadas} bloque(s) aplicados al grupo.");
    }

    /**
     * Plantillas visibles para el plan/semestre del grupo seleccionado.
     *
     * @return array<int, array<string, mixed>>
     */
    private function plantillasParaMostrar(?Grupo $grupo, mixed $idPlan): array
    {
        $consulta = PlantillaHorario::with(['plan', 'semestre', 'area', 'grupo']);

        if ($grupo) {
            $consulta->where('id_grupo', $grupo->id_grupo);
        } else {
            // Sin grupo seleccionado no se muestran plantillas de otros grupos.
            return [];
        }

        $plantillas = $consulta->orderByDesc('updated_at')->limit(50)->get();
        if ($plantillas->isEmpty()) {
            return [];
        }

        $celdas = $plantillas->flatMap(fn (PlantillaHorario $plantilla) => $plantilla->celdas());

        $materias = Materia::whereIn(
            'id_materia',
            $celdas->pluck('id_materia')->filter()->map(fn ($id) => (int) $id)->unique()->all()
        )->pluck('nombre', 'id_materia');

        $docentes = Docente::whereIn(
            'id_docente',
            $celdas->pluck('id_docente')->filter()->map(fn ($id) => (int) $id)->unique()->all()
        )->get()->mapWithKeys(fn (Docente $docente) => [$docente->id_docente => $docente->nombreCompleto()]);

        $salones = Salon::whereIn(
            'id_salon',
            $celdas->pluck('id_salon')->filter()->map(fn ($id) => (int) $id)->unique()->all()
        )->pluck('clave', 'id_salon');

        return $plantillas->map(function (PlantillaHorario $plantilla) use ($grupo, $materias, $docentes, $salones) {
            $compatible = $grupo
                && (int) $plantilla->id_grupo === (int) $grupo->id_grupo;

            $celdas = collect($plantilla->celdas())->map(fn (array $celda) => [
                'dia' => ($celda['dia'] ?? null) === 'Miercoles' ? 'Miércoles' : ($celda['dia'] ?? '—'),
                'horario' => substr((string) ($celda['inicio'] ?? ''), 0, 5)
                    .' a '.substr((string) ($celda['fin'] ?? ''), 0, 5),
                'materia' => $materias[(int) ($celda['id_materia'] ?? 0)] ?? 'Materia no disponible',
                'docente' => $docentes[(int) ($celda['id_docente'] ?? 0)] ?? 'Docente no disponible',
                'salon' => $salones[(int) ($celda['id_salon'] ?? 0)] ?? 'Salón no disponible',
            ])->all();

            return [
                'id' => $plantilla->id_plantilla_horario,
                'nombre' => $plantilla->nombre,
                'plan' => $plantilla->plan?->clave ?? '—',
                'semestre' => $plantilla->semestre?->numero_semestre,
                'area' => $plantilla->area?->nombre ?? 'Tronco común',
                'celdas_count' => count($celdas),
                'actualizada' => $plantilla->updated_at?->format('d/m/Y H:i') ?? '—',
                'compatible' => (bool) $compatible,
                'celdas' => $celdas,
            ];
        })->values()->all();
    }

    private function materiasDisponibles(Grupo $grupo)
    {
        $consulta = Materia::where('id_plan', $grupo->id_plan)
            ->where('id_semestre', $grupo->id_semestre)
            ->where('is_active', true);

        $numeroSemestre = $grupo->semestre?->numero_semestre;
        if (in_array($numeroSemestre, [5, 6], true)) {
            if ($grupo->id_area_propedeutica) {
                $consulta->where(function ($query) use ($grupo) {
                    $query->where('es_tronco_comun', true)
                        ->orWhere('id_area_propedeutica', $grupo->id_area_propedeutica);
                });
            } else {
                $consulta->where('es_tronco_comun', true);
            }
        }

        return $consulta->orderBy('nombre');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function asignacionesDeGrupo(Grupo $grupo): array
    {
        return Horario::with(['clase.materia', 'clase.docente', 'salon'])
            ->whereHas('clase', function ($query) use ($grupo) {
                $query->where('id_grupo', $grupo->id_grupo)
                    ->where('is_active', true);
            })
            ->get()
            ->mapWithKeys(function (Horario $horario) {
                $clave = implode('|', [
                    $horario->dia_semana,
                    substr((string) $horario->hora_inicio, 0, 8),
                    substr((string) $horario->hora_fin, 0, 8),
                ]);

                return [$clave => [
                    'id_materia' => $horario->clase->id_materia,
                    'id_docente' => $horario->clase->id_docente,
                    'id_salon' => $horario->id_salon,
                    'materia' => $horario->clase->materia?->nombre ?? '—',
                    'docente' => $horario->clase->docente?->nombreCompleto() ?? '—',
                    'salon' => $horario->salon?->clave ?? '—',
                ]];
            })
            ->all();
    }

    private function formacionDocente(Docente $docente): string
    {
        $partes = [
            'Licenciatura: '.($docente->licenciatura ?: 'No registrada'),
            'Especialidad: '.($docente->especialidad ?: 'No reporta'),
            'Maestría: '.($docente->maestria ?: 'No reporta'),
            'Doctorado: '.($docente->doctorado ?: 'No reporta'),
            'Tope: '.$docente->horas_semanales.' h',
        ];

        return implode(' · ', $partes);
    }

    /**
     * Alumnos efectivamente asignados al grupo. Las bajas definitivas y los graduados no cuentan.
     */
    private function alumnosDelGrupo(Grupo $grupo): int
    {
        return Alumno::where('id_grupo', $grupo->id_grupo)
            ->whereNotIn('id_estado_alumno', [EstadoAlumno::BAJA_DEFINITIVA, EstadoAlumno::GRADUADO])
            ->count();
    }

    private function cargaDocente(int $idDocente): int
    {
        return Horario::whereHas('clase', function ($query) use ($idDocente) {
            $query->where('id_docente', $idDocente)
                ->where('is_active', true);
        })->count();
    }

    /**
     * Celdas ya ocupadas por otros grupos, agrupadas por docente y por salón.
     * Se usan para bloquear en la interfaz los horarios que provocarían un empalme.
     *
     * @return array{0: array<int, array<int, string>>, 1: array<int, array<int, string>>}
     */
    private function ocupacionesOtrosGrupos(?Grupo $grupo): array
    {
        if (! $grupo) {
            return [[], []];
        }

        $docentes = [];
        $salones = [];

        Horario::with('clase')
            ->whereHas('clase', function ($query) use ($grupo) {
                $query->where('id_grupo', '!=', $grupo->id_grupo)
                    ->where('is_active', true);
            })
            ->get(['id_clase', 'dia_semana', 'hora_inicio', 'hora_fin', 'id_salon'])
            ->each(function (Horario $horario) use (&$docentes, &$salones) {
                $clave = implode('|', [
                    $horario->dia_semana,
                    substr((string) $horario->hora_inicio, 0, 8),
                    substr((string) $horario->hora_fin, 0, 8),
                ]);

                $idDocente = (int) ($horario->clase?->id_docente ?? 0);
                if ($idDocente) {
                    $docentes[$idDocente][] = $clave;
                }

                $idSalon = (int) $horario->id_salon;
                if ($idSalon) {
                    $salones[$idSalon][] = $clave;
                }
            });

        return [$docentes, $salones];
    }
}

