<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reporte extends Model
{
    public const TIPO_CARTERA = 'cartera';

    public const TIPO_GESTIONES = 'gestiones';

    public const TIPO_SEGUIMIENTO = 'seguimiento';

    public const PENDIENTE = 'pendiente';

    public const PROCESANDO = 'procesando';

    public const COMPLETADO = 'completado';

    public const FALLIDO = 'fallido';

    public const EXPIRADO = 'expirado';

    protected $table = 'reportes';

    protected $fillable = [
        'usuario_id',
        'tipo',
        'parametros',
        'estado',
        'nombre_archivo',
        'ruta_archivo',
        'cantidad_registros',
        'iniciado_en',
        'finalizado_en',
        'expira_en',
        'error',
    ];

    protected $hidden = [
        'ruta_archivo',
    ];

    protected function casts(): array
    {
        return [
            'parametros' => 'array',
            'cantidad_registros' => 'integer',
            'iniciado_en' => 'datetime',
            'finalizado_en' => 'datetime',
            'expira_en' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function completado(): bool
    {
        return $this->estado === self::COMPLETADO;
    }

    public function enCurso(): bool
    {
        return in_array($this->estado, [
            self::PENDIENTE,
            self::PROCESANDO,
        ], true);
    }

    public function disponible(): bool
    {
        return $this->completado()
            && $this->ruta_archivo !== null
            && $this->expira_en !== null
            && $this->expira_en->isFuture();
    }

    public static function permisoLectura(string $tipo): string
    {
        return match ($tipo) {
            self::TIPO_CARTERA,
            self::TIPO_GESTIONES => 'ver_cartera',
            self::TIPO_SEGUIMIENTO => 'ver_seguimiento',
            default => throw new \InvalidArgumentException(
                'Tipo de reporte no válido.'
            ),
        };
    }
    public static function puedeExportar(
    User $usuario,
    string $tipo
): bool {
    if (
        $usuario->estado !== 'activo'
        || $usuario->debe_cambiar_password
    ) {
        return false;
    }

    if (! $usuario->tienePermiso(
        self::permisoLectura($tipo)
    )) {
        return false;
    }

    return $tipo === self::TIPO_CARTERA
        || $usuario->tienePermiso('exportar');
}
}