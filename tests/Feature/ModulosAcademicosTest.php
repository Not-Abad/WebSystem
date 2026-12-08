<?php

namespace Tests\Feature;


use Database\Seeders\Demo\DemoDataSeeder;
use App\Models\Alumno;
use App\Models\Docente;
use App\Models\EstadoAlumno;
use App\Models\Grupo;
use App\Models\Horario;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\PlanEstudio;
use App\Models\PlantillaHorario;
use App\Models\Rol;
use App\Models\Salon;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModulosAcademicosTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    private function administrador(): User
    {
        return User::where('username', 'admin.escolar')->firstOrFail();
    }

    /**
     * Declara en el catalogo que un docente puede impartir una materia.
     * Los docentes base 1 y 2 se reservan para las pruebas de horarios, por lo
     * que no siempre aparecen en las clases demo; este helper mantiene el
     * escenario de prueba coherente con la validacion estricta del catalogo.
     */
    private function calificarDocente(int $idDocente, Materia $materia): void
    {
        DB::table('materia_docente')->insertOrIgnore([
            'id_materia' => $materia->id_materia,
            'id_docente' => $idDocente,
        ]);
    }

    private function crearAlumnoEnGrupo(int $idGrupo, string $sufijo): Alumno
    {
        $usuario = User::create([
            'id_rol' => Rol::ALUMNO,
            'username' => 'cupo.'.$sufijo,
            'password_hash' => 'Prueba123!',
            'is_active' => true,
        ]);

        return Alumno::create([
            'id_usuario' => $usuario->id_usuario,
            'id_grupo' => $idGrupo,
            'id_estado_alumno' => EstadoAlumno::ACTIVO,
            'id_plan' => 1,
            'id_semestre' => 3,
            'nombre' => 'Cupo',
            'apellido_paterno' => 'Prueba',
            'apellido_materno' => $sufijo,
            'curp' => strtoupper(str_pad($sufijo, 18, 'X', STR_PAD_RIGHT)),
            'acta_nacimiento_ruta' => 'alumnos/acta_'.$sufijo.'.pdf',
            'boleta_secundaria_ruta' => 'alumnos/boleta_'.$sufijo.'.pdf',
            'correo' => 'cupo.'.$sufijo.'@eba-amr.edu.mx',
        ]);
    }

    /**
     * Crea un alumno con el semestre, estado y grupo indicados para probar la
     * asignación desde el módulo de grupos.
     */
    private function crearAlumnoAsignable(
        int $idSemestre,
        string $sufijo,
        int $estado = EstadoAlumno::ACTIVO,
        bool $cuentaActiva = true,
        ?int $idGrupo = null
    ): Alumno {
        $usuario = User::create([
            'id_rol' => Rol::ALUMNO,
            'username' => 'asignar.'.$sufijo,
            'password_hash' => 'Prueba123!',
            'is_active' => $cuentaActiva,
        ]);

        return Alumno::create([
            'id_usuario' => $usuario->id_usuario,
            'id_grupo' => $idGrupo,
            'id_estado_alumno' => $estado,
            'id_plan' => 1,
            'id_semestre' => $idSemestre,
            'nombre' => 'Alumno '.$sufijo,
            'apellido_paterno' => 'Asignacion',
            'apellido_materno' => ucfirst($sufijo),
            'curp' => strtoupper(str_pad($sufijo, 18, 'X', STR_PAD_RIGHT)),
            'acta_nacimiento_ruta' => 'alumnos/acta_'.$sufijo.'.pdf',
            'boleta_secundaria_ruta' => 'alumnos/boleta_'.$sufijo.'.pdf',
            'correo' => 'asignar.'.$sufijo.'@eba-amr.edu.mx',
        ]);
    }

    /**
     * Prepara el periodo Agosto-Enero y devuelve el primer grupo base del
     * semestre indicado.
     *
     * @return array{0: Periodo, 1: Semestre, 2: Grupo}
     */
    private function periodoConGrupoBase(int $numeroSemestre = 1): array
    {
        $periodo = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $periodo));
        $semestre = Semestre::where('numero_semestre', $numeroSemestre)->firstOrFail();

        $this->get(route('admin.grupos.semestre', [$periodo, $semestre]))->assertOk();

        $grupo = Grupo::where('id_semestre', $semestre->id_semestre)
            ->where('nombre', 'G')
            ->whereNull('id_area_propedeutica')
            ->firstOrFail();

        return [$periodo, $semestre, $grupo];
    }

    /**
     * Escenario: alta de un plan de estudios nuevo y de una materia en uno de sus semestres.
     * Preparación: administrador autenticado; se crea el plan `DGB-2026` y una materia de
     * 3.er semestre con 5 horas.
     * Comprueba: ambos registros se guardan con sus atributos por defecto (tronco común en 0,
     * sin capacitación ni área), la bitácora registra las altas y la materia se ve en su semestre.
     */
    public function test_administrador_puede_dar_de_alta_un_plan_y_sus_materias_por_semestre(): void
    {
        $this->actingAs($this->administrador());

        $this->post(route('admin.catalogos.store'), [
            'clave' => 'DGB-2026',
            'nombre' => 'Plan de Estudios Actualizado',
            'anio_inicio' => 2026,
        ])->assertRedirect(route('admin.catalogos.index'));

        $plan = PlanEstudio::where('clave', 'DGB-2026')->firstOrFail();

        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'planes_estudio',
            'accion' => 'ALTA',
            'id_registro_afectado' => $plan->id_plan,
        ]);

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 3,
            'clave' => 'MAT-NUEVA',
            'nombre' => 'Matemáticas actualizadas',
            'tipo_materia' => 'Basica',
            'horas_semana' => 5,
            'descripcion' => 'Materia de prueba.',
            'objetivo' => 'Validar el alta por semestre.',
            'programa_pdf_ruta' => null,
        ])->assertRedirect(route('admin.catalogos.materias.plan', $plan));

        $materia = Materia::where('clave', 'MAT-NUEVA')->firstOrFail();

        $this->assertDatabaseHas('materias', [
            'id_materia' => $materia->id_materia,
            'id_plan' => $plan->id_plan,
            'id_semestre' => 3,
            'tipo_materia' => 'Basica',
            'es_tronco_comun' => 0,
            'id_capacitacion' => null,
            'id_area_propedeutica' => null,
        ]);
        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'materias',
            'accion' => 'ALTA',
            'id_registro_afectado' => $materia->id_materia,
        ]);

        $this->get(route('admin.catalogos.materias.plan', [
            'plan' => $plan,
            'id_semestre' => 3,
        ]))->assertOk()
            ->assertSee('Matemáticas actualizadas')
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: el administrador abre el formulario de una materia.
     * Preparación: plan de estudios y un docente activo del seeder demo.
     * Comprueba: el selector de docentes muestra buscador, filtro por formación y la
     * vista previa del perfil académico; al guardar, el docente queda vinculado a la materia.
     */
    public function test_formulario_de_materia_permite_buscar_docentes_y_guarda_los_calificados(): void
    {
        $this->actingAs($this->administrador());

        $plan = PlanEstudio::firstOrFail();
        $docente = Docente::where('is_active', true)->firstOrFail();

        $this->get(route('admin.catalogos.materias.crear', $plan))
            ->assertOk()
            ->assertSee('data-selector-docentes', false)
            ->assertSee('Buscar por nombre, correo o formación')
            ->assertSee('Filtrar por formación académica', false)
            ->assertSee('Selecciona un docente para ver su perfil académico.')
            ->assertSee($docente->nombreCompleto());

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 3,
            'clave' => 'DOC-CAL',
            'nombre' => 'Materia con docentes calificados',
            'tipo_materia' => 'Basica',
            'horas_semana' => 4,
            'docentes_calificados' => [$docente->id_docente],
        ])->assertRedirect(route('admin.catalogos.materias.plan', $plan));

        $materia = Materia::where('clave', 'DOC-CAL')->firstOrFail();

        $this->assertDatabaseHas('materia_docente', [
            'id_materia' => $materia->id_materia,
            'id_docente' => $docente->id_docente,
        ]);
    }

    /**
     * Escenario: alta de materia marcada como capacitación.
     * Preparación: se intenta guardar sin `id_capacitacion` y después con la capacitación 1.
     * Comprueba: sin capacitación la validación falla; con ella se crea la materia dejando
     * el área propedéutica vacía.
     */
    public function test_materia_de_tipo_capacitacion_requiere_capacitacion(): void
    {
        $this->actingAs($this->administrador());

        $plan = PlanEstudio::firstOrFail();

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 5,
            'clave' => 'CAP-SIN-CAT',
            'nombre' => 'Capacitación sin catalogo',
            'tipo_materia' => 'Capacitacion',
            'es_tronco_comun' => 1,
            'horas_semana' => 4,
        ])->assertSessionHasErrors('id_capacitacion');

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 5,
            'clave' => 'CAP-SIN-CAT',
            'nombre' => 'Capacitación sin catalogo',
            'tipo_materia' => 'Capacitacion',
            'es_tronco_comun' => 1,
            'horas_semana' => 4,
            'id_capacitacion' => 1,
        ])->assertRedirect(route('admin.catalogos.materias.plan', $plan));

        $this->assertDatabaseHas('materias', [
            'clave' => 'CAP-SIN-CAT',
            'id_plan' => $plan->id_plan,
            'id_capacitacion' => 1,
            'id_area_propedeutica' => null,
            'es_tronco_comun' => 1,
        ]);
    }

    /**
     * Escenario: alta de materia propedéutica para 5.° semestre.
     * Preparación: se envía primero sin `id_area_propedeutica` y luego con el área 2.
     * Comprueba: sin área la validación falla; con área se guarda como no tronco común.
     */
    public function test_materia_de_quinto_semestre_requiere_area_o_ser_tronco_comun(): void
    {
        $this->actingAs($this->administrador());

        $plan = PlanEstudio::firstOrFail();

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 5,
            'clave' => 'HUM-NUEVA',
            'nombre' => 'Humanidades nueva',
            'tipo_materia' => 'Propedeutica',
            'horas_semana' => 6,
        ])->assertSessionHasErrors('id_area_propedeutica');

        $this->post(route('admin.catalogos.materias.guardar', $plan), [
            'id_semestre' => 5,
            'clave' => 'HUM-NUEVA',
            'nombre' => 'Humanidades nueva',
            'tipo_materia' => 'Propedeutica',
            'horas_semana' => 6,
            'id_area_propedeutica' => 2,
        ])->assertRedirect(route('admin.catalogos.materias.plan', $plan));

        $this->assertDatabaseHas('materias', [
            'clave' => 'HUM-NUEVA',
            'id_area_propedeutica' => 2,
            'es_tronco_comun' => 0,
        ]);
    }

    /**
     * Escenario: dos periodos institucionales y habilitación excluyente.
     * Preparación: se consultan los periodos sembrados, se habilitan uno por uno y se
     * aleja la fecha de inicio de un periodo para provocar el aviso.
     * Comprueba: existen dos periodos, solo uno queda habilitado, el aviso por fecha
     * lejana se muestra y el enlace de grupo ya no ofrece eliminación.
     */
    public function test_dos_periodos_solo_uno_habilitado_y_aviso_por_fecha_lejana(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $febrero = Periodo::where('temporada', 'FEB_JUL')->firstOrFail();

        $this->get(route('admin.grupos.index'))
            ->assertOk()
            ->assertSee($agosto->nombre)
            ->assertSee($febrero->nombre)
            ->assertSee('Solo un periodo puede estar habilitado')
            ->assertSee('Habilitar periodo')
            ->assertDontSee('site-footer');

        $this->post(route('admin.grupos.periodo.habilitar', $agosto))
            ->assertRedirect(route('admin.grupos.periodo', $agosto));

        $this->assertTrue($agosto->fresh()->habilitado);
        $this->assertFalse($febrero->fresh()->habilitado);

        $this->post(route('admin.grupos.periodo.habilitar', $febrero))
            ->assertRedirect(route('admin.grupos.periodo', $febrero));

        $this->assertFalse($agosto->fresh()->habilitado);
        $this->assertTrue($febrero->fresh()->habilitado);

        $agosto->update(['fecha_inicio' => now()->addDays(90)->toDateString()]);

        $this->get(route('admin.grupos.index'))
            ->assertOk()
            ->assertSee('La fecha de inicio está lejos de hoy')
            ->assertSee('se deshabilitará el otro periodo');
    }

    /**
     * Escenario: acceso restringido al periodo habilitado y semestres correctos.
     * Preparación: se intenta entrar al periodo Febrero-Julio sin habilitarlo y luego se
     * habilita Agosto-Enero.
     * Comprueba: el periodo no habilitado redirige con error, el habilitado muestra sus
     * semestres (1.º, 3.º y 5.º) y rechaza semestres ajenos.
     */
    public function test_solo_se_entra_al_periodo_habilitado_y_muestra_sus_semestres(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $febrero = Periodo::where('temporada', 'FEB_JUL')->firstOrFail();

        $this->get(route('admin.grupos.periodo', $febrero))
            ->assertRedirect(route('admin.grupos.index'))
            ->assertSessionHasErrors('periodo');

        $this->post(route('admin.grupos.periodo.habilitar', $agosto));

        $this->get(route('admin.grupos.periodo', $agosto))
            ->assertOk()
            ->assertSee('Primer Semestre')
            ->assertSee('Tercer Semestre')
            ->assertSee('Quinto Semestre')
            ->assertDontSee('Segundo Semestre')
            ->assertDontSee('Cuarto Semestre')
            ->assertDontSee('Sexto Semestre')
            ->assertSee('Inspeccionar semestre');

        $semestrePar = Semestre::where('numero_semestre', 2)->firstOrFail();

        $this->get(route('admin.grupos.semestre', [$agosto, $semestrePar]))
            ->assertRedirect(route('admin.grupos.periodo', $agosto))
            ->assertSessionHasErrors('semestre');
    }

    /**
     * Escenario: precarga de grupos G-N y plan compartido por semestre.
     * Preparación: se habilita Agosto-Enero, se inspecciona 1.er semestre y se cambia el
     * plan del semestre a un segundo plan.
     * Comprueba: se crean los ocho grupos G-N, el plan se aplica a todos y la fecha de
     * vencimiento se hereda del periodo.
     */
    public function test_semestre_precarga_grupos_g_a_n_y_comparte_el_plan(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $agosto));

        $semestre = Semestre::where('numero_semestre', 1)->firstOrFail();

        // Simula un semestre sin grupos para comprobar la precarga por defecto.
        Grupo::where('id_semestre', $semestre->id_semestre)->delete();

        $this->get(route('admin.grupos.semestre', [$agosto, $semestre]))
            ->assertOk()
            ->assertSee('<strong>G</strong>', false)
            ->assertSee('<strong>N</strong>', false)
            ->assertSee('Grupos precargados')
            ->assertDontSee('site-footer');

        foreach (range('G', 'N') as $letra) {
            $this->assertDatabaseHas('grupos', [
                'id_semestre' => $semestre->id_semestre,
                'nombre' => $letra,
                'id_area_propedeutica' => null,
            ]);
        }

        $segundoPlan = PlanEstudio::create([
            'clave' => 'DGB-2026',
            'nombre' => 'Plan de Estudios Bachillerato General 2026',
            'anio_inicio' => 2026,
            'is_active' => 1,
        ]);

        $this->put(route('admin.grupos.semestre.plan', [$agosto, $semestre]), [
            'id_plan' => $segundoPlan->id_plan,
        ])->assertRedirect(route('admin.grupos.semestre', [$agosto, $semestre]));

        $this->assertSame(
            $segundoPlan->id_plan,
            (int) Grupo::where('id_semestre', $semestre->id_semestre)->min('id_plan')
        );
        $this->assertSame(
            $segundoPlan->id_plan,
            (int) Grupo::where('id_semestre', $semestre->id_semestre)->max('id_plan')
        );

        $this->assertDatabaseHas('grupos', [
            'id_semestre' => $semestre->id_semestre,
            'nombre' => 'G',
            'fecha_conclusion' => $agosto->fecha_fin->format('Y-m-d'),
        ]);

        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'grupos',
            'accion' => 'EDICION',
            'id_registro_afectado' => $semestre->id_semestre,
        ]);
    }

    /**
     * Escenario: grupos de especialidad 5.º y 6.º.
     * Preparación: se habilita Agosto-Enero y se inspecciona 5.º semestre.
     * Comprueba: se crean cuatro grupos por cada especialidad con nomenclatura
     * 5A-Físico-Matemático y se enlaza el horario de cada grupo.
     */
    public function test_quinto_semestre_precarga_cuatro_grupos_por_especialidad_y_enlaza_horario(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $agosto));

        $semestre = Semestre::where('numero_semestre', 5)->firstOrFail();

        // Simula un semestre sin grupos para comprobar la precarga por defecto.
        Grupo::where('id_semestre', $semestre->id_semestre)->delete();

        $this->get(route('admin.grupos.semestre', [$agosto, $semestre]))
            ->assertOk()
            ->assertSee('5A-Físico-Matemático')
            ->assertSee('5D-Físico-Matemático')
            ->assertSee('Crear / cargar / guardar horario')
            ->assertDontSee('Quitar')
            ->assertDontSee('Eliminar grupo');

        $this->assertSame(
            20,
            Grupo::where('id_semestre', $semestre->id_semestre)
                ->where('nombre', 'like', '5%')
                ->count()
        );

        $grupo = Grupo::where('id_semestre', $semestre->id_semestre)
            ->where('nombre', '5A')
            ->where('id_area_propedeutica', 1)
            ->firstOrFail();

        $this->get(route('admin.grupos.semestre', [$agosto, $semestre]))
            ->assertSee(route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo]));

        $this->assertFalse(Route::has('admin.grupos.destroy'));
    }

    /**
     * Escenario: apartado para asignar alumnos desde el módulo de grupos.
     * Preparación: periodo Agosto-Enero habilitado, primer semestre inspeccionado y
     * alumnos con distintos estados, cuentas y semestres.
     * Comprueba: solo aparecen los preinscritos/activos, con cuenta activa, del
     * semestre inspeccionado y sin grupo.
     */
    public function test_asignar_alumnos_solo_muestra_elegibles_del_semestre(): void
    {
        $this->actingAs($this->administrador());
        [$periodo, $semestre, $grupo] = $this->periodoConGrupoBase();

        $elegible = $this->crearAlumnoAsignable($semestre->id_semestre, 'elegible');
        $preinscrito = $this->crearAlumnoAsignable($semestre->id_semestre, 'preinscrito', EstadoAlumno::PREINSCRITO);
        $otroSemestre = $this->crearAlumnoAsignable(
            Semestre::where('numero_semestre', 2)->value('id_semestre'),
            'otrosemestre'
        );
        $inactivo = $this->crearAlumnoAsignable($semestre->id_semestre, 'cuentainactiva', EstadoAlumno::ACTIVO, false);
        $baja = $this->crearAlumnoAsignable($semestre->id_semestre, 'bajadefinitiva', EstadoAlumno::BAJA_DEFINITIVA);
        $conGrupo = $this->crearAlumnoAsignable($semestre->id_semestre, 'yacongrupo', EstadoAlumno::ACTIVO, true, $grupo->id_grupo);

        $this->get(route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]))
            ->assertOk()
            ->assertSee('Asignar alumnos disponibles')
            ->assertSee($elegible->nombreCompleto())
            ->assertSee($preinscrito->nombreCompleto())
            ->assertDontSee($otroSemestre->nombreCompleto())
            ->assertDontSee($inactivo->nombreCompleto())
            ->assertDontSee($baja->nombreCompleto())
            // Ya pertenece al grupo: se lista como miembro, no como disponible.
            ->assertSee($conGrupo->nombreCompleto())
            ->assertDontSee('name="alumnos[]" value="'.$conGrupo->id_alumno.'"', false)
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: asignación de alumnos elegibles a un grupo.
     * Preparación: dos alumnos activos del semestre sin grupo.
     * Comprueba: se guardan en el grupo, se registra en bitácora y se quitan
     * dejándolos nuevamente sin grupo.
     */
    public function test_asignar_y_quitar_alumnos_de_un_grupo(): void
    {
        $this->actingAs($this->administrador());
        [$periodo, $semestre, $grupo] = $this->periodoConGrupoBase();

        $primero = $this->crearAlumnoAsignable($semestre->id_semestre, 'primero');
        $segundo = $this->crearAlumnoAsignable($semestre->id_semestre, 'segundo');

        $this->post(route('admin.grupos.grupo.alumnos.asignar', [$periodo, $semestre, $grupo]), [
            'alumnos' => [$primero->id_alumno, $segundo->id_alumno],
        ])->assertRedirect(route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]));

        $this->assertDatabaseHas('alumnos', [
            'id_alumno' => $primero->id_alumno,
            'id_grupo' => $grupo->id_grupo,
        ]);
        $this->assertDatabaseHas('alumnos', [
            'id_alumno' => $segundo->id_alumno,
            'id_grupo' => $grupo->id_grupo,
        ]);
        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'grupos',
            'accion' => 'EDICION',
            'id_registro_afectado' => $grupo->id_grupo,
        ]);

        $this->delete(route('admin.grupos.grupo.alumnos.quitar', [$periodo, $semestre, $grupo, $primero]))
            ->assertRedirect(route('admin.grupos.grupo.alumnos', [$periodo, $semestre, $grupo]));

        $this->assertNull($primero->fresh()->id_grupo);
        $this->assertSame((int) $grupo->id_grupo, (int) $segundo->fresh()->id_grupo);
    }

    /**
     * Escenario: reglas de exclusividad al asignar alumnos.
     * Preparación: un alumno de otro semestre y otro ya colocado en un grupo
     * distinto del mismo semestre.
     * Comprueba: ambos son rechazados y conservan su grupo original.
     */
    public function test_no_permite_asignar_alumno_de_otro_semestre_o_ya_asignado(): void
    {
        $this->actingAs($this->administrador());
        [$periodo, $semestre, $grupo] = $this->periodoConGrupoBase();

        $otroSemestre = $this->crearAlumnoAsignable(
            Semestre::where('numero_semestre', 2)->value('id_semestre'),
            'semestreajeno'
        );

        $this->post(route('admin.grupos.grupo.alumnos.asignar', [$periodo, $semestre, $grupo]), [
            'alumnos' => [$otroSemestre->id_alumno],
        ])->assertSessionHasErrors('alumnos');

        $this->assertNull($otroSemestre->fresh()->id_grupo);

        $otroGrupo = Grupo::where('id_semestre', $semestre->id_semestre)
            ->where('id_grupo', '!=', $grupo->id_grupo)
            ->orderBy('id_grupo')
            ->firstOrFail();

        $yaAsignado = $this->crearAlumnoAsignable(
            $semestre->id_semestre,
            'grupoajeno',
            EstadoAlumno::ACTIVO,
            true,
            $otroGrupo->id_grupo
        );

        $this->post(route('admin.grupos.grupo.alumnos.asignar', [$periodo, $semestre, $grupo]), [
            'alumnos' => [$yaAsignado->id_alumno],
        ])->assertSessionHasErrors('alumnos');

        $this->assertSame((int) $otroGrupo->id_grupo, (int) $yaAsignado->fresh()->id_grupo);

        // El mismo alumno no puede quedar en dos grupos ni moverse de semestre
        // con una simple reasignación.
        $this->assertSame(1, Alumno::where('id_alumno', $yaAsignado->id_alumno)->count());
    }

    /**
     * Escenario: alumnos con cuenta inactiva o estado distinto de preinscrito/activo.
     * Preparación: dos alumnos del semestre y un grupo vacío.
     * Comprueba: la asignación manual es rechazada para ambos.
     */
    public function test_no_permite_asignar_alumnos_inactivos_o_con_baja(): void
    {
        $this->actingAs($this->administrador());
        [$periodo, $semestre, $grupo] = $this->periodoConGrupoBase();

        $inactivo = $this->crearAlumnoAsignable($semestre->id_semestre, 'inactivo2', EstadoAlumno::ACTIVO, false);
        $baja = $this->crearAlumnoAsignable($semestre->id_semestre, 'baja2', EstadoAlumno::BAJA_TEMPORAL);

        foreach ([$inactivo, $baja] as $alumno) {
            $this->post(route('admin.grupos.grupo.alumnos.asignar', [$periodo, $semestre, $grupo]), [
                'alumnos' => [$alumno->id_alumno],
            ])->assertSessionHasErrors('alumnos');

            $this->assertNull($alumno->fresh()->id_grupo);
        }
    }

    /**
     * Escenario: vista de horarios de un grupo de 3.er semestre.
     * Preparación: administrador autenticado y consulta del plan 1 con el grupo 3.
     * Comprueba: se listan solo las materias del semestre (no las de primer semestre), se
     * muestran los recesos fijos de 20 y 10 minutos, la hora límite, celdas vacías y el salón.
     */
    public function test_horario_muestra_materias_del_semestre_y_los_recesos_fijos(): void
    {
        $this->actingAs($this->administrador());

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]))
            ->assertOk()
            ->assertSee('Literatura')
            ->assertSee('LIT-203')
            ->assertDontSee('LEN-101')
            ->assertSee('15:00 a 15:50')
            ->assertSee('Receso 20 minutos')
            ->assertSee('Receso 10 minutos')
            ->assertSee('21:20')
            ->assertSee('celda-vacia')
            ->assertSee('A-101')
            ->assertSee('Limpiar horario')
            ->assertSee('boton-limpiar-horario')
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: selector de docentes dentro del horario.
     * Preparación: consulta del horario del grupo 5.
     * Comprueba: se muestra licenciatura, maestría, tope y carga actual del docente, sin
     * exponer RFC ni CURP en la vista.
     */
    public function test_selector_de_docentes_muestra_formacion_academica_y_carga(): void
    {
        $this->actingAs($this->administrador())
            ->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 5]))
            ->assertOk()
            ->assertSee('Licenciatura: Licenciatura en Matemáticas')
            ->assertSee('Maestría: Maestría en Educación Media Superior')
            ->assertSee('Tope: 35 h')
            ->assertSee('Carga actual: 0 / 35 h')
            ->assertDontSee('RFC HEVC800920MV4')
            ->assertDontSee('HEVC800920MV4')
            ->assertDontSee('CURP')
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: un bloque ocupado en un grupo debe bloquear docente y salón en otro grupo.
     * Preparación: se guarda una celda del lunes 15:00 en el grupo 3 y se abre el horario del grupo 9.
     * Comprueba: el grupo 9 muestra esa celda como "Ocupado" y no expone el RFC del docente.
     */
    public function test_horario_de_otro_grupo_bloquea_docente_y_salon_en_la_misma_hora(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 1,
                'id_salon' => 1,
            ]],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]));

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 9]))
            ->assertOk()
            ->assertSee('Lunes|15:00:00|15:50:00', false)
            ->assertSee('Ocupado')
            ->assertDontSee('RFC HEVC800920MV4')
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: la carga de un docente no debe exceder su tope semanal configurado.
     * Preparación: se fija el tope del docente 2 en 1 hora y se intentan dos celdas; luego
     * se sube el tope a 2 horas.
     * Comprueba: con tope 1 el guardado falla en `celdas`; con tope 2 se guardan las dos
     * celdas del grupo 1.
     */
    public function test_horario_no_supera_el_tope_de_horas_semanales_del_docente(): void
    {
        $this->actingAs($this->administrador());

        $docente = Docente::findOrFail(2);
        $docente->update(['horas_semanales' => 1]);

        $lengua = Materia::where('clave', 'LEN-101')->firstOrFail();
        $matematicas = Materia::where('clave', 'MAT-101')->firstOrFail();
        $this->calificarDocente($docente->id_docente, $lengua);
        $this->calificarDocente($docente->id_docente, $matematicas);

        $celdas = [
            [
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $lengua->id_materia,
                'id_docente' => $docente->id_docente,
                'id_salon' => 1,
            ],
            [
                'dia' => 'Martes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $matematicas->id_materia,
                'id_docente' => $docente->id_docente,
                'id_salon' => 1,
            ],
        ];

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 1,
            'celdas' => $celdas,
        ])->assertSessionHasErrors('celdas');

        $docente->update(['horas_semanales' => 2]);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 1,
            'celdas' => $celdas,
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 1]));

        $this->assertSame(2, \App\Models\Horario::whereHas('clase', fn ($q) => $q->where('id_grupo', 1))->count());
    }

    /**
     * Escenario: guardar y después reemplazar una celda del horario.
     * Preparación: se registra una celda del lunes con materia, docente y salón; luego se
     * envía una nueva celda del martes para el mismo grupo.
     * Comprueba: la primera celda crea horario y clase con sus datos, la vista los muestra;
     * al guardar la segunda, la celda del lunes desaparece solo para ese grupo.
     */
    public function test_horario_guarda_y_actualiza_celdas_con_materia_docente_y_salon(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [
                [
                    'dia' => 'Lunes',
                    'inicio' => '15:00:00',
                    'fin' => '15:50:00',
                    'id_materia' => $materia->id_materia,
                    'id_docente' => 1,
                    'id_salon' => 1,
                ],
            ],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]));

        $this->assertDatabaseHas('horarios', [
            'dia_semana' => 'Lunes',
            'hora_inicio' => '15:00:00',
            'hora_fin' => '15:50:00',
            'id_salon' => 1,
        ]);
        $this->assertDatabaseHas('clases', [
            'id_materia' => $materia->id_materia,
            'id_docente' => 1,
            'id_grupo' => 3,
        ]);

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]))
            ->assertOk()
            ->assertSee('Literatura')
            ->assertSee('Felipe Martin Sánchez Cortés')
            ->assertSee('A-101')
            ->assertDontSee('site-footer');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [
                [
                    'dia' => 'Martes',
                    'inicio' => '15:50:00',
                    'fin' => '16:40:00',
                    'id_materia' => $materia->id_materia,
                    'id_docente' => 1,
                    'id_salon' => 1,
                ],
            ],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]));

        $this->assertDatabaseHas('horarios', [
            'dia_semana' => 'Martes',
            'hora_inicio' => '15:50:00',
            'hora_fin' => '16:40:00',
        ]);
        // La celda anterior desaparece del horario de este grupo (otros grupos
        // pueden seguir usando ese mismo día y hora en salones distintos).
        $this->assertSame(0, \App\Models\Horario::whereHas('clase', fn ($q) => $q->where('id_grupo', 3))
            ->where('dia_semana', 'Lunes')
            ->where('hora_inicio', '15:00:00')
            ->count());
    }

    /**
     * Escenario: una misma materia con dos docentes distintos en el horario del grupo.
     * Preparación: dos celdas de LIT-203 en días distintos, con docentes 1 y 2.
     * Comprueba: la validación rechaza el guardado con error en `celdas`.
     */
    public function test_horario_no_permite_dos_docentes_para_la_misma_materia(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);
        $this->calificarDocente(2, $materia);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [
                [
                    'dia' => 'Lunes',
                    'inicio' => '15:00:00',
                    'fin' => '15:50:00',
                    'id_materia' => $materia->id_materia,
                    'id_docente' => 1,
                    'id_salon' => 1,
                ],
                [
                    'dia' => 'Martes',
                    'inicio' => '15:00:00',
                    'fin' => '15:50:00',
                    'id_materia' => $materia->id_materia,
                    'id_docente' => 2,
                    'id_salon' => 1,
                ],
            ],
        ])->assertSessionHasErrors('celdas');
    }

    /**
     * Escenario: reglas de validación de una celda de horario.
     * Preparación: celda base del lunes con docente 1 y salón 1; se prueba una materia de
     * otro semestre, un guardado válido, el mismo bloque en otro grupo y sin cambiar el salón.
     * Comprueba: materia de otro semestre falla en `id_materia`; la celda válida se guarda;
     * el docente ya ocupado falla en `id_docente` y el salón ocupado falla en `id_salon`.
     */
    public function test_horario_rechaza_materia_de_otro_semestre_docente_solapado_y_salon_ocupado(): void
    {
        $this->actingAs($this->administrador());

        $materiaSemestreUno = Materia::where('clave', 'LEN-101')->firstOrFail();
        $materiaSemestreTres = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materiaSemestreTres);
        $this->calificarDocente(2, $materiaSemestreTres);

        $celda = [
            'dia' => 'Lunes',
            'inicio' => '15:00:00',
            'fin' => '15:50:00',
            'id_materia' => $materiaSemestreTres->id_materia,
            'id_docente' => 1,
            'id_salon' => 1,
        ];

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [array_merge($celda, ['id_materia' => $materiaSemestreUno->id_materia])],
        ])->assertSessionHasErrors('celdas.0.id_materia');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [$celda],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]));

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 9,
            'celdas' => [$celda],
        ])->assertSessionHasErrors('celdas.0.id_docente');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 9,
            'celdas' => [array_merge($celda, ['id_docente' => 2])],
        ])->assertSessionHasErrors('celdas.0.id_salon');
    }

    /**
     * Escenario: un grupo de área propedéutica (5.° semestre) solo puede usar materias de su
     * área o de tronco común.
     * Preparación: grupo 5 del área de Humanidades; se prueban una materia de otra área, una
     * del área y una de tronco común.
     * Comprueba: la vista lista Humanidades y tronco común pero no otra área; la materia ajena
     * falla en `id_materia`, y las del área y tronco común se guardan.
     */
    public function test_horario_de_area_solo_usa_materias_del_area_y_tronco_comun(): void
    {
        $this->actingAs($this->administrador());

        $grupo = Grupo::findOrFail(5);
        $materiaArea = Materia::where('clave', 'HUM-305')->firstOrFail();
        $materiaOtraArea = Materia::where('clave', 'FMT-305')->firstOrFail();
        $materiaTronco = Materia::where('clave', 'LEN-305')->firstOrFail();
        $this->calificarDocente(1, $materiaArea);
        $this->calificarDocente(1, $materiaTronco);

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => $grupo->id_grupo]))
            ->assertOk()
            ->assertSee('Humanidades')
            ->assertSee('Lengua y comunicación III')
            ->assertSee('LEN-305')
            ->assertDontSee('FMT-305')
            ->assertDontSee('CSO-305');

        $celdaBase = [
            'dia' => 'Lunes',
            'inicio' => '15:00:00',
            'fin' => '15:50:00',
            'id_docente' => 1,
            'id_salon' => 1,
        ];

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => $grupo->id_grupo,
            'celdas' => [array_merge($celdaBase, ['id_materia' => $materiaOtraArea->id_materia])],
        ])->assertSessionHasErrors('celdas.0.id_materia');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => $grupo->id_grupo,
            'celdas' => [array_merge($celdaBase, ['id_materia' => $materiaArea->id_materia])],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => $grupo->id_grupo]));

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => $grupo->id_grupo,
            'celdas' => [array_merge($celdaBase, ['id_materia' => $materiaTronco->id_materia])],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => $grupo->id_grupo]));
    }

    /**
     * Escenario: una materia no puede ocupar más bloques que sus horas semanales.
     * Preparación: se generan siete bloques del lunes para HUM-305 en el grupo 5.
     * Comprueba: con siete bloques falla la validación; con seis se guarda y quedan seis
     * registros de horario para el grupo.
     */
    public function test_horario_no_supera_el_tope_de_horas_semana_de_la_materia(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'HUM-305')->firstOrFail();
        $this->calificarDocente(1, $materia);
        $bloques = [
            ['15:00:00', '15:50:00'],
            ['15:50:00', '16:40:00'],
            ['16:40:00', '17:30:00'],
            ['17:50:00', '18:40:00'],
            ['18:40:00', '19:30:00'],
            ['19:40:00', '20:30:00'],
            ['20:30:00', '21:20:00'],
        ];

        $celdas = array_map(fn (array $bloque) => [
            'dia' => 'Lunes',
            'inicio' => $bloque[0],
            'fin' => $bloque[1],
            'id_materia' => $materia->id_materia,
            'id_docente' => 1,
            'id_salon' => 1,
        ], $bloques);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 5,
            'celdas' => $celdas,
        ])->assertSessionHasErrors('celdas');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 5,
            'celdas' => array_slice($celdas, 0, 6),
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 5]));

        $this->assertSame(6, \App\Models\Horario::whereHas('clase', fn ($q) => $q->where('id_grupo', 5))->count());
    }

    /**
     * Escenario: un grupo sin alumnos puede usar un salón con capacidad menor a su cupo.
     * Preparación: se inserta un grupo con cupo 45 y sin alumnos; se envía una celda en el
     * salón 5, cuya capacidad (35) es menor al cupo.
     * Comprueba: la vista indica que no hay alumnos activos y el horario se guarda sin error.
     */
    public function test_salon_puede_tener_menos_capacidad_que_el_cupo_si_el_grupo_no_tiene_alumnos(): void
    {
        $this->actingAs($this->administrador());

        $idGrupo = (int) DB::table('grupos')->max('id_grupo') + 1;
        DB::table('grupos')->insert([
            'id_grupo' => $idGrupo,
            'id_semestre' => 3,
            'id_plan' => 1,
            'id_area_propedeutica' => null,
            'nombre' => 'SIN-ALUMNOS',
            'cupo_maximo' => 45,
            'fecha_conclusion' => '2027-06-30',
        ]);

        $grupo = Grupo::findOrFail($idGrupo);
        $this->assertSame(0, $grupo->alumnos()->count());
        $this->assertGreaterThan(35, $grupo->cupo_maximo);

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => $grupo->id_grupo]))
            ->assertOk()
            ->assertSee('Alumnos activos');

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => $grupo->id_grupo,
            'celdas' => [[
                'dia' => 'Viernes',
                'inicio' => '20:30:00',
                'fin' => '21:20:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 1,
                // Capacidad 35, menor al cupo máximo 45, pero el grupo no tiene alumnos.
                'id_salon' => 5,
            ]],
        ])->assertRedirect(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => $grupo->id_grupo]));

        $this->assertDatabaseHas('horarios', [
            'dia_semana' => 'Viernes',
            'hora_inicio' => '20:30:00',
            'id_salon' => 5,
        ]);
    }

    /**
     * Escenario: la capacidad del salón sí se valida contra los alumnos activos del grupo.
     * Preparación: se agregan dos alumnos al grupo 3 y se crea un salón con capacidad 1.
     * Comprueba: el guardado falla en `id_salon` y la vista del horario informa los alumnos activos.
     */
    public function test_salon_si_valida_capacidad_contra_los_alumnos_activos_del_grupo(): void
    {
        $this->actingAs($this->administrador());

        $this->crearAlumnoEnGrupo(3, 'uno');
        $this->crearAlumnoEnGrupo(3, 'dos');

        $salon = Salon::create([
            'clave' => 'PEQ-01',
            'nombre' => 'Salón pequeño',
            'capacidad' => 1,
            'edificio' => 'Prueba',
            'is_active' => true,
        ]);

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Viernes',
                'inicio' => '20:30:00',
                'fin' => '21:20:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 1,
                'id_salon' => $salon->id_salon,
            ]],
        ])->assertSessionHasErrors('celdas.0.id_salon');

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]))
            ->assertOk()
            ->assertSee('Alumnos activos');
    }

    /**
     * Escenario: ciclo de alta, edición y baja lógica de un salón.
     * Preparación: administrador autenticado; se crea el salón `D-301` y luego se actualiza.
     * Comprueba: el alta se guarda con auditoría, la edición cambia clave y capacidad, y la
     * baja deja el salón con `is_active = 0` sin borrarlo.
     */
    public function test_administrador_puede_gestionar_salones_y_se_registra_en_bitacora(): void
    {
        $this->actingAs($this->administrador());

        $this->post(route('admin.salones.store'), [
            'clave' => 'D-301',
            'nombre' => 'Salón de física',
            'capacidad' => 30,
            'edificio' => 'Bloque D',
        ])->assertRedirect(route('admin.salones.index'));

        $salon = \App\Models\Salon::where('clave', 'D-301')->firstOrFail();

        $this->assertDatabaseHas('salones', [
            'id_salon' => $salon->id_salon,
            'nombre' => 'Salón de física',
            'capacidad' => 30,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'salones',
            'accion' => 'ALTA',
            'id_registro_afectado' => $salon->id_salon,
        ]);

        $this->put(route('admin.salones.update', $salon), [
            'clave' => 'D-302',
            'nombre' => 'Salón de física II',
            'capacidad' => 35,
            'edificio' => 'Bloque D',
            'is_active' => 1,
        ])->assertRedirect(route('admin.salones.index'));

        $this->assertDatabaseHas('salones', [
            'id_salon' => $salon->id_salon,
            'clave' => 'D-302',
            'capacidad' => 35,
        ]);

        $this->delete(route('admin.salones.destroy', $salon))
            ->assertRedirect(route('admin.salones.index'));

        $this->assertDatabaseHas('salones', [
            'id_salon' => $salon->id_salon,
            'is_active' => 0,
        ]);
    }

    /**
     * Escenario: el modulo de horarios solo ofrece los grupos del periodo habilitado.
     * Preparacion: se habilita Agosto-Enero y se consulta la vista sin grupo.
     * Comprueba: se listan grupos de 1.º y 3.º, pero no los de 2.º y 4.º.
     */
    public function test_horarios_solo_lista_grupos_del_periodo_habilitado(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $agosto));

        $this->get(route('admin.horarios.index', ['id_plan' => 1]))
            ->assertOk()
            ->assertSee('Periodo habilitado:')
            ->assertSee($agosto->nombre)
            ->assertSee(Grupo::findOrFail(1)->etiqueta())
            ->assertSee(Grupo::findOrFail(3)->etiqueta())
            ->assertDontSee(Grupo::findOrFail(2)->etiqueta())
            ->assertDontSee(Grupo::findOrFail(4)->etiqueta())
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: sin periodo habilitado no debe haber grupos para horario.
     * Preparacion: se consulta el modulo con el estado inicial de la demo.
     * Comprueba: se muestra el aviso de periodo y no aparece ningun grupo.
     */
    public function test_horarios_sin_periodo_habilitado_avisa_y_no_lista_grupos(): void
    {
        $this->actingAs($this->administrador());

        $this->get(route('admin.horarios.index'))
            ->assertOk()
            ->assertSee('No hay un periodo académico habilitado')
            ->assertDontSee(Grupo::findOrFail(1)->etiqueta());
    }

    /**
     * Escenario: no se puede entrar ni guardar el horario de un grupo de otro periodo.
     * Preparacion: se habilita Febrero-Julio y se intenta usar el grupo 3 de 3.er semestre.
     * Comprueba: la consulta redirige y el guardado falla en `id_grupo`.
     */
    public function test_horarios_rechaza_grupo_fuera_del_periodo_habilitado(): void
    {
        $this->actingAs($this->administrador());

        $febrero = Periodo::where('temporada', 'FEB_JUL')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $febrero));

        $this->get(route('admin.horarios.index', ['id_plan' => 1, 'id_grupo' => 3]))
            ->assertRedirect(route('admin.horarios.index', ['id_plan' => 1]))
            ->assertSessionHasErrors('id_grupo');

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(5, $materia);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 5,
                'id_salon' => 1,
            ]],
        ])->assertSessionHasErrors('id_grupo');
    }

    /**
     * Escenario: un docente ajeno al catalogo de la materia no puede impartirla.
     * Preparacion: docente 2 no esta asignado a LIT-203 en la demo.
     * Comprueba: el guardado falla en `celdas.0.id_docente`.
     */
    public function test_horario_rechaza_docente_que_no_esta_en_el_catalogo_de_la_materia(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 2,
                'id_salon' => 1,
            ]],
        ])->assertSessionHasErrors('celdas.0.id_docente');
    }

    /**
     * Escenario: una materia sin docentes en el catalogo no se puede programar.
     * Preparacion: se eliminan las asignaciones de LIT-203 y se intenta guardar.
     * Comprueba: el guardado falla en `celdas.0.id_docente`.
     */
    public function test_horario_rechaza_materia_sin_docentes_en_el_catalogo(): void
    {
        $this->actingAs($this->administrador());

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        DB::table('materia_docente')->where('id_materia', $materia->id_materia)->delete();

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 5,
                'id_salon' => 1,
            ]],
        ])->assertSessionHasErrors('celdas.0.id_docente');
    }

    /**
     * Escenario: ver y cargar una plantilla guardada desde el modulo de horarios.
     * Preparacion: se crea una plantilla compatible con el grupo 3 y se abre su horario.
     * Comprueba: la plantilla aparece en la vista y al cargarla reemplaza el horario del grupo.
     */
    public function test_horarios_muestra_plantillas_guardadas_y_permite_cargarlas(): void
    {
        $this->actingAs($this->administrador());

        $agosto = Periodo::where('temporada', 'AGO_ENE')->firstOrFail();
        $this->post(route('admin.grupos.periodo.habilitar', $agosto));

        $grupo = Grupo::findOrFail(3);
        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        $this->calificarDocente(1, $materia);

        $plantilla = PlantillaHorario::create([
            'nombre' => 'Plantilla de prueba LIT',
            'id_plan' => $grupo->id_plan,
            'id_semestre' => $grupo->id_semestre,
            'id_area_propedeutica' => $grupo->id_area_propedeutica,
            'celdas_json' => [[
                'dia' => 'Lunes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => 1,
                'id_salon' => 1,
            ]],
        ]);

        $this->get(route('admin.horarios.index', ['id_plan' => $grupo->id_plan, 'id_grupo' => $grupo->id_grupo]))
            ->assertOk()
            ->assertSee('Plantillas guardadas')
            ->assertSee('Plantilla de prueba LIT')
            ->assertSee('Cargar en este grupo')
            ->assertSee(route('admin.horarios.plantilla.aplicar', $plantilla->id_plantilla_horario));

        $this->post(route('admin.horarios.plantilla.aplicar', $plantilla), [
            'id_grupo' => $grupo->id_grupo,
        ])->assertRedirect(route('admin.horarios.index', [
            'id_plan' => $grupo->id_plan,
            'id_grupo' => $grupo->id_grupo,
        ]))->assertSessionHas('status');

        $this->assertSame(
            1,
            Horario::whereHas('clase', fn ($query) => $query->where('id_grupo', $grupo->id_grupo))->count()
        );
        $this->assertDatabaseHas('clases', [
            'id_grupo' => $grupo->id_grupo,
            'id_materia' => $materia->id_materia,
            'id_docente' => 1,
            'is_active' => 1,
        ]);
    }
}
