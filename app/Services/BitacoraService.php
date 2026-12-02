<?php

namespace App\Services;

use App\Models\BitacoraAuditoria;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Servicio de bitácora de auditoría.
 *
 * Centraliza el registro de operaciones críticas (altas, bajas, ediciones,
 * suspensiones, exportaciones) en la tabla inalterable bitacora_auditoria,
 * guardando usuario responsable, tabla afectada, registro, acción, descripción
 * e IP de origen.
 */
class BitacoraService
{
    /**
     * Registra una operación crítica en la bitácora inalterable.
     *
     * @param  string  $tabla  Tabla o módulo afectado (ej. "alumnos").
     * @param  string  $accion  Acción realizada (ALTA, BAJA, EDICION, etc.).
     * @param  string  $descripcion  Detalle legible del evento.
     * @param  int|null  $idRegistro  Llave del registro afectado, si aplica.
     * @param  User|null  $usuario  Usuario responsable; por defecto el autenticado.
     * @return BitacoraAuditoria  Registro creado.
     */
    public static function registrar(
        string $tabla,
        string $accion,
        string $descripcion,
        ?int $idRegistro = null,
        ?User $usuario = null
    ): BitacoraAuditoria {
        // Si no se indica usuario, se toma el de la sesión actual.
        $usuario ??= Auth::user();

        return BitacoraAuditoria::create([
            'id_usuario' => $usuario?->id_usuario ?? 1,
            'tabla_afectada' => $tabla,
            'id_registro_afectado' => $idRegistro,
            'accion' => $accion,
            'descripcion' => $descripcion,
            'ip_origen' => Request::ip(),
        ]);
    }
}
