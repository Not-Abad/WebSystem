<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plantillas_horario', function (Blueprint $table) {
            $table->unsignedBigInteger('id_grupo')->nullable()->after('id_area_propedeutica');
            $table->index('id_grupo', 'idx_plantilla_grupo');
            $table->foreign('id_grupo', 'fk_plantilla_grupo')
                ->references('id_grupo')->on('grupos')
                ->onUpdate('cascade')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('plantillas_horario', function (Blueprint $table) {
            $table->dropForeign('fk_plantilla_grupo');
            $table->dropIndex('idx_plantilla_grupo');
            $table->dropColumn('id_grupo');
        });
    }
};
