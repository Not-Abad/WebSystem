<?php

namespace Tests\Feature;

use App\Models\Docente;
use App\Models\Materia;
use App\Models\User;
use App\Support\HorariosPortal;
use Database\Seeders\Demo\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HorarioTrabajoDocenteTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    private function administrador(): User
    {
        return User::where('username', 'admin.escolar')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datosDocente(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Horario',
            'apellido_paterno' => 'Prueba',
            'apellido_materno' => 'Trabajo',
            'curp' => 'HOPT900101HDFRRS01',
            'rfc' => 'HOPT900101AB1',
            'correo_institucional' => 'horario.prueba@eba-amr.edu.mx',
            'horario_trabajo' => array_slice(HorariosPortal::clavesClase(), 0, 3),
            'licenciatura' => 'Licenciatura en Informática',
            'username' => 'docente.horario.trabajo',
            'password' => 'Prueba123!',
            'password_confirmation' => 'Prueba123!',
        ], $cambios);
    }

    public function test_alta_y_edicion_de_docente_guardan_el_horario_de_trabajo_completo(): void
    {
        $this->actingAs($this->administrador());

        $this->get(route('admin.docentes.create'))
            ->assertOk()
            ->assertSee('Horario de trabajo semanal')
            ->assertSee('horario_trabajo[]', false);

        $this->post(route('admin.docentes.store'), $this->datosDocente())
            ->assertRedirect(route('admin.docentes.index'));

        $docente = Docente::where('correo_institucional', 'horario.prueba@eba-amr.edu.mx')->firstOrFail();

        $this->assertSame(3, $docente->horas_semanales);
        $this->assertSame(3, $docente->horarioTrabajo()->count());
        $this->assertDatabaseHas('horarios_trabajo_docente', [
            'id_docente' => $docente->id_docente,
            'dia_semana' => 'Lunes',
            'hora_inicio' => '15:00:00',
            'hora_fin' => '15:50:00',
        ]);

        $this->put(route('admin.docentes.update', $docente), $this->datosDocente([
            'horario_trabajo' => array_slice(HorariosPortal::clavesClase(), 5, 2),
            'is_active' => 1,
        ]))->assertRedirect(route('admin.docentes.index'));

        $docente->refresh();

        $this->assertSame(2, $docente->horas_semanales);
        $this->assertSame(2, $docente->horarioTrabajo()->count());
        $this->assertDatabaseMissing('horarios_trabajo_docente', [
            'id_docente' => $docente->id_docente,
            'dia_semana' => 'Lunes',
            'hora_inicio' => '15:00:00',
        ]);
    }

    public function test_horario_de_clase_rechaza_bloques_fuera_del_horario_de_trabajo(): void
    {
        $this->actingAs($this->administrador());

        $docente = Docente::findOrFail(1);
        $docente->horarioTrabajo()->delete();
        $docente->horarioTrabajo()->createMany(
            HorariosPortal::normalizarBloques(['Lunes|15:00:00|15:50:00'])
        );

        $materia = Materia::where('clave', 'LIT-203')->firstOrFail();
        DB::table('materia_docente')->insertOrIgnore([
            'id_materia' => $materia->id_materia,
            'id_docente' => $docente->id_docente,
        ]);

        $this->post(route('admin.horarios.guardar'), [
            'id_plan' => 1,
            'id_grupo' => 3,
            'celdas' => [[
                'dia' => 'Martes',
                'inicio' => '15:00:00',
                'fin' => '15:50:00',
                'id_materia' => $materia->id_materia,
                'id_docente' => $docente->id_docente,
                'id_salon' => 1,
            ]],
        ])->assertSessionHasErrors('celdas.0.id_docente');
    }
}
