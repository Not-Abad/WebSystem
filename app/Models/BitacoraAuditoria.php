<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bitácora de auditoría de acciones sobre el sistema.
 *
 * Es un registro de solo alta: guarda quién hizo qué, sobre qué tabla y
 * registro, además de la IP de origen.
 */
class BitacoraAuditoria extends Model
{
    protected $table = 'bitacora_auditoria';
    protected $primaryKey = 'id_bitacora';

    // Solo se registra la fecha de creación; la bitácora no se actualiza.
    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'id_usuario',
        'tabla_afectada',
        'id_registro_afectado',
        'accion',
        'descripcion',
        'ip_origen',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /** Usuario que ejecutó la acción auditada. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }
}
