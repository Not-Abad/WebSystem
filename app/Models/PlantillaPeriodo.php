<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantillaPeriodo extends Model
{
    protected $table = 'plantillas_periodo';
    protected $primaryKey = 'id_plantilla_periodo';

    protected $fillable = [
        'nombre',
        'id_periodo',
        'payload_json',
        'creado_por',
    ];

    protected $casts = [
        'payload_json' => 'array',
    ];

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'id_periodo', 'id_periodo');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function semestres(): array
    {
        $payload = $this->payload_json;
        $semestres = is_array($payload['semestres'] ?? null) ? $payload['semestres'] : [];

        return array_values(array_filter($semestres, 'is_array'));
    }
}
