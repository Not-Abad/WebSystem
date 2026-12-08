<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plantillas_periodo', function (Blueprint $table) {
            $table->id('id_plantilla_periodo');
            $table->string('nombre', 120);
            $table->unsignedBigInteger('id_periodo')->nullable();
            $table->longText('payload_json');
            $table->unsignedBigInteger('creado_por')->nullable();
            $table->timestamps();

            $table->index('id_periodo', 'idx_plantilla_periodo_periodo');
            $table->foreign('id_periodo', 'fk_plantilla_periodo_periodo')
                ->references('id_periodo')->on('periodos_academicos')
                ->onUpdate('cascade')->onDelete('set null');
            $table->foreign('creado_por', 'fk_plantilla_periodo_usuario')
                ->references('id_usuario')->on('usuarios')
                ->onUpdate('cascade')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_periodo');
    }
};
