<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Periodos institucionales del módulo de grupos.
     *
     * Solo uno puede estar habilitado a la vez; sus fechas se ajustan antes de
     * habilitarlo y los grupos heredan la fecha de fin como vencimiento.
     */
    public function up(): void
    {
        Schema::create('periodos_academicos', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id_periodo');
            $table->string('clave', 30)->unique('uk_periodos_clave');
            $table->string('nombre', 80);
            $table->string('temporada', 20);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->boolean('habilitado')->default(false);
            $table->timestamps();
        });

        $ahora = Carbon::now();
        $anio = (int) $ahora->format('Y');
        $mes = (int) $ahora->format('n');
        $inicioAgosto = $mes >= 8 ? $anio : $anio - 1;
        $inicioFebrero = $inicioAgosto + 1;

        DB::table('periodos_academicos')->insert([
            [
                'id_periodo' => 1,
                'clave' => 'AGO-ENE-'.$inicioAgosto,
                'nombre' => 'Agosto-Enero '.$inicioAgosto.'-'.$inicioFebrero,
                'temporada' => 'AGO_ENE',
                'fecha_inicio' => $inicioAgosto.'-08-17',
                'fecha_fin' => $inicioAgosto.'-12-18',
                'habilitado' => false,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
            [
                'id_periodo' => 2,
                'clave' => 'FEB-JUL-'.$inicioFebrero,
                'nombre' => 'Febrero-Julio '.$inicioFebrero,
                'temporada' => 'FEB_JUL',
                'fecha_inicio' => $inicioFebrero.'-02-01',
                'fecha_fin' => $inicioFebrero.'-06-30',
                'habilitado' => false,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('periodos_academicos');
    }
};
