<?php

namespace Tests\Feature;


use Database\Seeders\Demo\DemoDataSeeder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GestorArchivosTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->makeDirectory('alumnos');
    }

    private function administrador(): User
    {
        return User::where('username', 'admin.escolar')->firstOrFail();
    }

    /**
     * Escenario: el panel del administrador debe ofrecer acceso al gestor de archivos.
     * Preparación: sesión iniciada como `admin.escolar`.
     * Comprueba: el panel carga y muestra el enlace y el título "Gestor de archivos".
     */
    public function test_panel_de_administrador_enlaza_el_gestor_de_archivos(): void
    {
        $this->actingAs($this->administrador())
            ->get(route('panel'))
            ->assertOk()
            ->assertSee(route('admin.archivos.index'))
            ->assertSee('Gestor de archivos');
    }

    /**
     * Escenario: ciclo completo del gestor con un administrador autenticado.
     * Preparación: disco `local` simulado; se crea la carpeta "Boletas 2026" y se sube un PDF.
     * Comprueba: carpeta y archivo existen, la descarga responde 200, la eliminación borra el
     * archivo y cada alta/baja queda registrada en la bitácora de auditoría.
     */
    public function test_administrador_puede_crear_carpetas_subir_descargar_y_eliminar_archivos(): void
    {
        $this->actingAs($this->administrador());

        $this->post(route('admin.archivos.carpeta'), [
            'ruta' => '',
            'nombre' => 'Boletas 2026',
        ])->assertRedirect();

        $this->assertTrue(Storage::disk('local')->directoryExists('Boletas 2026'));
        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'archivos',
            'accion' => 'ALTA',
        ]);

        $this->post(route('admin.archivos.subir'), [
            'ruta' => 'Boletas 2026',
            'archivo' => UploadedFile::fake()->create('boleta.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $archivos = Storage::disk('local')->allFiles('Boletas 2026');
        $this->assertCount(1, $archivos);

        $ruta = $archivos[0];

        $this->get(route('admin.archivos.descargar', ['archivo' => $ruta]))
            ->assertOk();

        $this->delete(route('admin.archivos.eliminar'), [
            'tipo' => 'archivo',
            'ruta' => $ruta,
        ])->assertRedirect();

        Storage::disk('local')->assertMissing($ruta);
        $this->assertDatabaseHas('bitacora_auditoria', [
            'tabla_afectada' => 'archivos',
            'accion' => 'BAJA',
        ]);
    }

    /**
     * Escenario: se intenta crear una carpeta con `../` para salir del directorio base.
     * Preparación: disco `local` simulado y sesión de administrador.
     * Comprueba: la validación del nombre falla y no se crea la carpeta fuera de la raíz.
     */
    public function test_no_se_pueden_crear_carpetas_con_ruta_traversal(): void
    {
        $this->actingAs($this->administrador())
            ->post(route('admin.archivos.carpeta'), [
                'ruta' => '',
                'nombre' => '../salir',
            ])
            ->assertSessionHasErrors('nombre');

        $this->assertFalse(Storage::disk('local')->directoryExists('salir'));
    }

    /**
     * Escenario: el selector de archivos usado desde un formulario devuelve la función JS
     * que llena el campo destino.
     * Preparación: se coloca un PDF en `alumnos` dentro del disco simulado.
     * Comprueba: la respuesta incluye `parent.seleccionarArchivo` y no renderiza el layout completo.
     */
    public function test_selector_de_archivos_devuelve_la_funcion_para_llenar_el_campo(): void
    {
        Storage::disk('local')->put('alumnos/acta.pdf', 'contenido de prueba');

        $this->actingAs($this->administrador())
            ->get(route('admin.archivos.picker', [
                'campo' => 'acta_nacimiento_ruta',
                'ruta' => 'alumnos',
            ]))
            ->assertOk()
            ->assertSee('parent.seleccionarArchivo', false)
            ->assertDontSee('site-footer');
    }

    /**
     * Escenario: un usuario con rol docente intenta abrir el gestor de archivos.
     * Preparación: sesión iniciada como `docente.prueba`.
     * Comprueba: el acceso se rechaza con 403.
     */
    public function test_otro_rol_no_puede_acceder_al_gestor_de_archivos(): void
    {
        $docente = User::where('username', 'docente.prueba')->firstOrFail();

        $this->actingAs($docente)
            ->get(route('admin.archivos.index'))
            ->assertForbidden();
    }
}
