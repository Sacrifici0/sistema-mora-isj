<?php

namespace App\Services\Acciones;

use App\Models\Canal;
use App\Models\ConfiguracionAccionMora;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class TipoAccionService
{
    public function listar(): Collection
    {
        return TipoAccion::query()
            ->with(['configuraciones.rangoMora', 'configuraciones.canal'])
            ->withCount('acciones')
            ->orderBy('estado')
            ->orderBy('nombre')
            ->get();
    }

    public function catalogos(): array
    {
        $segmentos = RangoMora::where('activo', true)
            ->orderBy('nivel')
            ->select(['id', 'nombre', 'nivel', 'dia_desde', 'dia_hasta'])
            ->get()
            ->map(fn ($rango) => [
                'id' => $rango->id,
                'nombre' => $rango->nombre,
                'nivel' => $rango->nivel,
                'dia_desde' => $rango->dia_desde,
                'dia_hasta' => $rango->dia_hasta,
            ])
            ->values()
            ->all();

        $canales = Canal::where('activo', true)
            ->orderBy('nombre')
            ->select(['id', 'nombre'])
            ->get()
            ->map(fn ($canal) => [
                'id' => $canal->id,
                'nombre' => $canal->nombre,
            ])
            ->values()
            ->all();

        return compact('segmentos', 'canales');
    }

    public function crear(array $datos): TipoAccion
    {
        $tipo = TipoAccion::create([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'estado' => $datos['estado'] ?? 'activo',
        ]);

        return $this->cargar($tipo);
    }

    public function actualizar(TipoAccion $tipo, array $datos): TipoAccion
    {
        $tipo->update(Arr::only($datos, ['nombre', 'descripcion', 'estado']));

        return $this->cargar($tipo);
    }

    public function darDeBaja(TipoAccion $tipo): void
    {
        // Baja logica: las acciones registradas siguen apuntando al tipo (GES-01)
        $tipo->update(['estado' => 'inactivo']);
    }

    public function sincronizarSegmentos(TipoAccion $tipo, array $configuraciones): TipoAccion
    {
        DB::transaction(function () use ($tipo, $configuraciones) {
            $existentes = $tipo->configuraciones()->get();
            $paresEntrantes = collect($configuraciones)->map(
                fn ($config) => $config['rango_mora_id'].'|'.($config['canal_id'] ?? '')
            );

            foreach ($existentes as $existente) {
                $par = $existente->rango_mora_id.'|'.($existente->canal_id ?? '');
                if (! $paresEntrantes->contains($par)) {
                    $existente->delete();
                }
            }

            foreach ($configuraciones as $config) {
                ConfiguracionAccionMora::updateOrCreate(
                    [
                        'tipo_accion_id' => $tipo->id,
                        'rango_mora_id' => $config['rango_mora_id'],
                        'canal_id' => $config['canal_id'] ?? null,
                    ],
                    ['habilitado' => true]
                );
            }
        });

        return $this->cargar($tipo);
    }

    private function cargar(TipoAccion $tipo): TipoAccion
    {
        return $tipo->load(['configuraciones.rangoMora', 'configuraciones.canal'])->loadCount('acciones');
    }
}
