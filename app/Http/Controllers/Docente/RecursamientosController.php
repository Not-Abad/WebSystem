<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Models\Docente;
use App\Models\Recursamiento;
use App\Services\RecursamientoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Portal docente para los exámenes de recursamiento (R1–R4).
 *
 * Lista una fila por alumno y materia con su ronda vigente, muestra el
 * historial de rondas y permite registrar la calificación del examen.
 */
class RecursamientosController extends Controller
{
    public function __construct(private readonly RecursamientoService $recursamientos)
    {
    }

    /**
     * Docente autenticado y activo; responde 403 si su perfil está inactivo.
     */
    private function docente(): Docente
    {
        $docente = Auth::user()->docente()->firstOrFail();
        abort_unless($docente->is_active, 403, 'Tu perfil docente está inactivo.');

        return $docente;
    }

    /** Verifica que el recursamiento pertenezca al docente (404 si no). */
    private function recursamiento(Docente $docente, Recursamiento $recursamiento): Recursamiento
    {
        abort_unless($recursamiento->id_docente === $docente->id_docente, 404);

        return $recursamiento;
    }

    /** Clave que agrupa el historial de rondas de un alumno en una materia. */
    private function claveHistorial(Recursamiento $recursamiento): string
    {
        return $recursamiento->id_alumno.':'.$recursamiento->id_materia;
    }

    /**
     * Lista los recursamientos del docente con una sola fila por alumno y
     * materia (su ronda vigente) y conserva el historial de rondas anteriores.
     *
     * Recibe una búsqueda libre y un estatus opcional; sin estatus válido se
     * muestran todos.
     */
    public function index(Request $request)
    {
        $docente = $this->docente();
        $busqueda = trim((string) $request->input('q', ''));
        $estatusSolicitado = (string) $request->input('estatus', Recursamiento::PENDIENTE);
        $estatus = in_array($estatusSolicitado, [
            Recursamiento::PENDIENTE,
            Recursamiento::APROBADA,
            Recursamiento::REPROBADA,
            Recursamiento::BAJA_TEMPORAL,
        ], true) ? $estatusSolicitado : '';

        // Se escapan los comodines de LIKE para que la búsqueda los trate como texto.
        $like = '%'.addcslashes($busqueda, '%_\\').'%';

        $todos = Recursamiento::where('id_docente', $docente->id_docente)
            ->when($busqueda !== '', function ($query) use ($like) {
                $query->where(function ($query) use ($like) {
                    $query->where('semestre', 'like', $like)
                        ->orWhereHas('alumno', function ($query) use ($like) {
                            $query->where('nombre', 'like', $like)
                                ->orWhere('apellido_paterno', 'like', $like)
                                ->orWhere('apellido_materno', 'like', $like)
                                ->orWhereHas('usuario', fn ($q) => $q->where('username', 'like', $like));
                        })
                        ->orWhereHas('materia.semestre', function ($query) use ($like) {
                            $query->where('nombre', 'like', $like)
                                ->orWhere('numero_semestre', 'like', $like);
                        })
                        ->orWhereHas('grupoOriginal', function ($query) use ($like) {
                            $query->where('nombre', 'like', $like)
                                ->orWhereHas('semestre', fn ($q) => $q->where('nombre', 'like', $like));
                        });
                });
            })
            ->with([
                'alumno.usuario',
                'materia.semestre',
                'grupoOriginal.semestre',
                'plan',
            ])
            ->orderBy('ronda')
            ->orderBy('id_recursamiento')
            ->get();

        // El historial agrupa todas las rondas de un mismo alumno y materia.
        $historiales = $todos->groupBy(fn (Recursamiento $recursamiento) => $this->claveHistorial($recursamiento))
            ->map(fn ($grupo) => $grupo->sortBy('ronda')->values());

        $recursamientos = $historiales
            ->map(fn ($grupo) => $grupo->last())
            ->filter(fn (Recursamiento $recursamiento) => $estatus === '' || $recursamiento->estatus === $estatus)
            ->sortBy(fn (Recursamiento $recursamiento) => sprintf(
                '%s|%s|%02d',
                $recursamiento->alumno?->nombreCompleto() ?? '',
                $recursamiento->materia?->nombre ?? '',
                $recursamiento->ronda
            ))
            ->values();

        return view('docente.recursamientos.index', [
            'titulo' => 'Recursamientos (R)',
            'subtitulo' => 'Una sola fila por alumno y materia con su ronda vigente; las rondas anteriores se muestran en el historial.',
            'icono' => 'fa-rotate-left',
            'etiqueta' => 'Docente',
            'recursamientos' => $recursamientos,
            'historiales' => $historiales,
            'estatus' => $estatus,
            'busqueda' => $busqueda,
        ]);
    }

    /**
     * Muestra el detalle de una ronda con el historial completo del alumno en
     * la materia y el porcentaje máximo permitido para esa ronda.
     */
    public function show(Recursamiento $recursamiento)
    {
        $docente = $this->docente();
        $recursamiento = $this->recursamiento($docente, $recursamiento);

        $recursamiento->load([
            'alumno.usuario',
            'alumno.estado',
            'alumno.tutores',
            'materia.semestre',
            'materia.plan',
            'grupoOriginal.semestre',
            'docente',
            'plan',
        ]);

        $historial = Recursamiento::where('id_alumno', $recursamiento->id_alumno)
            ->where('id_materia', $recursamiento->id_materia)
            ->with('materia')
            ->orderBy('ronda')
            ->get();

        return view('docente.recursamientos.show', [
            'titulo' => 'Examen de '.$recursamiento->etiquetaRonda(),
            'subtitulo' => $recursamiento->alumno?->nombreCompleto().' · '.$recursamiento->materia?->nombre,
            'icono' => 'fa-file-signature',
            'etiqueta' => 'Docente',
            'recursamiento' => $recursamiento,
            'historial' => $historial,
            'maximo' => $this->recursamientos->porcentajeMaximo((int) $recursamiento->ronda),
        ]);
    }

    /**
     * Registra la calificación del examen de la ronda vigente.
     *
     * El porcentaje permitido depende de la ronda: R1 admite 0–100 % y R2–R4
     * tienen tope de 80 % (8.0), pues esas rondas no pueden alcanzar 10.
     */
    public function calificar(Request $request, Recursamiento $recursamiento)
    {
        $docente = $this->docente();
        $recursamiento = $this->recursamiento($docente, $recursamiento);
        $maximo = $this->recursamientos->porcentajeMaximo((int) $recursamiento->ronda);

        Validator::make($request->all(), [
            'porcentaje' => [
                'required',
                'numeric',
                'min:0',
                'max:'.$maximo,
            ],
        ], [
            'porcentaje.required' => 'Captura la calificación del examen.',
            'porcentaje.numeric' => 'La calificación debe ser un número.',
            'porcentaje.min' => 'La calificación no puede ser negativa.',
            'porcentaje.max' => "En {$recursamiento->etiquetaRonda()} la calificación máxima es {$maximo} %.",
        ])->validate();

        try {
            $this->recursamientos->calificar($recursamiento, (float) $request->input('porcentaje'));
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['porcentaje' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('docente.recursamientos.show', $recursamiento)
            ->with('status', 'Calificación de recuperación registrada correctamente.');
    }
}
