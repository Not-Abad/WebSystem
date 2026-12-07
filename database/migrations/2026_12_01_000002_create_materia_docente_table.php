<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relación materia-docente: define qué docentes están calificados/asignados
     * para impartir cada materia del catálogo.
     */
    public function up(): void
    {
        Schema::create('materia_docente', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->unsignedBigInteger('id_materia');
            $table->unsignedBigInteger('id_docente');

            $table->primary(['id_materia', 'id_docente'], 'pk_materia_docente');
            $table->index('id_docente', 'idx_materia_docente_docente');

            $table->foreign('id_materia', 'fk_materia_docente_materia')
                ->references('id_materia')->on('materias')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('id_docente', 'fk_materia_docente_docente')
                ->references('id_docente')->on('docentes')
                ->onUpdate('cascade')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materia_docente');
    }
};
