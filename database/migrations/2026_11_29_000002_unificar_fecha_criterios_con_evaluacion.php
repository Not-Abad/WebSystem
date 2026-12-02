<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * La fecha mostrada en cada criterio debe ser la fecha de la evaluación
     * final del parcial, no una fecha capturada por evidencia.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('
                UPDATE criterios_evaluacion
                SET fecha_entrega = (
                    SELECT COALESCE(e.fecha_examen, e.fecha_entrega_proyecto)
                    FROM evaluaciones e
                    WHERE e.id_evaluacion = criterios_evaluacion.id_evaluacion
                )
            ');

            return;
        }

        DB::statement('
            UPDATE criterios_evaluacion c
            JOIN evaluaciones e ON e.id_evaluacion = c.id_evaluacion
            SET c.fecha_entrega = COALESCE(e.fecha_examen, e.fecha_entrega_proyecto)
        ');
    }

    public function down(): void
    {
        // No hay forma de recuperar las fechas por evidencia que se eliminaron.
    }
};
