<?php

namespace Tests\Feature;


use Database\Seeders\Demo\DemoDataSeeder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocentePerfilTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    private function docente(): User
    {
        return User::where('username', 'docente.historia')->firstOrFail();
    }

    /**
     * Escenario: un docente consulta su perfil institucional.
     * Preparación: usuario `docente.historia` cargado por el seeder demo.
     * Comprueba: la vista "Mis datos" muestra nombre, CURP, RFC, correo, número de SEP y
     * cédula, invita a subir imagen de perfil y no expone el hash de contraseña.
     */
    public function test_docente_ve_sus_datos_institucionales_completos(): void
    {
        $usuario = $this->docente();
        $docente = $usuario->docente()->firstOrFail();

        $this->actingAs($usuario)
            ->get(route('docente.perfil.index'))
            ->assertOk()
            ->assertSee('Mis datos')
            ->assertSee($docente->nombreCompleto())
            ->assertSee($docente->curp)
            ->assertSee($docente->rfc)
            ->assertSee($docente->correo_institucional)
            ->assertSee($docente->numero_personal_sep)
            ->assertSee($docente->cedula_profesional)
            ->assertSee('Imagen de perfil')
            ->assertSee('Horario laboral')
            ->assertSee('bloques disponibles')
            ->assertDontSee('password_hash');
    }

    /**
     * Escenario: el docente consulta su horario laboral en "Mis datos".
     * Preparación: docente con bloques de trabajo cargados por el seeder demo.
     * Comprueba: se muestran sus bloques disponibles como texto de solo lectura y
     * el conteo coincide con los bloques registrados.
     */
    public function test_mis_datos_muestran_el_horario_laboral_del_docente(): void
    {
        $usuario = $this->docente();
        $docente = $usuario->docente()->firstOrFail();
        $total = $docente->horarioTrabajo()->count();

        $this->assertGreaterThan(0, $total);

        $this->actingAs($usuario)
            ->get(route('docente.perfil.index'))
            ->assertOk()
            ->assertSee('Horario laboral')
            ->assertSee((string) $total)
            ->assertSee('de 35 bloques disponibles')
            ->assertSee('Disponible')
            ->assertDontSee('name="horario_trabajo[]"', false);
    }

    /**
     * Escenario: un docente sube una imagen de perfil y luego abre su panel.
     * Preparación: disco `public` simulado y un PNG mínimo válido como archivo falso.
     * Comprueba: la ruta se guarda en el docente y en el disco, y el panel muestra la foto.
     */
    public function test_docente_puede_subir_imagen_de_perfil_y_se_muestra_en_el_panel(): void
    {
        Storage::fake('public');

        $usuario = $this->docente();

        $this->actingAs($usuario)
            ->post(route('docente.perfil.foto'), [
                'foto_perfil' => UploadedFile::fake()->createWithContent(
                    'perfil.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==')
                ),
            ])
            ->assertRedirect();

        $docente = $usuario->docente()->firstOrFail();
        $this->assertNotNull($docente->foto_perfil_ruta);
        Storage::disk('public')->assertExists($docente->foto_perfil_ruta);

        $this->get(route('panel'))
            ->assertOk()
            ->assertSee($docente->foto_perfil_ruta)
            ->assertSee('panel-avatar-foto');
    }

    /**
     * Escenario: un docente intenta subir un archivo que no es imagen.
     * Preparación: disco `public` simulado y un archivo de texto falso.
     * Comprueba: la validación de `foto_perfil` falla y el docente queda sin foto asignada.
     */
    public function test_rechaza_archivos_que_no_son_imagenes(): void
    {
        Storage::fake('public');

        $usuario = $this->docente();

        $this->actingAs($usuario)
            ->post(route('docente.perfil.foto'), [
                'foto_perfil' => UploadedFile::fake()->create('perfil.txt', 8, 'text/plain'),
            ])
            ->assertSessionHasErrors('foto_perfil');

        $this->assertNull($usuario->docente()->firstOrFail()->foto_perfil_ruta);
    }

    /**
     * Escenario: un usuario con rol alumno intenta entrar al perfil docente.
     * Preparación: usuario `alumno.prueba` del seeder demo.
     * Comprueba: el acceso se rechaza con 403 por restricción de rol.
     */
    public function test_otros_roles_no_pueden_consultar_mis_datos(): void
    {
        $alumno = User::where('username', 'alumno.prueba')->firstOrFail();

        $this->actingAs($alumno)
            ->get(route('docente.perfil.index'))
            ->assertForbidden();
    }
}
