<?php

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Precarga el catalogo de docentes calificados por materia a partir de las
 * clases activas de la demo.
 *
 * La relacion materia_docente es la fuente de verdad para el selector de
 * docentes del horario: solo aparecen los profesores que el catalogo del plan
 * de estudios tiene asignados a cada materia.
 */
class MateriaDocenteSeeder extends Seeder
{
    public function run(): void
    {
        $pares = DB::table('clases')
            ->where('is_active', true)
            ->select('id_materia', 'id_docente')
            ->distinct()
            ->get()
            ->map(fn ($par) => [
                'id_materia' => (int) $par->id_materia,
                'id_docente' => (int) $par->id_docente,
            ])
            ->unique(fn (array $par) => $par['id_materia'].'-'.$par['id_docente'])
            ->values()
            ->all();

        foreach (array_chunk($pares, 200) as $lote) {
            DB::table('materia_docente')->insertOrIgnore($lote);
        }
    }
}
