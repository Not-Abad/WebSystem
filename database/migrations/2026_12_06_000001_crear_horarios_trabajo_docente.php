<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DIAS = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes'];

    /** @var array<int, array{inicio: string, fin: string}> */
    private const BLOQUES_CLASE = [
        ['inicio' => '15:00:00', 'fin' => '15:50:00'],
        ['inicio' => '15:50:00', 'fin' => '16:40:00'],
        ['inicio' => '16:40:00', 'fin' => '17:30:00'],
        ['inicio' => '17:50:00', 'fin' => '18:40:00'],
        ['inicio' => '18:40:00', 'fin' => '19:30:00'],
        ['inicio' => '19:40:00', 'fin' => '20:30:00'],
        ['inicio' => '20:30:00', 'fin' => '21:20:00'],
    ];

    /**
     * Horario de trabajo semanal del docente.
     *
     * Sustituye la captura de un n&uacute;mero de horas por la selecci&oacute;n de los
     * bloques concretos en los que puede impartir clase. La cuadr&iacute;cula usa
     * los mismos d&iacute;as y bloques que el horario de los alumnos.
     */
    public function up(): void
    {
        Schema::create('horarios_trabajo_docente', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id_horario_trabajo');
            $table->unsignedBigInteger('id_docente');
            $table->string('dia_semana', 10);
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->timestamps();

            $table->unique(
                ['id_docente', 'dia_semana', 'hora_inicio'],
                'uk_horario_trabajo_docente_bloque'
            );
            $table->foreign('id_docente', 'fk_horario_trabajo_docente')
                ->references('id_docente')->on('docentes')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        $this->migrarDocentesExistentes();
    }

    public function down(): void
    {
        Schema::dropIfExists('horarios_trabajo_docente');
    }

    /**
     * Convierte el tope de horas de los docentes existentes en un horario real.
     *
     * Primero conserva los bloques en los que ya tienen clases asignadas y
     * despu&eacute;s completa el resto hasta llegar a su tope semanal.
     */
    private function migrarDocentesExistentes(): void
    {
        $todos = [];

        foreach (self::DIAS as $dia) {
            foreach (self::BLOQUES_CLASE as $bloque) {
                $todos[] = [
                    'dia_semana' => $dia,
                    'hora_inicio' => $bloque['inicio'],
                    'hora_fin' => $bloque['fin'],
                ];
            }
        }

        $docentes = DB::table('docentes')
            ->select('id_docente', 'horas_semanales')
            ->orderBy('id_docente')
            ->get();

        foreach ($docentes as $docente) {
            $seleccionados = $this->bloquesConClase((int) $docente->id_docente);
            $limite = max(0, min(count($todos), (int) ($docente->horas_semanales ?? 0)));
            $objetivo = max($limite, count($seleccionados));

            foreach ($todos as $bloque) {
                if (count($seleccionados) >= $objetivo) {
                    break;
                }

                $clave = $this->clave($bloque);
                if (! isset($seleccionados[$clave])) {
                    $seleccionados[$clave] = $bloque;
                }
            }

            $ahora = now();
            $filas = [];

            foreach ($seleccionados as $bloque) {
                $filas[] = [
                    'id_docente' => $docente->id_docente,
                    'dia_semana' => $bloque['dia_semana'],
                    'hora_inicio' => $bloque['hora_inicio'],
                    'hora_fin' => $bloque['hora_fin'],
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }

            if ($filas !== []) {
                DB::table('horarios_trabajo_docente')->insert($filas);
            }
        }
    }

    /**
     * Bloques en los que el docente ya tiene clases activas.
     *
     * @return array<string, array{dia_semana: string, hora_inicio: string, hora_fin: string}>
     */
    private function bloquesConClase(int $idDocente): array
    {
        if (! Schema::hasTable('horarios') || ! Schema::hasTable('clases')) {
            return [];
        }

        $bloques = [];

        $asignados = DB::table('horarios')
            ->join('clases', 'clases.id_clase', '=', 'horarios.id_clase')
            ->where('clases.id_docente', $idDocente)
            ->where('clases.is_active', true)
            ->select('horarios.dia_semana', 'horarios.hora_inicio', 'horarios.hora_fin')
            ->get();

        foreach ($asignados as $asignado) {
            $inicio = $this->normalizarHora($asignado->hora_inicio);
            $fin = $this->normalizarHora($asignado->hora_fin);

            foreach (self::BLOQUES_CLASE as $bloque) {
                if ($bloque['inicio'] !== $inicio || $bloque['fin'] !== $fin) {
                    continue;
                }

                $bloque = [
                    'dia_semana' => $asignado->dia_semana,
                    'hora_inicio' => $bloque['inicio'],
                    'hora_fin' => $bloque['fin'],
                ];

                $bloques[$this->clave($bloque)] = $bloque;
                break;
            }
        }

        return $bloques;
    }

    private function normalizarHora(mixed $hora): string
    {
        return substr((string) $hora, 0, 5).':00';
    }

    /**
     * @param  array{dia_semana: string, hora_inicio: string, hora_fin: string}  $bloque
     */
    private function clave(array $bloque): string
    {
        return $bloque['dia_semana'].'|'.$bloque['hora_inicio'].'|'.$bloque['hora_fin'];
    }
};
