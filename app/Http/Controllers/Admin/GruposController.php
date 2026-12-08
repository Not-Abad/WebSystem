<?php

namespace App\Http\Controllers\Admin;

/**
 * Gestion de grupos academicos por periodo.
 *
 * Existen dos periodos institucionales y solo uno puede estar habilitado. Al
 * entrar al periodo habilitado se listan sus semestres; al inspeccionar un
 * semestre se precargan los grupos base (G-N o 5A-5D por especialidad), se
 * define el plan compartido y se da acceso a crear/cargar/guardar el horario.
 */
use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\AreaPropedeutica;
use App\Models\EstadoAlumno;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\PlanEstudio;
use App\Models\PlantillaHorario;
use App\Models\PlantillaPeriodo;
use App\Models\PlantillaSemestre;
use App\Models\Semestre;
use App\Services\BitacoraService;
use App\Services\PlantillaHorarioService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GruposController extends Controller
{
    /** Letras de los grupos base de 1.º a 4.º semestre. */
    private const LETRAS_BASE = ['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'];

    /** Letras de los cuatro grupos por especialidad de 5.º y 6.º. */
    private const LETRAS_ESPECIALIDAD = ['A', 'B', 'C', 'D'];

    public function __construct(private readonly PlantillaHorarioService $plantillas)
    {
    }

    public function index(Request $request)
    {
        $periodos = Periodo::orderBy('fecha_inicio')->get();
        $periodoHabilitado = $periodos->firstWhere('habilitado', true);

        return view('admin.grupos.index', [
            'titulo' => 'Grupos y clases',
            'subtitulo' => 'Elige el periodo académico. Solo puede estar habilitado uno a la vez.',
            'icono' => 'fa-layer-group',
            'etiqueta' => 'Administrador',
            'periodos' => $periodos,
            'periodoHabilitado' => $periodoHabilitado,
        ]);
    }

    public function actualizarPeriodo(Request $request, Periodo $periodo)
    {
        $anioActual = (int) now()->format('Y');
        $rango = $periodo->rangoFechasPermitido($anioActual);

        $datos = $request->validate([
            'fecha_inicio' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$rango['inicio_min'],
                'before_or_equal:'.$rango['inicio_max'],
            ],
            'fecha_fin' => [
                'required',
                'date_format:Y-m-d',
                'after:fecha_inicio',
                'after_or_equal:'.$rango['fin_min'],
                'before_or_equal:'.$rango['fin_max'],
            ],
        ], [
            'fecha_inicio.required' => 'Ingresa la fecha de inicio del periodo.',
            'fecha_inicio.date_format' => 'La fecha de inicio debe tener el formato AAAA-MM-DD.',
            'fecha_inicio.after_or_equal' => 'La fecha de inicio solo puede estar en '.($rango['mes_inicio'] === 8 ? 'agosto' : 'febrero').' del año en curso ('.$rango['anio_inicio'].').',
            'fecha_inicio.before_or_equal' => 'La fecha de inicio solo puede estar en '.($rango['mes_inicio'] === 8 ? 'agosto' : 'febrero').' del año en curso ('.$rango['anio_inicio'].').',
            'fecha_fin.required' => 'Ingresa la fecha de fin del periodo.',
            'fecha_fin.date_format' => 'La fecha de fin debe tener el formato AAAA-MM-DD.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
            'fecha_fin.after_or_equal' => 'La fecha de fin solo puede estar en '.($rango['mes_fin'] === 1 ? 'enero' : 'julio').' del año en curso ('.$rango['anio_fin'].').',
            'fecha_fin.before_or_equal' => 'La fecha de fin solo puede estar en '.($rango['mes_fin'] === 1 ? 'enero' : 'julio').' del año en curso ('.$rango['anio_fin'].').',
        ]);

        DB::transaction(function () use ($periodo, $datos) {
            $periodo->update($datos);

            // Los grupos no capturan vencimiento propio: heredan el fin del periodo.
            $this->actualizarVencimientoGrupos($periodo);

            BitacoraService::registrar(
                'periodos_academicos',
                'EDICION',
                "Fechas del periodo {$periodo->nombre}: {$periodo->fecha_inicio->format('d/m/Y')} al {$periodo->fecha_fin->format('d/m/Y')}.",
                $periodo->id_periodo
            );
        });

        return redirect()->route('admin.grupos.index')
            ->with('status', 'Fechas del periodo actualizadas correctamente.');
    }

    public function habilitarPeriodo(Periodo $periodo)
    {
        DB::transaction(function () use ($periodo) {
            // Solo un periodo puede estar habilitado: habilitar este desactiva el otro.
            Periodo::where('id_periodo', '!=', $periodo->id_periodo)->update(['habilitado' => false]);
            $periodo->update(['habilitado' => true]);

            $this->actualizarVencimientoGrupos($periodo);

            BitacoraService::registrar(
                'periodos_academicos',
                'EDICION',
                "Habilitación del periodo {$periodo->nombre}; los demás periodos quedaron deshabilitados.",
                $periodo->id_periodo
            );
        });

        return redirect()->route('admin.grupos.periodo', $periodo)
            ->with('status', "Periodo {$periodo->nombre} habilitado. Ya puedes entrar a sus semestres.");
    }

    public function show(Periodo $periodo)
    {
        if (! $periodo->habilitado) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede entrar al periodo habilitado. Habilita este periodo primero.']);
        }

        $semestres = $periodo->semestres()->map(function (Semestre $semestre) {
            $definiciones = $this->definicionesColeccion($semestre);
            $grupos = Grupo::with('plan')
                ->where('id_semestre', $semestre->id_semestre)
                ->get()
                ->filter(fn (Grupo $grupo) => $this->esGrupoBase($grupo, $definiciones));
            $planes = $grupos->pluck('id_plan')->filter()->unique();

            return [
                'semestre' => $semestre,
                'grupos' => $grupos->count(),
                'plan' => $planes->isEmpty()
                    ? null
                    : ($planes->count() === 1 ? $grupos->first()->plan?->nombre : 'Varios planes'),
                'con_horario' => $grupos->filter(fn (Grupo $grupo) => $grupo->clases()->where('is_active', true)->exists())->count(),
                'precargados' => $definiciones->count(),
            ];
        });

        return view('admin.grupos.periodo', [
            'titulo' => $periodo->nombre,
            'subtitulo' => 'Semestres del periodo habilitado. Inspecciona uno para ver y administrar sus grupos.',
            'icono' => 'fa-calendar-days',
            'etiqueta' => 'Grupos y clases',
            'periodo' => $periodo,
            'semestres' => $semestres,
            'plantillasPeriodo' => PlantillaPeriodo::where('id_periodo', $periodo->id_periodo)->orderByDesc('updated_at')->get(),
        ]);
    }

    public function semestre(Periodo $periodo, Semestre $semestre)
    {
        if (! $periodo->habilitado) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede entrar al periodo habilitado.']);
        }

        if (! $periodo->contieneSemestre($semestre)) {
            return redirect()->route('admin.grupos.periodo', $periodo)
                ->withErrors(['semestre' => 'Ese semestre no pertenece al periodo seleccionado.']);
        }

        $this->precargarGruposBase($periodo, $semestre);

        $definiciones = $this->definicionesColeccion($semestre);
        $grupos = Grupo::with(['plan', 'area', 'semestre'])
            ->withCount(['alumnos', 'clases'])
            ->where('id_semestre', $semestre->id_semestre)
            ->get()
            ->filter(fn (Grupo $grupo) => $this->esGrupoBase($grupo, $definiciones))
            ->sortBy(fn (Grupo $grupo) => sprintf('%05d-%s', $grupo->id_area_propedeutica ?? 0, $grupo->nombre))
            ->values();

        $planCompartido = $grupos->pluck('id_plan')->filter()->unique();
        $idPlanCompartido = $planCompartido->count() === 1 ? (int) $planCompartido->first() : null;

        $plantillas = PlantillaHorario::whereIn('id_grupo', $grupos->pluck('id_grupo'))
            ->get()
            ->groupBy('id_grupo');

        $plantillasPorGrupo = $grupos->mapWithKeys(function (Grupo $grupo) use ($plantillas) {
            return [$grupo->id_grupo => $plantillas->has($grupo->id_grupo)];
        });

        $plantillasSemestre = PlantillaSemestre::where('id_periodo', $periodo->id_periodo)
            ->where('id_semestre', $semestre->id_semestre)
            ->orderByDesc('updated_at')
            ->get();

        return view('admin.grupos.semestre', [
            'titulo' => $semestre->nombreCompleto(),
            'subtitulo' => 'Los grupos precargados no se eliminan ni se renombran: solo se define el plan del semestre y su horario.',
            'icono' => 'fa-users-rectangle',
            'etiqueta' => 'Grupos y clases',
            'periodo' => $periodo,
            'semestre' => $semestre,
            'grupos' => $grupos,
            'planes' => PlanEstudio::where('is_active', true)->orderBy('clave')->pluck('nombre', 'id_plan'),
            'idPlanCompartido' => $idPlanCompartido,
            'plantillasPorGrupo' => $plantillasPorGrupo,
            'plantillasSemestre' => $plantillasSemestre,
        ]);
    }

    public function actualizarPlanSemestre(Request $request, Periodo $periodo, Semestre $semestre)
    {
        if (! $periodo->habilitado) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede entrar al periodo habilitado.']);
        }

        if (! $periodo->contieneSemestre($semestre)) {
            return redirect()->route('admin.grupos.periodo', $periodo)
                ->withErrors(['semestre' => 'Ese semestre no pertenece al periodo seleccionado.']);
        }

        $datos = $request->validate([
            'id_plan' => ['required', 'exists:planes_estudio,id_plan'],
        ], [
            'id_plan.required' => 'Selecciona el plan de estudios del semestre.',
            'id_plan.exists' => 'El plan de estudios seleccionado no es válido.',
        ]);

        DB::transaction(function () use ($periodo, $semestre, $datos) {
            // Todos los grupos del semestre comparten el mismo plan.
            $this->precargarGruposBase($periodo, $semestre, (int) $datos['id_plan']);

            Grupo::where('id_semestre', $semestre->id_semestre)->update([
                'id_plan' => (int) $datos['id_plan'],
                'fecha_conclusion' => $periodo->fecha_fin->format('Y-m-d'),
                'habilitado' => true,
            ]);

            $plan = PlanEstudio::find($datos['id_plan']);

            BitacoraService::registrar(
                'grupos',
                'EDICION',
                "Plan del semestre {$semestre->numero_semestre} actualizado a {$plan?->clave} para todos sus grupos.",
                $semestre->id_semestre
            );
        });

        return redirect()->route('admin.grupos.semestre', [$periodo, $semestre])
            ->with('status', 'Plan de estudios aplicado a todos los grupos del semestre.');
    }

    public function guardarPlantillaPeriodo(Request $request, Periodo $periodo)
    {
        if (! $periodo->habilitado) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede trabajar en el periodo habilitado.']);
        }

        $base = 'Plantilla '.$periodo->nombre.' completa';
        $existentes = PlantillaPeriodo::where('id_periodo', $periodo->id_periodo)
            ->where('nombre', 'like', $base.' v%')
            ->pluck('nombre');
        $maxVersion = 0;
        foreach ($existentes as $n) {
            if (preg_match('/ v(\d+)$/', (string) $n, $m)) {
                $maxVersion = max($maxVersion, (int) $m[1]);
            }
        }
        $nombre = $base.' v'.($maxVersion + 1);

        $payload = $this->payloadPlantillaPeriodo($periodo);
        $totalCeldas = collect($payload['semestres'])->flatMap(fn ($s) => collect($s['grupos'] ?? [])->flatMap(fn ($g) => $g['celdas'] ?? []))->count();

        $plantilla = PlantillaPeriodo::create([
            'id_periodo' => $periodo->id_periodo,
            'nombre' => mb_substr($nombre, 0, 120),
            'payload_json' => $payload,
            'creado_por' => auth()->id(),
        ]);

        BitacoraService::registrar(
            'plantillas_periodo',
            'EDICION',
            'Plantilla global del periodo guardada: '.$plantilla->nombre.' ('.$totalCeldas.' bloques, '.count($payload['semestres']).' semestres).',
            $plantilla->id_plantilla_periodo
        );

        return back()->with('status', 'Plantilla global del periodo guardada ('.$totalCeldas.' bloques en '.count($payload['semestres']).' semestres).');
    }

    public function aplicarPlantillaPeriodo(Request $request, Periodo $periodo, PlantillaPeriodo $plantillaPeriodo)
    {
        if (! $periodo->habilitado) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede trabajar en el periodo habilitado.']);
        }

        $payload = is_array($plantillaPeriodo->payload_json) ? $plantillaPeriodo->payload_json : [];
        $semestresPayload = is_array($payload['semestres'] ?? null) ? $payload['semestres'] : [];
        if (empty($semestresPayload)) {
            return back()->withErrors(['plantilla_periodo' => 'La plantilla del periodo no tiene datos.']);
        }

        $total = 0;
        DB::transaction(function () use ($periodo, $semestresPayload, &$total) {
            $semestres = $periodo->semestres()->keyBy('numero_semestre');
            foreach ($semestresPayload as $semPayload) {
                $numero = (int) ($semPayload['numero_semestre'] ?? 0);
                $semestre = $semestres->get($numero);
                if (! $semestre) {
                    continue;
                }
                $this->precargarGruposBase($periodo, $semestre);
                $grupos = Grupo::where('id_semestre', $semestre->id_semestre)->get();
                foreach ((array) ($semPayload['grupos'] ?? []) as $gPayload) {
                    $grupo = $grupos->first(function (Grupo $g) use ($gPayload) {
                        return $g->nombre === (string) ($gPayload['nombre'] ?? '')
                            && (int) ($g->id_area_propedeutica ?? 0) === (int) ($gPayload['id_area_propedeutica'] ?? 0);
                    });
                    if (! $grupo) {
                        continue;
                    }
                    $celdas = is_array($gPayload['celdas'] ?? null) ? $gPayload['celdas'] : [];
                    if (empty($celdas)) {
                        continue;
                    }
                    $plantillaFake = new PlantillaHorario([
                        'id_plan' => $grupo->id_plan,
                        'id_semestre' => $grupo->id_semestre,
                        'id_area_propedeutica' => $grupo->id_area_propedeutica,
                        'id_grupo' => $grupo->id_grupo,
                        'nombre' => 'Periodo',
                        'celdas_json' => $celdas,
                    ]);
                    $total += $this->plantillas->aplicar($grupo->fresh(['semestre', 'area', 'plan']), $plantillaFake);
                }
            }
        });

        BitacoraService::registrar(
            'plantillas_periodo',
            'EDICION',
            'Plantilla global aplicada al periodo '.$periodo->nombre.': '.$plantillaPeriodo->nombre.' ('.$total.' bloques).',
            $plantillaPeriodo->id_plantilla_periodo
        );

        return back()->with('status', 'Plantilla global aplicada al periodo ('.$total.' bloques precargados). Los bloques con conflicto se omitieron.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPlantillaPeriodo(Periodo $periodo): array
    {
        $semestres = $periodo->semestres();
        $resultado = [];

        foreach ($semestres as $semestre) {
            $grupos = Grupo::with(['clases.horarios'])
                ->where('id_semestre', $semestre->id_semestre)
                ->orderBy('nombre')
                ->get();

            $gruposPayload = [];
            foreach ($grupos as $grupo) {
                $celdas = [];
                foreach ($grupo->clases as $clase) {
                    foreach ($clase->horarios as $horario) {
                        $celdas[] = [
                            'dia' => $horario->dia_semana,
                            'inicio' => substr((string) $horario->hora_inicio, 0, 5),
                            'fin' => substr((string) $horario->hora_fin, 0, 5),
                            'id_materia' => (int) $clase->id_materia,
                            'id_docente' => (int) $clase->id_docente,
                            'id_salon' => (int) $horario->id_salon,
                        ];
                    }
                }

                $gruposPayload[] = [
                    'id_grupo' => $grupo->id_grupo,
                    'nombre' => $grupo->nombre,
                    'id_area_propedeutica' => $grupo->id_area_propedeutica,
                    'id_plan' => $grupo->id_plan,
                    'celdas' => $celdas,
                ];
            }

            $resultado[] = [
                'id_semestre' => $semestre->id_semestre,
                'numero_semestre' => $semestre->numero_semestre,
                'grupos' => $gruposPayload,
            ];
        }

        return [
            'periodo' => $periodo->nombre,
            'id_periodo' => $periodo->id_periodo,
            'semestres' => $resultado,
        ];
    }
    public function guardarPlantillaSemestre(Request $request, Periodo $periodo, Semestre $semestre)
    {
        if (! $periodo->habilitado || ! $periodo->contieneSemestre($semestre)) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede trabajar en el periodo habilitado.']);
        }

        $base = 'Plantilla '.$periodo->nombre.' '.$semestre->numero_semestre.'° semestre v';
        $existentes = PlantillaSemestre::where('id_periodo', $periodo->id_periodo)
            ->where('id_semestre', $semestre->id_semestre)
            ->where('nombre', 'like', $base.'%')
            ->pluck('nombre');
        $maxVersion = 0;
        foreach ($existentes as $n) {
            if (preg_match('/ v(\d+)$/', (string) $n, $m)) {
                $maxVersion = max($maxVersion, (int) $m[1]);
            }
        }
        $nombre = $base.($maxVersion + 1);

        $payload = $this->payloadPlantillaSemestre($periodo, $semestre);
        $totalCeldas = collect($payload['grupos'] ?? [])->flatMap(fn ($g) => $g['celdas'] ?? [])->count();

        $plantilla = PlantillaSemestre::create([
            'id_periodo' => $periodo->id_periodo,
            'id_semestre' => $semestre->id_semestre,
            'nombre' => mb_substr($nombre, 0, 120),
            'payload_json' => $payload,
            'creado_por' => auth()->id(),
        ]);

        BitacoraService::registrar(
            'plantillas_semestre',
            'EDICION',
            'Plantilla semestral guardada: '.$plantilla->nombre.' ('.$totalCeldas.' bloques).',
            $plantilla->id_plantilla_semestre
        );

        return back()->with('status', 'Plantilla semestral guardada ('.$totalCeldas.' bloques).');
    }

    public function aplicarPlantillaSemestre(Request $request, Periodo $periodo, Semestre $semestre, PlantillaSemestre $plantillaSemestre)
    {
        if (! $periodo->habilitado || ! $periodo->contieneSemestre($semestre)) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede trabajar en el periodo habilitado.']);
        }

        if ((int) $plantillaSemestre->id_semestre !== (int) $semestre->id_semestre) {
            return back()->withErrors(['plantilla_semestre' => 'La plantilla no corresponde a este semestre.']);
        }

        $payload = is_array($plantillaSemestre->payload_json) ? $plantillaSemestre->payload_json : [];
        $gruposPayload = is_array($payload['grupos'] ?? null) ? $payload['grupos'] : [];
        if (empty($gruposPayload)) {
            return back()->withErrors(['plantilla_semestre' => 'La plantilla semestral no tiene datos.']);
        }

        $total = 0;
        DB::transaction(function () use ($periodo, $semestre, $gruposPayload, &$total) {
            $this->precargarGruposBase($periodo, $semestre);
            $grupos = Grupo::where('id_semestre', $semestre->id_semestre)->get();
            foreach ($gruposPayload as $gPayload) {
                $grupo = $grupos->first(function (Grupo $g) use ($gPayload) {
                    return $g->nombre === (string) ($gPayload['nombre'] ?? '')
                        && (int) ($g->id_area_propedeutica ?? 0) === (int) ($gPayload['id_area_propedeutica'] ?? 0);
                });
                if (! $grupo) {
                    continue;
                }
                $celdas = is_array($gPayload['celdas'] ?? null) ? $gPayload['celdas'] : [];
                if (empty($celdas)) {
                    continue;
                }
                $plantillaFake = new PlantillaHorario([
                    'id_plan' => $grupo->id_plan,
                    'id_semestre' => $grupo->id_semestre,
                    'id_area_propedeutica' => $grupo->id_area_propedeutica,
                    'id_grupo' => $grupo->id_grupo,
                    'nombre' => 'Semestral',
                    'celdas_json' => $celdas,
                ]);
                $total += $this->plantillas->aplicar($grupo->fresh(['semestre', 'area', 'plan']), $plantillaFake);
            }
        });

        BitacoraService::registrar(
            'plantillas_semestre',
            'EDICION',
            'Plantilla semestral aplicada: '.$plantillaSemestre->nombre.' ('.$total.' bloques).',
            $plantillaSemestre->id_plantilla_semestre
        );

        return back()->with('status', 'Plantilla semestral aplicada ('.$total.' bloques precargados). Los bloques con conflicto se omitieron.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPlantillaSemestre(Periodo $periodo, Semestre $semestre): array
    {
        $grupos = Grupo::with(['clases.horarios'])
            ->where('id_semestre', $semestre->id_semestre)
            ->orderBy('nombre')
            ->get();

        $gruposPayload = [];
        foreach ($grupos as $grupo) {
            $celdas = [];
            foreach ($grupo->clases as $clase) {
                foreach ($clase->horarios as $horario) {
                    $celdas[] = [
                        'dia' => $horario->dia_semana,
                        'inicio' => substr((string) $horario->hora_inicio, 0, 5),
                        'fin' => substr((string) $horario->hora_fin, 0, 5),
                        'id_materia' => (int) $clase->id_materia,
                        'id_docente' => (int) $clase->id_docente,
                        'id_salon' => (int) $horario->id_salon,
                    ];
                }
            }

            $gruposPayload[] = [
                'id_grupo' => $grupo->id_grupo,
                'nombre' => $grupo->nombre,
                'id_area_propedeutica' => $grupo->id_area_propedeutica,
                'id_plan' => $grupo->id_plan,
                'celdas' => $celdas,
            ];
        }

        return [
            'periodo' => $periodo->nombre,
            'id_periodo' => $periodo->id_periodo,
            'id_semestre' => $semestre->id_semestre,
            'numero_semestre' => $semestre->numero_semestre,
            'grupos' => $gruposPayload,
        ];
    }
    public function precargarPlantilla(Periodo $periodo, Semestre $semestre, Grupo $grupo)
    {
        if (! $periodo->habilitado || ! $periodo->contieneSemestre($semestre)) {
            return redirect()->route('admin.grupos.index')
                ->withErrors(['periodo' => 'Solo se puede trabajar en el periodo habilitado.']);
        }

        if ((int) $grupo->id_semestre !== (int) $semestre->id_semestre) {
            return redirect()->route('admin.grupos.semestre', [$periodo, $semestre])
                ->withErrors(['grupo' => 'El grupo no pertenece al semestre seleccionado.']);
        }

        $plantilla = PlantillaHorario::where('id_grupo', $grupo->id_grupo)
            ->orderByDesc('updated_at')
            ->first();

        if (! $plantilla) {
            return redirect()->route('admin.grupos.semestre', [$periodo, $semestre])
                ->withErrors(['plantilla' => 'No hay una plantilla de horario guardada para este plan, semestre y especialidad.']);
        }

        $aplicadas = $this->plantillas->aplicar($grupo->fresh(['semestre', 'area', 'plan']), $plantilla);

        BitacoraService::registrar(
            'horarios',
            'EDICION',
            "Horario precargado del grupo {$grupo->etiqueta()} con la plantilla {$plantilla->nombre} ({$aplicadas} bloques).",
            $grupo->id_grupo
        );

        return redirect()->route('admin.grupos.semestre', [$periodo, $semestre])
            ->with('status', "Horario precargado en el grupo {$grupo->etiqueta()}. Puedes editarlo o guardarlo desde Horarios.");
    }

    /**
     * Muestra la asignación de alumnos de un grupo del semestre inspeccionado.
     *
     * Solo se pueden asignar alumnos preinscritos o activos, con cuenta
     * activa, que pertenezcan al mismo semestre del grupo y que todavía no
     * estén colocados en otro grupo.
     */
    public function alumnos(Request $request, Periodo $periodo, Semestre $semestre, Grupo $grupo)
    {
        $this->validarGrupoDelSemestre($periodo, $semestre, $grupo);

        $grupo->load(['plan', 'area', 'semestre']);

        $miembros = $this->consultaAlumnosDeGrupo($grupo);

        $filtros = [
            'q' => trim((string) $request->query('q', '')),
            'promedio_min' => $request->query('promedio_min', ''),
            'promedio_max' => $request->query('promedio_max', ''),
        ];

        $disponibles = Alumno::with(['usuario', 'estado'])
            ->where('id_semestre', $grupo->id_semestre)
            ->whereNull('id_grupo')
            ->whereIn('id_estado_alumno', [EstadoAlumno::PREINSCRITO, EstadoAlumno::ACTIVO])
            ->whereHas('usuario', fn ($query) => $query->where('is_active', true))
            ->when($filtros['q'] !== '', function ($query) use ($filtros) {
                $q = $filtros['q'];
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('nombre', 'like', $like)
                        ->orWhere('apellido_paterno', 'like', $like)
                        ->orWhere('apellido_materno', 'like', $like)
                        ->orWhere('curp', 'like', $like)
                        ->orWhere('correo', 'like', $like)
                        ->orWhereHas('usuario', fn ($u) => $u->where('username', 'like', $like));
                });
            })
            ->when($filtros['promedio_min'] !== '' && is_numeric($filtros['promedio_min']), function ($query) use ($filtros) {
                $query->where('promedio_general', '>=', (float) $filtros['promedio_min']);
            })
            ->when($filtros['promedio_max'] !== '' && is_numeric($filtros['promedio_max']), function ($query) use ($filtros) {
                $query->where('promedio_general', '<=', (float) $filtros['promedio_max']);
            })
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();

        return view('admin.grupos.alumnos', [
            'titulo' => 'Asignar alumnos',
            'subtitulo' => 'Coloca en el grupo a los alumnos inscritos o preinscritos de este semestre.',
            'icono' => 'fa-user-plus',
            'etiqueta' => 'Grupos y clases',
            'periodo' => $periodo,
            'semestre' => $semestre,
            'grupo' => $grupo,
            'miembros' => $miembros,
            'disponibles' => $disponibles,
            'lugaresDisponibles' => max(0, (int) ($grupo->cupo_maximo ?? 0) - $miembros->count()),
            'filtros' => $filtros,
        ]);
    }

    /**
     * Asigna al grupo los alumnos seleccionados, validando semestre, estado,
     * cuenta activa, cupo y que no estén ya en otro grupo.
     */
    public function asignarAlumnos(Request $request, Periodo $periodo, Semestre $semestre, Grupo $grupo)
    {
        $this->validarGrupoDelSemestre($periodo, $semestre, $grupo);

        $datos = $request->validate([
            'alumnos' => ['required', 'array', 'min:1'],
            'alumnos.*' => ['integer', 'distinct', 'exists:alumnos,id_alumno'],
        ], [
            'alumnos.required' => 'Selecciona al menos un alumno para asignar.',
            'alumnos.array' => 'Selecciona los alumnos que deseas asignar.',
            'alumnos.min' => 'Selecciona al menos un alumno para asignar.',
            'alumnos.*.exists' => 'Uno de los alumnos seleccionados ya no existe.',
        ]);

        $cupoMaximo = (int) ($grupo->cupo_maximo ?? 0);
        $ocupados = Alumno::where('id_grupo', $grupo->id_grupo)->count();

        if ($cupoMaximo > 0 && $ocupados + count($datos['alumnos']) > $cupoMaximo) {
            throw ValidationException::withMessages([
                'alumnos' => 'El grupo solo tiene '.max(0, $cupoMaximo - $ocupados).' lugar(es) disponible(s).',
            ]);
        }

        DB::transaction(function () use ($datos, $grupo, $semestre) {
            $alumnos = Alumno::with('usuario')
                ->whereIn('id_alumno', $datos['alumnos'])
                ->lockForUpdate()
                ->get();

            foreach ($alumnos as $alumno) {
                $this->validarAlumnoAsignable($alumno, $semestre);

                $alumno->update(['id_grupo' => $grupo->id_grupo]);
            }

            BitacoraService::registrar(
                'grupos',
                'EDICION',
                'Asignación de '.$alumnos->count().' alumno(s) al grupo '.$grupo->etiqueta().'.',
                $grupo->id_grupo
            );
        });

        return redirect()->route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo])
            ->with('status', 'Alumnos asignados al grupo correctamente.');
    }

    /**
     * Quita del grupo al alumno indicado sin borrar su expediente ni su semestre.
     */
    public function quitarAlumno(Periodo $periodo, Semestre $semestre, Grupo $grupo, Alumno $alumno)
    {
        $this->validarGrupoDelSemestre($periodo, $semestre, $grupo);

        if ((int) $alumno->id_grupo !== (int) $grupo->id_grupo) {
            return redirect()->route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo])
                ->withErrors(['alumno' => 'El alumno no pertenece a este grupo.']);
        }

        $alumno->update(['id_grupo' => null]);

        BitacoraService::registrar(
            'grupos',
            'EDICION',
            'Se quitó a '.$alumno->nombreCompleto().' del grupo '.$grupo->etiqueta().'.',
            $grupo->id_grupo
        );

        return redirect()->route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo])
            ->with('status', 'Alumno retirado del grupo correctamente.');
    }

    /**
     * @return Collection<int, Alumno>
     */
    private function consultaAlumnosDeGrupo(Grupo $grupo): Collection
    {
        return Alumno::with(['usuario', 'estado'])
            ->where('id_grupo', $grupo->id_grupo)
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Verifica que el periodo esté habilitado y que el grupo pertenezca al
     * semestre inspeccionado.
     */
    private function validarGrupoDelSemestre(Periodo $periodo, Semestre $semestre, Grupo $grupo): void
    {
        if (! $periodo->habilitado
            || ! $periodo->contieneSemestre($semestre)
            || (int) $grupo->id_semestre !== (int) $semestre->id_semestre) {
            throw ValidationException::withMessages([
                'grupo' => 'Solo se puede trabajar con grupos del periodo y semestre habilitados.',
            ]);
        }
    }

    /**
     * Reglas compartidas al asignar alumnos a un grupo.
     */
    private function validarAlumnoAsignable(Alumno $alumno, Semestre $semestre): void
    {
        if ((int) $alumno->id_semestre !== (int) $semestre->id_semestre) {
            throw ValidationException::withMessages([
                'alumnos' => $alumno->nombreCompleto().' no pertenece al semestre '.$semestre->nombreCompleto().'.',
            ]);
        }

        if ($alumno->id_grupo !== null) {
            throw ValidationException::withMessages([
                'alumnos' => $alumno->nombreCompleto().' ya está asignado a otro grupo.',
            ]);
        }

        if (! in_array((int) $alumno->id_estado_alumno, [EstadoAlumno::PREINSCRITO, EstadoAlumno::ACTIVO], true)) {
            throw ValidationException::withMessages([
                'alumnos' => $alumno->nombreCompleto().' no está inscrito, preinscrito o activo.',
            ]);
        }

        if (! $alumno->usuario || ! $alumno->usuario->is_active) {
            throw ValidationException::withMessages([
                'alumnos' => 'La cuenta de '.$alumno->nombreCompleto().' está inactiva.',
            ]);
        }
    }

    /**
     * @return Collection<int, array{nombre: string, id_area_propedeutica: int|null}>
     */
    private function definicionesColeccion(Semestre $semestre): Collection
    {
        return collect($this->definicionesGrupo($semestre));
    }

    /**
     * Indica si el grupo corresponde a uno de los grupos base precargados.
     *
     * @param  Collection<int, array{nombre: string, id_area_propedeutica: int|null}>  $definiciones
     */
    private function esGrupoBase(Grupo $grupo, Collection $definiciones): bool
    {
        return $definiciones->contains(fn (array $definicion) => $definicion['nombre'] === $grupo->nombre
            && (int) ($definicion['id_area_propedeutica'] ?? 0) === (int) ($grupo->id_area_propedeutica ?? 0));
    }

    /**
     * Definiciones de los grupos base que debe tener un semestre.
     *
     * Si el semestre ya tiene grupos registrados (por ejemplo, importados desde
     * la plantilla institucional), se usan tal cual para no imponer la nomenclatura
     * por defecto ni crear grupos extra. Si no hay ninguno, se generan las
     * definiciones por defecto (G-N para 1.º-4.º y A-D por especialidad para 5.º-6.º).
     *
     * @return array<int, array{nombre: string, id_area_propedeutica: int|null}>
     */
    private function definicionesGrupo(Semestre $semestre): array
    {
        $existentes = Grupo::where('id_semestre', $semestre->id_semestre)
            ->orderBy('id_area_propedeutica')
            ->orderBy('nombre')
            ->get(['nombre', 'id_area_propedeutica']);

        if ($existentes->isNotEmpty()) {
            return $existentes
                ->map(fn (Grupo $grupo) => [
                    'nombre' => $grupo->nombre,
                    'id_area_propedeutica' => $grupo->id_area_propedeutica !== null
                        ? (int) $grupo->id_area_propedeutica
                        : null,
                ])
                ->unique(fn (array $d) => $d['nombre'].'|'.($d['id_area_propedeutica'] ?? 'null'))
                ->values()
                ->all();
        }

        $numero = (int) $semestre->numero_semestre;

        if (in_array($numero, [5, 6], true)) {
            $definiciones = [];
            foreach (AreaPropedeutica::where('is_active', true)->orderBy('id_area_propedeutica')->get() as $area) {
                foreach (self::LETRAS_ESPECIALIDAD as $letra) {
                    $definiciones[] = [
                        'nombre' => $numero.$letra,
                        'id_area_propedeutica' => (int) $area->id_area_propedeutica,
                    ];
                }
            }

            return $definiciones;
        }

        return array_map(fn (string $letra) => [
            'nombre' => $letra,
            'id_area_propedeutica' => null,
        ], self::LETRAS_BASE);
    }

    /**
     * Crea (sin duplicar) los grupos base del semestre y les asigna el plan y
     * el vencimiento heredado del periodo.
     *
     * Cuando el semestre ya tiene grupos (p. ej. importados), solo actualiza el
     * plan/fechas de los existentes y no crea grupos por defecto.
     */
    private function precargarGruposBase(Periodo $periodo, Semestre $semestre, ?int $idPlan = null): void
    {
        $existentes = Grupo::where('id_semestre', $semestre->id_semestre)->get();
        $numero = (int) $semestre->numero_semestre;
        $soloLegadoDemo = $existentes->isNotEmpty() && $existentes->every(function (Grupo $grupo) use ($numero) {
            $nombre = (string) $grupo->nombre;
            if (in_array($numero, [1, 2, 3, 4], true)) {
                return (bool) preg_match('/^\d-[AB]$/', $nombre);
            }

            return in_array($nombre, ['A', 'B'], true);
        });

        $idPlan = $idPlan
            ?: (int) Grupo::where('id_semestre', $semestre->id_semestre)->whereNotNull('id_plan')->orderBy('id_grupo')->value('id_plan')
            ?: (int) PlanEstudio::where('is_active', true)->orderBy('id_plan')->value('id_plan');

        if (! $idPlan) {
            return;
        }

        // Si ya hay grupos reales/importados, solo sincronizar plan/fechas.
        if ($existentes->isNotEmpty() && ! $soloLegadoDemo) {
            Grupo::where('id_semestre', $semestre->id_semestre)->update([
                'id_plan' => $idPlan,
                'fecha_conclusion' => $periodo->fecha_fin->format('Y-m-d'),
                'habilitado' => true,
            ]);

            return;
        }

        foreach ($this->definicionesGrupo($semestre) as $definicion) {
            $grupo = Grupo::firstOrNew([
                'id_semestre' => $semestre->id_semestre,
                'id_area_propedeutica' => $definicion['id_area_propedeutica'],
                'nombre' => $definicion['nombre'],
            ]);

            $grupo->fill([
                'id_plan' => $idPlan,
                'cupo_maximo' => $grupo->cupo_maximo ?: 45,
                'fecha_conclusion' => $periodo->fecha_fin->format('Y-m-d'),
                'habilitado' => true,
            ]);

            $grupo->save();
        }
    }

    private function actualizarVencimientoGrupos(Periodo $periodo): void
    {
        $idsSemestre = Semestre::whereIn('numero_semestre', $periodo->numerosSemestre())
            ->pluck('id_semestre');

        Grupo::whereIn('id_semestre', $idsSemestre)
            ->whereNull('vencimiento_procesado_at')
            ->update([
                'fecha_conclusion' => $periodo->fecha_fin->format('Y-m-d'),
            ]);
    }
}
