<?php

namespace Tests\Feature;


use Database\Seeders\Demo\DemoDataSeeder;
use App\Http\Controllers\Docente\ClaseController;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoContenidoTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    /**
     * Escenario: la demo debe dejar un grupo completo por cada semestre.
     * Preparación: se recorren grupos fijos mapeados al semestre que representan.
     * Comprueba: cada grupo pertenece al semestre esperado y su número de alumnos
     * coincide exactamente con el cupo máximo (grupo lleno).
     */
    public function test_cada_semestre_tiene_un_grupo_lleno_de_alumnos(): void
    {
        foreach ([7 => 1, 2 => 2, 3 => 3, 4 => 4, 11 => 5, 12 => 6] as $idGrupo => $semestre) {
            $grupo = Grupo::findOrFail($idGrupo);

            $this->assertSame($semestre, (int) $grupo->id_semestre);
            $this->assertSame($grupo->cupo_maximo, $grupo->alumnos()->count());
        }
    }

    /**
     * Escenario: la demo incluye docentes genéricos con ficha institucional completa.
     * Preparación: se consultan los docentes con matrícula `DOC-DEMO-%` y las materias 33 a 38.
     * Comprueba: existen 12 docentes y 6 materias, cada ficha tiene nombre, licenciatura,
     * número SEP y cédula en mayúsculas, y el docente demo puede abrir su panel con horario.
     */
    public function test_hay_docentes_genericos_con_ficha_institucional_completa(): void
    {
        $docentes = DB::table('docentes')->where('matricula_rfc', 'like', 'DOC-DEMO-%')->get();

        $this->assertCount(12, $docentes);
        $this->assertSame(6, DB::table('materias')->whereBetween('id_materia', [33, 38])->count());
        foreach ($docentes as $docente) {
            $this->assertNotEmpty($docente->nombre);
            $this->assertNotEmpty($docente->licenciatura);
            $this->assertNotEmpty($docente->numero_personal_sep);
            $this->assertNotEmpty($docente->cedula_profesional);
            $this->assertSame(mb_strtoupper($docente->cedula_profesional), $docente->cedula_profesional);
        }

        $this->actingAs(User::where('username', 'docente.demo5')->firstOrFail())
            ->get(route('panel'))
            ->assertOk()
            ->assertSee('Mi horario');
    }

    /**
     * Escenario: el banco de criterios y las evaluaciones de la demo deben estar poblados.
     * Preparación: se toma la primera clase activa de `docente.demo5` y se consultan los
     * criterios disponibles en el controlador.
     * Comprueba: la vista muestra el banco con sus opciones, el catálogo incluye los cinco
     * criterios esperados y hay mínimos de evaluaciones, criterios y asistencias.
     */
    public function test_banco_de_criterios_ofrece_opciones_multiples_y_evaluaciones_llenas(): void
    {
        $docente = User::where('username', 'docente.demo5')->firstOrFail();
        $idClase = DB::table('clases')
            ->where('id_docente', $docente->docente->id_docente)
            ->where('is_active', true)
            ->orderBy('id_clase')
            ->value('id_clase');

        $this->actingAs($docente)
            ->get(route('docente.clases.show', $idClase))
            ->assertOk()
            ->assertSee('Banco de criterios de evaluación')
            ->assertSee('Actividades en clase')
            ->assertSee('Asistencia');

        foreach (['Examen', 'Tareas', 'Asistencia', 'Proyecto', 'Actividades en clase'] as $criterio) {
            $this->assertContains($criterio, ClaseController::BANCO_EVIDENCIAS);
        }

        $this->assertGreaterThanOrEqual(6, DB::table('evaluaciones')->count());
        $this->assertGreaterThanOrEqual(72, DB::table('criterios_evaluacion')->count());
        $this->assertGreaterThanOrEqual(200, DB::table('asistencias')->count());
    }

    /**
     * Escenario: todo docente de la demo debe tener datos académicos suficientes.
     * Preparación: se listan los usuarios con rol docente (id_rol = 3).
     * Comprueba: hay al menos 23 docentes y cada uno cuenta con un mínimo de evaluaciones,
     * criterios y calificaciones vinculados a sus clases.
     */
    public function test_todos_los_docentes_tienen_evaluaciones_criterios_y_calificaciones(): void
    {
        $docentes = DB::table('docentes')
            ->join('usuarios', 'usuarios.id_usuario', '=', 'docentes.id_usuario')
            ->where('usuarios.id_rol', 3)
            ->pluck('docentes.id_docente');

        $this->assertGreaterThanOrEqual(23, $docentes->count());

        foreach ($docentes as $idDocente) {
            $evaluaciones = DB::table('evaluaciones')
                ->join('clases', 'clases.id_clase', '=', 'evaluaciones.id_clase')
                ->where('clases.id_docente', $idDocente)
                ->count();

            $criterios = DB::table('criterios_evaluacion')
                ->join('clases', 'clases.id_clase', '=', 'criterios_evaluacion.id_clase')
                ->where('clases.id_docente', $idDocente)
                ->count();

            $calificaciones = DB::table('calificaciones')
                ->join('criterios_evaluacion', 'criterios_evaluacion.id_criterio', '=', 'calificaciones.id_criterio')
                ->join('clases', 'clases.id_clase', '=', 'criterios_evaluacion.id_clase')
                ->where('clases.id_docente', $idDocente)
                ->count();

            $this->assertGreaterThanOrEqual(3, $evaluaciones, 'Docente '.$idDocente.' sin evaluaciones');
            $this->assertGreaterThanOrEqual(12, $criterios, 'Docente '.$idDocente.' sin criterios');
            $this->assertGreaterThanOrEqual(100, $calificaciones, 'Docente '.$idDocente.' con calificaciones incompletas');
        }
    }

    /**
     * Escenario: ningún grupo de la demo debe quedar vacío ni sin actividad académica.
     * Preparación: se recorren todos los grupos contando alumnos, clases activas y calificaciones.
     * Comprueba: cada grupo tiene al menos 15 alumnos, una clase activa y calificaciones registradas.
     */
    public function test_no_hay_grupos_vacios_ni_grupos_sin_calificaciones(): void
    {
        foreach (DB::table('grupos')->pluck('id_grupo') as $idGrupo) {
            $alumnos = DB::table('alumnos')->where('id_grupo', $idGrupo)->count();
            $clases = DB::table('clases')
                ->where('id_grupo', $idGrupo)
                ->where('is_active', 1)
                ->count();
            $calificaciones = DB::table('calificaciones')
                ->join('criterios_evaluacion', 'criterios_evaluacion.id_criterio', '=', 'calificaciones.id_criterio')
                ->join('clases', 'clases.id_clase', '=', 'criterios_evaluacion.id_clase')
                ->where('clases.id_grupo', $idGrupo)
                ->count();

            $this->assertGreaterThanOrEqual(15, $alumnos, 'Grupo '.$idGrupo.' vacío');
            $this->assertGreaterThanOrEqual(1, $clases, 'Grupo '.$idGrupo.' sin clases');
            $this->assertGreaterThan(0, $calificaciones, 'Grupo '.$idGrupo.' sin calificaciones');
        }
    }

    /**
     * Escenario: una materia no debe tener dos docentes distintos en el mismo grupo.
     * Preparación: se agrupan las clases activas por grupo y materia.
     * Comprueba: no existe ningún par grupo/materia con más de un docente asignado.
     */
    public function test_cada_materia_tiene_un_solo_docente_por_grupo(): void
    {
        $duplicados = DB::table('clases')
            ->where('is_active', true)
            ->select('id_grupo', 'id_materia')
            ->groupBy('id_grupo', 'id_materia')
            ->havingRaw('COUNT(DISTINCT id_docente) > 1')
            ->get();

        $this->assertCount(0, $duplicados, 'Hay materias con más de un docente en el mismo horario.');
    }

    /**
     * Escenario: la suma de criterios de cada evaluación no debe exceder el 100 %.
     * Preparación: se recorren todas las evaluaciones sumando el porcentaje de sus criterios.
     * Comprueba: ninguna evaluación supera el 100 % de ponderación.
     */
    public function test_las_evaluaciones_de_la_demo_no_superan_el_cien_por_ciento(): void
    {
        foreach (DB::table('evaluaciones')->pluck('id_evaluacion') as $idEvaluacion) {
            $total = (float) DB::table('criterios_evaluacion')
                ->where('id_evaluacion', $idEvaluacion)
                ->sum('porcentaje');

            $this->assertLessThanOrEqual(100, $total, 'Evaluación '.$idEvaluacion.' supera el 100 %.');
        }
    }

    /**
     * Escenario: el docente de prueba debe servir para demostrar captura completa.
     * Preparación: se recorren sus clases activas y se cuentan alumnos, calificados y
     * fechas de asistencia.
     * Comprueba: todos los alumnos están calificados, hay al menos 10 días de asistencia
     * y ninguna fecha cae en fin de semana.
     */
    public function test_docente_prueba_tiene_todos_los_alumnos_calificados_y_diez_dias_habiles(): void
    {
        $docente = User::where('username', 'docente.prueba')->firstOrFail()->docente;

        $this->assertNotNull($docente);

        foreach ($docente->clases()->where('is_active', 1)->get() as $clase) {
            $alumnos = DB::table('alumnos')->where('id_grupo', $clase->id_grupo)->count();
            $calificados = DB::table('calificaciones')
                ->join('criterios_evaluacion', 'criterios_evaluacion.id_criterio', '=', 'calificaciones.id_criterio')
                ->where('criterios_evaluacion.id_clase', $clase->id_clase)
                ->distinct()
                ->count('calificaciones.id_alumno');

            $this->assertSame($alumnos, $calificados, 'Clase '.$clase->id_clase.' con calificaciones incompletas.');

            $fechas = DB::table('asistencias')
                ->where('id_clase', $clase->id_clase)
                ->distinct()
                ->pluck('fecha');

            $this->assertGreaterThanOrEqual(10, $fechas->count(), 'Clase '.$clase->id_clase.' con menos de 10 días de asistencia.');

            foreach ($fechas as $fecha) {
                $this->assertFalse(Carbon::parse($fecha)->isWeekend(), 'Asistencia registrada en fin de semana.');
            }
        }
    }

    /**
     * Escenario: los seeders de la demo deben ser idempotentes.
     * Preparación: se cuentan registros de las tablas principales antes de volver a sembrar.
     * Comprueba: tras ejecutar el seeder de nuevo, ningún conteo aumenta (no hay duplicados).
     */
    public function test_los_seeders_pueden_ejecutarse_dos_veces_sin_duplicar_datos(): void
    {
        $tablas = [
            'usuarios', 'docentes', 'alumnos', 'tutores', 'clases', 'horarios',
            'evaluaciones', 'criterios_evaluacion', 'calificaciones', 'asistencias',
        ];

        $antes = [];
        foreach ($tablas as $tabla) {
            $antes[$tabla] = DB::table($tabla)->count();
        }

        $this->seed(DemoDataSeeder::class);

        foreach ($antes as $tabla => $total) {
            $this->assertSame($total, DB::table($tabla)->count(), 'El seeder duplicó '.$tabla);
        }
    }
}
