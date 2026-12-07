<?php

namespace App\Support;

/**
 * Estructura común de los horarios mostrados en los portales docente y de alumnos.
 */
class HorariosPortal
{
    /** @var array<int, string> */
    public const DIAS = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes'];

    /** @var array<int, array{inicio: string, fin: string, tipo: string, etiqueta?: string}> */
    public const BLOQUES = [
        ['inicio' => '15:00:00', 'fin' => '15:50:00', 'tipo' => 'clase'],
        ['inicio' => '15:50:00', 'fin' => '16:40:00', 'tipo' => 'clase'],
        ['inicio' => '16:40:00', 'fin' => '17:30:00', 'tipo' => 'clase'],
        ['inicio' => '17:30:00', 'fin' => '17:50:00', 'tipo' => 'receso', 'etiqueta' => 'Receso 20 minutos'],
        ['inicio' => '17:50:00', 'fin' => '18:40:00', 'tipo' => 'clase'],
        ['inicio' => '18:40:00', 'fin' => '19:30:00', 'tipo' => 'clase'],
        ['inicio' => '19:30:00', 'fin' => '19:40:00', 'tipo' => 'receso', 'etiqueta' => 'Receso 10 minutos'],
        ['inicio' => '19:40:00', 'fin' => '20:30:00', 'tipo' => 'clase'],
        ['inicio' => '20:30:00', 'fin' => '21:20:00', 'tipo' => 'clase'],
    ];

    public static function claveCelda(string $dia, string $inicio, string $fin): string
    {
        return $dia.'|'.$inicio.'|'.$fin;
    }

    /**
     * Bloques que representan clase (sin contar los recesos).
     *
     * @return array<int, array{inicio: string, fin: string, tipo: string}>
     */
    public static function bloquesClase(): array
    {
        return array_values(array_filter(
            self::BLOQUES,
            fn (array $bloque) => $bloque['tipo'] === 'clase'
        ));
    }

    /**
     * Total de bloques de clase posibles en la semana (5 d&iacute;as x 7 bloques = 35).
     */
    public static function horasMaximas(): int
    {
        return count(self::DIAS) * count(self::bloquesClase());
    }

    /**
     * Claves v&aacute;lidas para el horario de trabajo de un docente.
     *
     * @return array<int, string>
     */
    public static function clavesClase(): array
    {
        $claves = [];

        foreach (self::DIAS as $dia) {
            foreach (self::bloquesClase() as $bloque) {
                $claves[] = self::claveCelda($dia, $bloque['inicio'], $bloque['fin']);
            }
        }

        return $claves;
    }

    /**
     * Convierte las claves recibidas del formulario en filas listas para guardar.
     * Ignora claves inv&aacute;lidas o repetidas.
     *
     * @param  array<int, mixed>  $claves
     * @return array<int, array{dia_semana: string, hora_inicio: string, hora_fin: string}>
     */
    public static function normalizarBloques(array $claves): array
    {
        $validas = array_flip(self::clavesClase());
        $bloques = [];

        foreach ($claves as $clave) {
            $clave = (string) $clave;

            if (! isset($validas[$clave]) || isset($bloques[$clave])) {
                continue;
            }

            [$dia, $inicio, $fin] = explode('|', $clave);

            $bloques[$clave] = [
                'dia_semana' => $dia,
                'hora_inicio' => $inicio,
                'hora_fin' => $fin,
            ];
        }

        return array_values($bloques);
    }
}
