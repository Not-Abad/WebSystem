<?php

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * El alumno de prueba ya aceptó los criterios para que el tutor pueda ver sus
 * calificaciones. El resto del grupo queda pendiente y se muestra en el módulo
 * del docente hasta que acepten.
 */
class AceptacionesCriteriosDemoSeeder extends Seeder
{
    public function run(): void
    {
        $idUsuario = DB::table('usuarios')->where('username', 'alumno.prueba')->value('id_usuario');

        if (! $idUsuario) {
            return;
        }

        $alumno = DB::table('alumnos')->where('id_usuario', $idUsuario)->first();

        if (! $alumno || ! $alumno->id_grupo) {
            return;
        }

        $ahora = now()->toDateTimeString();
        $idsClase = DB::table('clases')
            ->where('id_grupo', $alumno->id_grupo)
            ->where('is_active', 1)
            ->pluck('id_clase');

        foreach ($idsClase as $idClase) {
            $evaluaciones = DB::table('evaluaciones')
                ->where('id_clase', $idClase)
                ->orderBy('parcial')
                ->get();

            foreach ($evaluaciones as $evaluacion) {
                $existe = DB::table('aceptaciones_criterios')
                    ->where('id_alumno', $alumno->id_alumno)
                    ->where('id_evaluacion', $evaluacion->id_evaluacion)
                    ->exists();

                if ($existe) {
                    continue;
                }

                $criterios = DB::table('criterios_evaluacion')
                    ->where('id_evaluacion', $evaluacion->id_evaluacion)
                    ->orderBy('id_criterio')
                    ->get()
                    ->map(fn ($criterio) => [
                        'id_criterio' => (int) $criterio->id_criterio,
                        'nombre_rubro' => (string) $criterio->nombre_rubro,
                        'tipo_evidencia' => (string) $criterio->tipo_evidencia,
                        'porcentaje' => (float) $criterio->porcentaje,
                        'fecha_entrega' => $criterio->fecha_entrega ?: null,
                    ])
                    ->all();

                DB::table('aceptaciones_criterios')->insert([
                    'id_alumno' => $alumno->id_alumno,
                    'id_clase' => $idClase,
                    'id_evaluacion' => $evaluacion->id_evaluacion,
                    'criterios' => json_encode($criterios),
                    'fecha_aceptacion' => $ahora,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        }
    }
}
