<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas mínimas de acceso para una instalación limpia.
 *
 * Crea exactamente un usuario por rol, con su perfil asociado, sin datos
 * académicos de demostración. Se ejecuta de forma explícita:
 *
 *     php artisan db:seed --class=UsuariosAccesoSeeder
 */
class UsuariosAccesoSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Prueba123!');
        $ahora = now();

        $cuentas = [
            ['username' => 'superadmin', 'id_rol' => 1],
            ['username' => 'admin.escolar', 'id_rol' => 2],
            ['username' => 'docente.historia', 'id_rol' => 3],
            ['username' => 'alumno.prueba', 'id_rol' => 4],
            ['username' => 'tutor.prueba', 'id_rol' => 5],
        ];

        foreach ($cuentas as $cuenta) {
            DB::table('usuarios')->updateOrInsert(
                ['username' => $cuenta['username']],
                [
                    'id_rol' => $cuenta['id_rol'],
                    'password_hash' => $password,
                    'is_active' => true,
                    'intentos_fallidos' => 0,
                    'bloqueado_hasta' => null,
                    'updated_at' => $ahora,
                    'created_at' => $ahora,
                ]
            );
        }

        $ids = DB::table('usuarios')
            ->whereIn('username', array_column($cuentas, 'username'))
            ->pluck('id_usuario', 'username');

        DB::table('administradores')->updateOrInsert(
            ['id_usuario' => $ids['admin.escolar']],
            [
                'id_puesto' => 1,
                'nombre' => 'Administrador',
                'apellido_paterno' => 'Escolar',
                'apellido_materno' => null,
                'matricula_rfc' => 'ADM-ESCOLAR-01',
                'correo_institucional' => 'admin.escolar@eba-amr.edu.mx',
                'is_active' => true,
                'updated_at' => $ahora,
                'created_at' => $ahora,
            ]
        );

        DB::table('docentes')->updateOrInsert(
            ['id_usuario' => $ids['docente.historia']],
            [
                'id_capacitacion' => null,
                'id_area_propedeutica' => null,
                'nombre' => 'Docente',
                'apellido_paterno' => 'Historia',
                'apellido_materno' => null,
                'matricula_rfc' => 'DOC-HISTORIA-01',
                'correo_institucional' => 'docente.historia@eba-amr.edu.mx',
                'is_active' => true,
                'updated_at' => $ahora,
                'created_at' => $ahora,
            ]
        );

        DB::table('tutores')->updateOrInsert(
            ['id_usuario' => $ids['tutor.prueba']],
            [
                'nombre' => 'Tutor',
                'apellido_paterno' => 'Prueba',
                'apellido_materno' => null,
                'telefono' => '2281234567',
                'correo' => 'tutor.prueba@eba-amr.edu.mx',
                'ine_ruta' => 'tutores/ine_prueba.pdf',
                'is_active' => true,
                'updated_at' => $ahora,
                'created_at' => $ahora,
            ]
        );

        $idTutor = DB::table('tutores')
            ->where('id_usuario', $ids['tutor.prueba'])
            ->value('id_tutor');

        DB::table('alumnos')->updateOrInsert(
            ['id_usuario' => $ids['alumno.prueba']],
            [
                'id_tutor' => $idTutor,
                'id_estado_alumno' => 2, // activo
                'id_plan' => 1,
                'id_semestre' => 1,
                'id_capacitacion' => null,
                'id_area_propedeutica' => null,
                'actividad_escolar_apa' => null,
                'id_grupo' => null,
                'nombre' => 'Alumno',
                'apellido_paterno' => 'Prueba',
                'apellido_materno' => null,
                'curp' => 'AUPX010101HDFRRS01',
                'acta_nacimiento_ruta' => 'alumnos/acta_prueba.pdf',
                'boleta_secundaria_ruta' => 'alumnos/boleta_prueba.pdf',
                'correo' => 'alumno.prueba@eba-amr.edu.mx',
                'promedio_general' => 0,
                'updated_at' => $ahora,
                'created_at' => $ahora,
            ]
        );

        $idAlumno = DB::table('alumnos')
            ->where('id_usuario', $ids['alumno.prueba'])
            ->value('id_alumno');

        // La tabla pivote es la fuente de verdad del portal del tutor.
        DB::table('alumno_tutores')->updateOrInsert(
            ['id_alumno' => $idAlumno, 'id_tutor' => $idTutor],
            ['updated_at' => $ahora, 'created_at' => $ahora]
        );
    }
}
