<?php

namespace App\Services;

use App\Models\Clase;
use App\Models\Docente;
use App\Models\EstadoAlumno;
use App\Models\Grupo;
use App\Models\Horario;
use App\Models\Materia;
use App\Models\PlantillaHorario;
use App\Models\Salon;
use App\Support\HorariosPortal;
use Illuminate\Support\Facades\DB;

/**
 * Aplica una plantilla de horario a un grupo.
 *
 * Solo copia celdas que sigan siendo validas para el plan, semestre, area y
 * catalogo de docentes calificados del grupo destino. Las celdas que se
 * empalman con otros grupos o entre si se omiten.
 */
class PlantillaHorarioService
{
    public function aplicar(Grupo $grupo, PlantillaHorario $plantilla): int
    {
        $grupo->loadMissing(['semestre', 'plan', 'area']);

        $celdas = $plantilla->celdas();
        if ($celdas === []) {
            return 0;
        }

        $materias = $this->materiasDisponibles($grupo);
        $materiasValidas = $materias->pluck('id_materia')->map(fn ($id) => (int) $id)->all();
        $docentesCalificados = empty($materiasValidas)
            ? collect()
            : DB::table('materia_docente')
                ->whereIn('id_materia', $materiasValidas)
                ->get()
                ->groupBy('id_materia')
                ->map(fn ($filas) => $filas->pluck('id_docente')->map(fn ($id) => (int) $id)->unique()->values()->all());

        $idsDocentes = collect($celdas)->pluck('id_docente')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $idsSalones = collect($celdas)->pluck('id_salon')->filter()->map(fn ($id) => (int) $id)->unique()->values();

        $docentesActivos = Docente::whereIn('id_docente', $idsDocentes)
            ->where('is_active', true)
            ->pluck('id_docente')
            ->map(fn ($id) => (int) $id)
            ->all();

        $salonesActivos = Salon::whereIn('id_salon', $idsSalones)
            ->where('is_active', true)
            ->pluck('id_salon')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ocupacionDocentes = $this->ocupacionOtrosGrupos('id_docente', $idsDocentes->all(), $grupo);
        $ocupacionSalones = $this->ocupacionOtrosGrupos('id_salon', $idsSalones->all(), $grupo);
        $clavesValidas = array_flip(HorariosPortal::clavesClase());

        return DB::transaction(function () use (
            $grupo,
            $celdas,
            $materiasValidas,
            $docentesCalificados,
            $docentesActivos,
            $salonesActivos,
            $ocupacionDocentes,
            $ocupacionSalones,
            $clavesValidas
        ) {
            $this->limpiarHorario($grupo);

            $aplicadas = 0;
            $docentePorMateria = [];
            $docentesEnPlantilla = [];
            $salonesEnPlantilla = [];

            foreach ($celdas as $celda) {
                $idMateria = (int) ($celda['id_materia'] ?? 0);
                $idDocente = (int) ($celda['id_docente'] ?? 0);
                $idSalon = (int) ($celda['id_salon'] ?? 0);
                $dia = $celda['dia'] ?? null;
                $inicio = isset($celda['inicio']) ? substr((string) $celda['inicio'], 0, 8) : null;
                $fin = isset($celda['fin']) ? substr((string) $celda['fin'], 0, 8) : null;

                if (! $idMateria || ! $idDocente || ! $idSalon || ! $dia || ! $inicio || ! $fin) {
                    continue;
                }

                $clave = HorariosPortal::claveCelda($dia, $inicio, $fin);
                if (! isset($clavesValidas[$clave])) {
                    continue;
                }

                if (! in_array($idMateria, $materiasValidas, true)) {
                    continue;
                }

                if (! in_array($idDocente, $docentesActivos, true) || ! in_array($idSalon, $salonesActivos, true)) {
                    continue;
                }

                $calificados = $docentesCalificados->get($idMateria, $docentesCalificados->get((string) $idMateria, []));
                if (! in_array($idDocente, $calificados, true)) {
                    continue;
                }

                $docenteFijo = $docentePorMateria[$idMateria] ?? null;
                if ($docenteFijo !== null && $docenteFijo !== $idDocente) {
                    continue;
                }

                if (isset($ocupacionDocentes[$idDocente][$clave])
                    || isset($ocupacionSalones[$idSalon][$clave])
                    || isset($docentesEnPlantilla[$idDocente][$clave])
                    || isset($salonesEnPlantilla[$idSalon][$clave])) {
                    continue;
                }

                $clase = Clase::firstOrCreate([
                    'id_materia' => $idMateria,
                    'id_docente' => $idDocente,
                    'id_grupo' => $grupo->id_grupo,
                ], ['is_active' => true]);

                if (! $clase->is_active) {
                    $clase->update(['is_active' => true]);
                }

                Horario::create([
                    'id_clase' => $clase->id_clase,
                    'dia_semana' => $dia,
                    'hora_inicio' => $inicio,
                    'hora_fin' => $fin,
                    'id_salon' => $idSalon,
                ]);

                $docentePorMateria[$idMateria] = $idDocente;
                $docentesEnPlantilla[$idDocente][$clave] = true;
                $salonesEnPlantilla[$idSalon][$clave] = true;
                $aplicadas++;
            }

            return $aplicadas;
        });
    }

    /**
     * Materias activas del plan, semestre y area del grupo.
     *
     * @return \Illuminate\Support\Collection<int, Materia>
     */
    private function materiasDisponibles(Grupo $grupo)
    {
        $materias = Materia::where('id_plan', $grupo->id_plan)
            ->where('id_semestre', $grupo->id_semestre)
            ->where('is_active', true)
            ->get();

        $numero = (int) $grupo->semestre?->numero_semestre;
        if (in_array($numero, [5, 6], true)) {
            $materias = $materias->filter(function (Materia $materia) use ($grupo) {
                if ((bool) $materia->es_tronco_comun) {
                    return true;
                }

                return $grupo->id_area_propedeutica
                    && (int) $materia->id_area_propedeutica === (int) $grupo->id_area_propedeutica;
            });
        }

        return $materias->values();
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, array<string, bool>>
     */
    private function ocupacionOtrosGrupos(string $columna, array $ids, Grupo $grupo): array
    {
        if ($ids === []) {
            return [];
        }

        $ocupacion = [];

        // El docente se guarda en la clase y el salon en cada bloque de horario.
        $tabla = $columna === 'id_salon' ? 'horarios' : 'clases';

        DB::table('horarios')
            ->join('clases', 'clases.id_clase', '=', 'horarios.id_clase')
            ->whereIn($tabla.'.'.$columna, $ids)
            ->where('clases.id_grupo', '!=', $grupo->id_grupo)
            ->where('clases.is_active', true)
            ->get([
                $tabla.'.'.$columna.' AS referencia',
                'horarios.dia_semana',
                'horarios.hora_inicio',
                'horarios.hora_fin',
            ])
            ->each(function ($fila) use (&$ocupacion, $columna) {
                $clave = HorariosPortal::claveCelda(
                    $fila->dia_semana,
                    substr((string) $fila->hora_inicio, 0, 8),
                    substr((string) $fila->hora_fin, 0, 8)
                );

                $ocupacion[(int) $fila->referencia][$clave] = true;
            });

        return $ocupacion;
    }

    private function limpiarHorario(Grupo $grupo): void
    {
        $clasesAnteriores = Clase::where('id_grupo', $grupo->id_grupo)->get();
        if ($clasesAnteriores->isEmpty()) {
            return;
        }

        $ids = $clasesAnteriores->pluck('id_clase')->all();
        Horario::whereIn('id_clase', $ids)->delete();

        $clasesAnteriores->each(function (Clase $clase) {
            if (DB::table('criterios_evaluacion')->where('id_clase', $clase->id_clase)->exists()) {
                $clase->update(['is_active' => false]);
            } else {
                $clase->delete();
            }
        });
    }
}
