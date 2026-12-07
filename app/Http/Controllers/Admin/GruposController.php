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
use App\Models\AreaPropedeutica;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\PlanEstudio;
use App\Models\PlantillaHorario;
use App\Models\Semestre;
use App\Services\BitacoraService;
use App\Services\PlantillaHorarioService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        $datos = $request->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after:fecha_inicio'],
        ], [
            'fecha_inicio.required' => 'Ingresa la fecha de inicio del periodo.',
            'fecha_inicio.date_format' => 'La fecha de inicio debe tener el formato AAAA-MM-DD.',
            'fecha_fin.required' => 'Ingresa la fecha de fin del periodo.',
            'fecha_fin.date_format' => 'La fecha de fin debe tener el formato AAAA-MM-DD.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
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

        $plantillas = $idPlanCompartido
            ? PlantillaHorario::where('id_plan', $idPlanCompartido)
                ->where('id_semestre', $semestre->id_semestre)
                ->get()
            : collect();

        $plantillasPorGrupo = $grupos->mapWithKeys(function (Grupo $grupo) use ($plantillas) {
            $disponible = $plantillas->contains(fn (PlantillaHorario $plantilla) => (int) ($plantilla->id_area_propedeutica ?? 0) === (int) ($grupo->id_area_propedeutica ?? 0));

            return [$grupo->id_grupo => $disponible];
        });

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

        $plantilla = PlantillaHorario::where('id_plan', $grupo->id_plan)
            ->where('id_semestre', $semestre->id_semestre)
            ->when($grupo->id_area_propedeutica, fn ($query) => $query->where('id_area_propedeutica', $grupo->id_area_propedeutica))
            ->when(! $grupo->id_area_propedeutica, fn ($query) => $query->whereNull('id_area_propedeutica'))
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
     * @return array<int, array{nombre: string, id_area_propedeutica: int|null}>
     */
    private function definicionesGrupo(Semestre $semestre): array
    {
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
     */
    private function precargarGruposBase(Periodo $periodo, Semestre $semestre, ?int $idPlan = null): void
    {
        $idPlan = $idPlan
            ?: (int) Grupo::where('id_semestre', $semestre->id_semestre)->whereNotNull('id_plan')->orderBy('id_grupo')->value('id_plan')
            ?: (int) PlanEstudio::where('is_active', true)->orderBy('id_plan')->value('id_plan');

        if (! $idPlan) {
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
