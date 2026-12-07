<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Completa la relacion materia_docente con los docentes que ya imparten
     * cada materia en las clases activas. En instalaciones nuevas la migracion
     * corre antes de los seeders y no inserta filas; los datos demo se cargan
     * con MateriaDocenteSeeder.
     */
    public function up(): void
    {
        if (! Schema::hasTable('materia_docente')
            || ! Schema::hasTable('clases')
            || ! Schema::hasTable('materias')) {
            return;
        }

        $pares = DB::table('clases')
            ->join('materias', 'materias.id_materia', '=', 'clases.id_materia')
            ->where('clases.is_active', true)
            ->select('clases.id_materia', 'clases.id_docente')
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

    public function down(): void
    {
        // Los datos backfilled no se eliminan al revertir: pueden ser curados
        // posteriormente desde el catalogo de materias.
    }
};
