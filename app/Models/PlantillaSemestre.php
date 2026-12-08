<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantillaSemestre extends Model
{
    protected $table = 'plantillas_semestre';
    protected $primaryKey = 'id_plantilla_semestre';

    protected $fillable = [
        'nombre',
        'id_periodo',
        'id_semestre',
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

    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }
}
