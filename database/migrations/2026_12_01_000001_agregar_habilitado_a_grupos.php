<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marca si el grupo está habilitado para la temporada/ciclo activo.
     * Los grupos existentes se consideran habilitados para no romper operación actual.
     */
    public function up(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            $table->boolean('habilitado')->default(true)->after('fecha_conclusion');
        });

        DB::table('grupos')->update(['habilitado' => true]);
    }

    public function down(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            $table->dropColumn('habilitado');
        });
    }
};
