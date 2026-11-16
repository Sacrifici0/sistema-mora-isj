<?php

namespace App\Services\Sincronizacion;

use App\Models\User;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProgramacionMensual
{
    public const ZONA = 'America/Montevideo';

    public function reemplazaDiaria(): bool
    {
        // Una desactivación desde el panel tampoco debe reactivar la programación anterior.
        return Schema::hasTable('programacion_mensual') || config('sincronizacion.mensual');
    }

    public function configuracion(): object
    {
        if (! Schema::hasTable('programacion_mensual')) {
            return (object) ['activa' => (bool) config('sincronizacion.mensual'), 'dia' => 1, 'hora' => '02:00'];
        }

        return DB::table('programacion_mensual')->where('id', 1)->firstOrFail();
    }

    public function fecha(object $configuracion, CarbonImmutable $mes): CarbonImmutable
    {
        [$hora, $minuto] = array_map('intval', explode(':', $configuracion->hora));
        $inicio = $mes->setTimezone(self::ZONA)->startOfMonth();

        return $inicio->setDay(min($configuracion->dia, $inicio->daysInMonth))->setTime($hora, $minuto);
    }

    public function comprobar(): ?array
    {
        return DB::transaction(function () {
            // Compartido con cambios de programación y altas manuales: leer y encolar es atómico.
            DB::select('SELECT pg_advisory_xact_lock(271026, 3)');
            $configuracion = $this->configuracion();
            $ahora = CarbonImmutable::now(self::ZONA);
            $programada = $this->fecha($configuracion, $ahora);
            if (! $configuracion->activa || $ahora->lessThan($programada)) {
                return null;
            }

            return app(EjecucionesSincronizacion::class)->iniciar(null, periodo: $ahora->format('Y-m'), programadaPara: $programada);
        });
    }

    public function autorizar(User $usuario): void
    {
        abort_unless($usuario->estado === 'activo' && ! $usuario->debe_cambiar_password
            && $usuario->roles()->where('nombre', 'ADMINISTRADOR')->exists(), 403, 'Solo los administradores pueden configurar la sincronización.');
    }

    public function guardar(User $usuario, array $datos): array
    {
        return DB::transaction(function () use ($usuario, $datos) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 3)');
            $actual = User::lockForUpdate()->findOrFail($usuario->id);
            $this->autorizar($actual);
            abort_unless($actual->version_sesion === $usuario->version_sesion, 403);
            $antes = $this->configuracion();
            abort_unless($antes->version === (int) $datos['version'], 409, 'La programación cambió desde que abriste el panel. Actualizá los datos antes de guardar.');
            $cambios = ['activa' => (bool) $datos['activa'], 'dia' => (int) $datos['dia'], 'hora' => $datos['hora']];
            if ((bool) $antes->activa !== $cambios['activa'] || $antes->dia !== $cambios['dia'] || $antes->hora !== $cambios['hora']) {
                DB::table('programacion_mensual')->where('id', 1)->update($cambios + [
                    'version' => $antes->version + 1, 'actualizada_por' => $usuario->id, 'actualizada_en' => now(),
                ]);
                app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'programacion_mensual', 1,
                    ['activa' => (bool) $antes->activa, 'dia' => $antes->dia, 'hora' => $antes->hora],
                    $cambios + ['zona_horaria' => self::ZONA], accion: 'configurar_sincronizacion', userId: $usuario->id);
            }

            return $this->estado();
        });
    }

    public function estado(): array
    {
        $configuracion = $this->configuracion();
        $ahora = CarbonImmutable::now(self::ZONA);
        $proxima = null;
        if ($configuracion->activa) {
            $mes = $ahora->startOfMonth();
            while (DB::table('ejecuciones_sincronizacion')->where('periodo', $mes->format('Y-m'))->whereNull('reintento_de_id')->exists()) {
                $mes = $mes->addMonth();
            }
            $proxima = $this->fecha($configuracion, $mes);
        }
        $ultima = DB::table('ejecuciones_sincronizacion')->whereNotNull('periodo')->orderByDesc('id')->value('id');

        return [
            'activa' => (bool) $configuracion->activa, 'dia' => $configuracion->dia, 'hora' => $configuracion->hora,
            'version' => $configuracion->version, 'zona_horaria' => self::ZONA,
            'proxima_ejecucion' => $proxima?->toIso8601String(), 'pendiente' => $proxima !== null && $proxima->lessThanOrEqualTo($ahora),
            'otra_ejecucion_activa' => DB::table('ejecuciones_sincronizacion')->whereIn('estado', EjecucionesSincronizacion::ACTIVOS)->exists(),
            'ultima_ejecucion' => $ultima ? app(EjecucionesSincronizacion::class)->obtener($ultima) : null,
            'actualizada_en' => $configuracion->actualizada_en,
            'actualizada_por' => $configuracion->actualizada_por ? User::find($configuracion->actualizada_por)?->name : null,
        ];
    }
}
