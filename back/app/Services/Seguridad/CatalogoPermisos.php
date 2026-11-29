<?php

namespace App\Services\Seguridad;

final class CatalogoPermisos
{
    public const ADMINISTRADOR = 'ADMINISTRADOR';

    public const PROTEGIDOS = [
        'administrar_usuarios' => 'Administrar usuarios',
        'administrar_roles_permisos' => 'Administrar roles y permisos',
    ];

    public const EDITABLES = [
        'ver_cartera' => 'Ver cartera',
        'registrar_acciones' => 'Registrar y editar gestiones',
        'editar_contactos' => 'Editar contactos',
        'validar_acciones' => 'Validar y observar gestiones',
        'confirmar_pagos' => 'Consultar cobros de revisión, confirmar pagos y revertir confirmaciones',
        'configurar_rangos' => 'Configurar rangos de mora',
        'administrar_tipos_accion' => 'Administrar tipos de acción',
        'administrar_canales' => 'Administrar canales',
        'administrar_clasificaciones_mora' => 'Administrar clasificaciones y rangos de mora',
        'administrar_seguimiento_cobros' => 'Administrar período de seguimiento de cobros',
        'ver_auditoria' => 'Ver auditoría',
        'exportar' => 'Exportar datos',
        'ver_sincronizacion' => 'Ver estado de la sincronización',
        'sincronizar' => 'Ejecutar la sincronización con la API institucional',
        'ver_seguimiento' => 'Ver muestras y cortes de seguimiento',
        'gestionar_seguimiento' => 'Crear muestras y generar cortes de seguimiento',
    ];

    public static function todos(): array
    {
        return self::EDITABLES + self::PROTEGIDOS;
    }
}
