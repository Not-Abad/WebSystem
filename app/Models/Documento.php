<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento institucional publicado por un administrador.
 *
 * Guarda el título, la categoría y la ruta del archivo para su descarga.
 */
class Documento extends Model
{
    protected $table = 'documentos';
    protected $primaryKey = 'id_documento';

    protected $fillable = [
        'id_administrador',
        'titulo',
        'categoria',
        'archivo_ruta',
        'fecha_subida',
        'is_active',
    ];

    protected $casts = [
        'fecha_subida' => 'datetime',
        'is_active' => 'boolean',
    ];

    /** Administrador que subió el documento. */
    public function administrador(): BelongsTo
    {
        return $this->belongsTo(Administrador::class, 'id_administrador', 'id_administrador');
    }
}
