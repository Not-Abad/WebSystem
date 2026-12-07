<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plantillas de horario precargables por plan/semestre/área.
     * Permite habilitar un grupo aplicando automáticamente una distribución.
     */
    public function up(): void
    {
        Schema::create('plantillas_horario', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id_plantilla_horario');
            $table->string('nombre', 80);
            $table->unsignedBigInteger('id_plan');
            $table->unsignedBigInteger('id_semestre');
            $table->unsignedBigInteger('id_area_propedeutica')->nullable();
            $table->longText('celdas_json');
            $table->unsignedBigInteger('creado_por')->nullable();
            $table->timestamps();

            $table->index(['id_plan', 'id_semestre'], 'idx_plantilla_plan_semestre');
            $table->foreign('id_plan', 'fk_plantilla_plan')
                ->references('id_plan')->on('planes_estudio')
                ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('id_semestre', 'fk_plantilla_semestre')
                ->references('id_semestre')->on('semestres')
                ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('id_area_propedeutica', 'fk_plantilla_area')
                ->references('id_area_propedeutica')->on('areas_propedeuticas')
                ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('creado_por', 'fk_plantilla_usuario')
                ->references('id_usuario')->on('usuarios')
                ->onUpdate('cascade')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_horario');
    }
};
