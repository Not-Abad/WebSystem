<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plantillas_semestre', function (Blueprint $table) {
            $table->id('id_plantilla_semestre');
            $table->string('nombre', 120);
            $table->unsignedBigInteger('id_periodo')->nullable();
            $table->unsignedBigInteger('id_semestre');
            $table->longText('payload_json');
            $table->unsignedBigInteger('creado_por')->nullable();
            $table->timestamps();

            $table->index('id_semestre', 'idx_plantilla_semestre');
            $table->foreign('id_periodo', 'fk_plantilla_semestre_periodo')
                ->references('id_periodo')->on('periodos_academicos')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('id_semestre', 'fk_plantilla_semestre_semestre')
                ->references('id_semestre')->on('semestres')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('creado_por', 'fk_plantilla_semestre_usuario')
                ->references('id_usuario')->on('usuarios')
                ->onUpdate('cascade')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_semestre');
    }
};
