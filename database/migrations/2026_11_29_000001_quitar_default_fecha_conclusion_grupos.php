<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La fecha de vencimiento debe capturarse al crear o editar el grupo.
     * El valor precargado que tenia la columna solo servia para los grupos
     * existentes antes de la migracion original y ya no debe aplicarse.
     */
    public function up(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            $table->date('fecha_conclusion')->nullable(false)->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            $table->date('fecha_conclusion')->nullable(false)->default('2027-06-30')->change();
        });
    }
};
