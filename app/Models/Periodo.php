<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Periodo académico habilitable desde el módulo de grupos.
 *
 * Existen dos periodos (Agosto-Enero y Febrero-Julio) y solo uno puede estar
 * habilitado. El periodo determina qué semestres se pueden inspeccionar.
 */
class Periodo extends Model
{
    protected $table = 'periodos_academicos';
    protected $primaryKey = 'id_periodo';

    protected $fillable = [
        'clave',
        'nombre',
        'temporada',
        'fecha_inicio',
        'fecha_fin',
        'habilitado',
    ];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'habilitado' => 'boolean',
    ];

    /**
     * Números de semestre que pertenecen al periodo.
     *
     * @return array<int, int>
     */
    public function numerosSemestre(): array
    {
        return $this->temporada === 'FEB_JUL' ? [2, 4, 6] : [1, 3, 5];
    }

    /**
     * Semestres del periodo, ordenados.
     *
     * @return Collection<int, Semestre>
     */
    public function semestres(): Collection
    {
        return Semestre::whereIn('numero_semestre', $this->numerosSemestre())
            ->orderBy('numero_semestre')
            ->get();
    }

    public function contieneSemestre(Semestre|int $semestre): bool
    {
        $numero = $semestre instanceof Semestre
            ? (int) $semestre->numero_semestre
            : (int) Semestre::whereKey($semestre)->value('numero_semestre');

        return in_array($numero, $this->numerosSemestre(), true);
    }

    /**
     * Diferencia en días entre hoy y la fecha de inicio.
     *
     * Positivo si el periodo aún no comienza; negativo si ya comenzó.
     */
    public function diferenciaDiasInicio(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->fecha_inicio->copy()->startOfDay(), false);
    }

    public function inicioLejano(int $dias = 30): bool
    {
        return abs($this->diferenciaDiasInicio()) >= $dias;
    }

    public function avisoFechaInicio(): ?string
    {
        if (! $this->inicioLejano()) {
            return null;
        }

        $dias = abs($this->diferenciaDiasInicio());
        $cuando = $this->diferenciaDiasInicio() > 0
            ? 'comenzará en '.$dias.' día(s)'
            : 'comenzó hace '.$dias.' día(s)';

        return 'La fecha de inicio está lejos de hoy: el periodo '.$cuando
            .' ('.$this->fecha_inicio->format('d/m/Y').'). Al habilitarlo se deshabilitará el otro periodo.';
    }

        public function etiquetaTemporada(): string
    {
        return $this->temporada === 'FEB_JUL'
            ? 'Febrero-Julio (2.º, 4.º y 6.º)'
            : 'Agosto-Enero (1.º, 3.º y 5.º)';
    }

    /**
     * Rango de fechas permitido para el periodo en el año actual.
     *
     * @return array{inicio_min:string,inicio_max:string,fin_min:string,fin_max:string,mes_inicio:int,mes_fin:int,anio_inicio:int,anio_fin:int}
     */
    public function rangoFechasPermitido(?int $anio = null): array
    {
        $anio = $anio ?? (int) now()->format('Y');

        if ($this->temporada === 'FEB_JUL') {
            $inicioMin = sprintf('%04d-02-01', $anio);
            $inicioMax = sprintf('%04d-02-%02d', $anio, cal_days_in_month(CAL_GREGORIAN, 2, $anio));
            $finMin = sprintf('%04d-07-01', $anio);
            $finMax = sprintf('%04d-07-31', $anio);

            return [
                'inicio_min' => $inicioMin,
                'inicio_max' => $inicioMax,
                'fin_min' => $finMin,
                'fin_max' => $finMax,
                'mes_inicio' => 2,
                'mes_fin' => 7,
                'anio_inicio' => $anio,
                'anio_fin' => $anio,
            ];
        }

        $anioFin = $anio + 1;
        $inicioMin = sprintf('%04d-08-01', $anio);
        $inicioMax = sprintf('%04d-08-31', $anio);
        $finMin = sprintf('%04d-01-01', $anioFin);
        $finMax = sprintf('%04d-01-31', $anioFin);

        return [
            'inicio_min' => $inicioMin,
            'inicio_max' => $inicioMax,
            'fin_min' => $finMin,
            'fin_max' => $finMax,
            'mes_inicio' => 8,
            'mes_fin' => 1,
            'anio_inicio' => $anio,
            'anio_fin' => $anioFin,
        ];
    }
}
