<?php

namespace App\Services\Mora;

use App\Models\ClaseDeudor;
use App\Models\ConfiguracionMora;
use App\Services\Auditoria\Auditor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClasificacionMoraService
{
    private const CAMPOS = ['nombre', 'descripcion', 'pad_tipo', 'modo_codigos', 'codigos', 'estado'];

    public function __construct(private readonly Auditor $auditor) {}

    public function guardar(?ClaseDeudor $clase, array $datos): ClaseDeudor
    {
        try {
            return DB::transaction(function () use ($clase, $datos) {
                $nueva = $clase === null;
                if ($nueva) {
                    $clase = new ClaseDeudor;
                    $antes = null;
                } else {
                    $clase = ClaseDeudor::whereKey($clase->id)->lockForUpdate()->firstOrFail();
                    $this->verificarVersion((int) $clase->version, (int) $datos['version']);
                    $antes = $this->describir($clase);
                }
                $clase->fill(Arr::only($datos, self::CAMPOS));
                $clase->save();
                if (array_key_exists('configuracion', $datos)) {
                    if ($datos['configuracion'] === null) {
                        // No permitir un respaldo inexistente.
                        $this->general();
                        $clase->configuracionMora()->delete();
                    } else {
                        $clase->configuracionMora()->updateOrCreate([], $datos['configuracion']);
                    }
                }
                $despues = $this->describir($clase);
                if ($nueva || $antes !== $despues) {
                    if (! $nueva) {
                        $clase->increment('version');
                    }
                    $this->auditor->registrar(
                        $nueva ? Auditor::CREAR : Auditor::ACTUALIZAR,
                        'clasificacion_mora', $clase->id, $antes, $despues,
                        accion: 'CONFIGURAR_CLASIFICACION_MORA',
                    );
                }

                return $clase->refresh()->load('configuracionMora');
            });
        } catch (QueryException $e) {
            // La restricción también protege solicitudes concurrentes.
            if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'clases_regla_unica')) {
                throw ValidationException::withMessages(['codigos' => 'Ya existe una clasificación con el mismo PADTIPO y regla de códigos.']);
            }
            throw $e;
        }
    }

    public function general(): ConfiguracionMora
    {
        $perfil = ConfiguracionMora::whereNull('clase_deudor_id')->first();
        abort_unless($perfil, 409, 'Falta la configuración general de mora. Ejecutá la carga inicial.');

        return $perfil;
    }

    public function actualizarGeneral(array $datos): ConfiguracionMora
    {
        return DB::transaction(function () use ($datos) {
            $perfil = ConfiguracionMora::whereKey($this->general()->id)->lockForUpdate()->firstOrFail();
            $this->verificarVersion((int) $perfil->version, (int) $datos['version']);
            $antes = $perfil->only(['temprana_hasta', 'inicial_hasta']);
            $perfil->fill(Arr::only($datos, ['temprana_hasta', 'inicial_hasta']));
            if ($perfil->isDirty()) {
                $perfil->version++;
                $perfil->save();
                $this->auditor->registrar(Auditor::ACTUALIZAR, 'configuracion_mora', $perfil->id,
                    $antes, $perfil->only(['temprana_hasta', 'inicial_hasta']), accion: 'CONFIGURAR_MORA_GENERAL');
            }

            return $perfil;
        });
    }

    private function verificarVersion(int $actual, int $recibida): void
    {
        abort_if($actual !== $recibida, 409, 'La configuración cambió desde que la abriste. Actualizá los datos antes de guardar.');
    }

    private function describir(ClaseDeudor $clase): array
    {
        $clase->load('configuracionMora');

        return [...$clase->only(self::CAMPOS),
            'configuracion' => $clase->configuracionMora?->only(['temprana_hasta', 'inicial_hasta']),
        ];
    }
}
