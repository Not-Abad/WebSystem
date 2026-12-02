<?php

namespace Tests\Feature;


use Database\Seeders\Demo\DemoDataSeeder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DemoDataSeeder::class;

    /**
     * Escenario: carga de la pantalla pública de acceso.
     * Preparación: se solicita `/login` sin sesión.
     * Comprueba: la página responde 200 con los textos del portal y no filtra perfiles
     * de acceso ni la contraseña de prueba de la demo.
     */
    public function test_pagina_de_login_carga(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Portal')
            ->assertSee('Acceso institucional')
            ->assertSeeText('Bienvenido de nuevo')
            ->assertDontSee('Perfiles con acceso al sistema')
            ->assertDontSee('Prueba123!');
    }

    /**
     * Escenario: inicio de sesión con credenciales válidas de administrador.
     * Preparación: usuario `admin.escolar` del seeder demo y su contraseña `Prueba123!`.
     * Comprueba: redirige al panel, autentica al usuario y el panel muestra su rol y módulos.
     */
    public function test_usuario_puede_iniciar_sesion_y_ve_su_panel(): void
    {
        $usuario = User::where('username', 'admin.escolar')->firstOrFail();

        $this->post('/login', [
            'username' => 'admin.escolar',
            'password' => 'Prueba123!',
        ])->assertRedirect(route('panel'));

        $this->assertAuthenticatedAs($usuario);

        $this->get(route('panel'))
            ->assertOk()
            ->assertSee('Administrador')
            ->assertSee('Expedientes');
    }

    /**
     * Escenario: el usuario visita una ruta protegida y luego inicia sesión.
     * Preparación: se accede a `admin.alumnos.index` sin autenticarse y se envían credenciales válidas.
     * Comprueba: aun con una URL pretendida, el login siempre redirige al panel propio.
     */
    public function test_login_siempre_abre_mi_panel_aunque_haya_una_url_intendida(): void
    {
        $this->get(route('admin.alumnos.index'));

        $this->post('/login', [
            'username' => 'admin.escolar',
            'password' => 'Prueba123!',
        ])->assertRedirect(route('panel'));
    }

    /**
     * Escenario: intento de acceso con contraseña incorrecta.
     * Preparación: usuario válido con una contraseña equivocada.
     * Comprueba: regresa al login con error en `password` y el usuario no queda autenticado.
     */
    public function test_credenciales_incorrectas_no_autentican(): void
    {
        $this->from('/login')->post('/login', [
            'username' => 'admin.escolar',
            'password' => 'contraseña-incorrecta',
        ])->assertRedirect('/login')->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    /**
     * Escenario: un usuario existente pero desactivado intenta entrar.
     * Preparación: se marca `is_active = false` al usuario `docente.prueba`.
     * Comprueba: el login falla con error en `username` y no se autentica.
     */
    public function test_usuario_inactivo_no_puede_ingresar(): void
    {
        $usuario = User::where('username', 'docente.prueba')->firstOrFail();
        $usuario->is_active = false;
        $usuario->save();

        $this->from('/login')->post('/login', [
            'username' => $usuario->username,
            'password' => 'Prueba123!',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    /**
     * Escenario: un alumno inicia y cierra sesión.
     * Preparación: credenciales válidas de `alumno.prueba`.
     * Comprueba: tras el login redirige al panel y queda autenticado; al cerrar sesión
     * redirige al login y queda como invitado.
     */
    public function test_cierre_de_sesion(): void
    {
        $this->post('/login', [
            'username' => 'alumno.prueba',
            'password' => 'Prueba123!',
        ])->assertRedirect(route('panel'));

        $this->assertAuthenticated();

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
