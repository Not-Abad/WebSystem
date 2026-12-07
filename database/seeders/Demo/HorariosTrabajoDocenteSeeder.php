<?php

namespace Database\Seeders\Demo;

use App\Support\HorariosPortal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Convierte el tope de horas de los docentes sembrados en un horario real.
 *
 * La migración de horarios de trabajo solo alcanza a los docentes que existen
 * cuando se ejecuta. Los docentes creados por los seeders después de migrar
 * necesitan este paso para quedar en el mismo formato que los perfiles reales:
 * primero conserva los bloques donde ya tienen clases y después completa la
 * semana hasta su tope de horas semanales.
 */
class HorariosTrabajoDocenteSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('horarios_trabajo_docente')) {
            return;
        }

        $todos = [];

        foreach (HorariosPortal::DIAS as $dia) {
            foreach (HorariosPortal::bloquesClase() as $bloque) {
                $todos[] = [
                    'dia_semana' => $dia,
                    'hora_inicio' => $bloque['inicio'],
                    'hora_fin' => $bloque['fin'],
                ];
            }
        }

        $docentes = DB::table('docentes')
            ->select('id_docente', 'horas_semanales')
            ->orderBy('id_docente')
            ->get();

        foreach ($docentes as $docente) {
            $seleccionados = $this->bloquesConClase((int) $docente->id_docente);
            $limite = max(0, min(count($todos), (int) ($docente->horas_semanales ?? 0)));
            $objetivo = max($limite, count($seleccionados));

            foreach ($todos as $bloque) {
                if (count($seleccionados) >= $objetivo) {
                    break;
                }

                $clave = $this->clave($bloque);
                if (! isset($seleccionados[$clave])) {
                    $seleccionados[$clave] = $bloque;
                }
            }

            $ahora = now();
            $filas = [];

            foreach ($seleccionados as $bloque) {
                $filas[] = [
                    'id_docente' => $docente->id_docente,
                    'dia_semana' => $bloque['dia_semana'],
                    'hora_inicio' => $bloque['hora_inicio'],
                    'hora_fin' => $bloque['hora_fin'],
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }

            if ($filas !== []) {
                DB::table('horarios_trabajo_docente')->insertOrIgnore($filas);
            }
        }
    }

    /**
     * Bloques en los que el docente ya tiene clases activas.
     *
     * @return array<string, array{dia_semana: string, hora_inicio: string, hora_fin: string}>
     */
    private function bloquesConClase(int $idDocente): array
    {
        $bloques = [];

        $asignados = DB::table('horarios')
            ->join('clases', 'clases.id_clase', '=', 'horarios.id_clase')
            ->where('clases.id_docente', $idDocente)
            ->where('clases.is_active', true)
            ->select('horarios.dia_semana', 'horarios.hora_inicio', 'horarios.hora_fin')
            ->get();

        foreach ($asignados as $asignado) {
            $inicio = $this->normalizarHora($asignado->hora_inicio);
            $fin = $this->normalizarHora($asignado->hora_fin);

            foreach (HorariosPortal::bloquesClase() as $bloque) {
                if ($bloque['inicio'] !== $inicio || $bloque['fin'] !== $fin) {
                    continue;
                }

                $bloque = [
                    'dia_semana' => $asignado->dia_semana,
                    'hora_inicio' => $bloque['inicio'],
                    'hora_fin' => $bloque['fin'],
                ];

                $bloques[$this->clave($bloque)] = $bloque;
                break;
            }
        }

        return $bloques;
    }

    private function normalizarHora(mixed $hora): string
    {
        return substr((string) $hora, 0, 5).':00';
    }

    /**
     * @param  array{dia_semana: string, hora_inicio: string, hora_fin: string}  $bloque
     */
    private function clave(array $bloque): string
    {
        return HorariosPortal::claveCelda(
            $bloque['dia_semana'],
            $bloque['hora_inicio'],
            $bloque['hora_fin']
        );
    }
}
