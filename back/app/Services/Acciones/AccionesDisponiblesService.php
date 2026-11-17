<?php

namespace App\Services\Acciones;

use App\Models\ConfiguracionAccionMora;
use App\Models\Deuda;
use App\Services\Cartera\MoraActual;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccionesDisponiblesService
{
    public function para(Deuda $deuda): array
    {
        $mora = app(MoraActual::class);
        $deuda = $mora->proyectar(Deuda::query())->with(['rangoMora', 'padron'])->findOrFail($deuda->id);
        $presentacion = $mora->presentar($deuda, $deuda->padron->pad_tipo);
        $niveles = array_column($presentacion['segmentos_mora'], 'nivel');
        if ($niveles === []) {
            return [
                ...$presentacion,
                'deuda_id' => $deuda->id,
                'segmento' => null,
                'acciones' => [],
                'message' => 'La deuda todavía no tiene un segmento de mora asignado.',
            ];
        }

        $rango = $deuda->rangoMora;

        $acciones = $this->configuradas($niveles)
            ->map(fn ($c) => [
                'tipo_accion_id' => $c->tipoAccion->id,
                'nombre' => $c->tipoAccion->nombre,
                'descripcion' => $c->tipoAccion->descripcion,
                'canal' => $c->canal ? ['id' => $c->canal->id, 'nombre' => $c->canal->nombre] : null,
                'segmento' => ['nivel' => $c->rangoMora->nivel, 'nombre' => MoraActual::nombreSegmento($c->rangoMora->nivel)],
                'clasificaciones' => array_values(array_map(
                    fn ($clase) => ['id' => $clase['id'], 'nombre' => $clase['nombre']],
                    array_filter($presentacion['clasificaciones_deudor'], fn ($clase) => ($clase['segmento']['nivel'] ?? null) === $c->rangoMora->nivel)
                )),
            ])
            ->values()
            ->all();

        return [
            ...$presentacion,
            'deuda_id' => $deuda->id,
            'segmento' => $rango ? [
                'id' => $rango->id,
                'nombre' => $rango->nombre,
                'nivel' => $rango->nivel,
            ] : null,
            'acciones' => $acciones,
            'message' => null,
        ];
    }

    /** Configuraciones vigentes y habilitadas para los segmentos dados, ordenadas por nombre de acción. */
    public function configuradas(array $niveles): Collection
    {
        $hoy = now('America/Montevideo')->toDateString();

        return ConfiguracionAccionMora::query()
            ->with(['tipoAccion', 'canal', 'rangoMora'])
            ->whereIn('rango_mora_id', DB::query()->fromRaw('generate_series(1, 3) AS niveles(nivel)')
                ->selectRaw(app(MoraActual::class)->idRangoSql('niveles.nivel'))->whereIn('niveles.nivel', $niveles))
            ->where('habilitado', true)
            ->where(fn ($q) => $q->whereNull('fecha_desde')->orWhereDate('fecha_desde', '<=', $hoy))
            ->where(fn ($q) => $q->whereNull('fecha_hasta')->orWhereDate('fecha_hasta', '>=', $hoy))
            ->whereHas('tipoAccion', fn ($q) => $q->where('estado', 'activo'))
            ->where(fn ($q) => $q->whereNull('canal_id')->orWhereHas('canal', fn ($c) => $c->where('activo', true)))
            ->get()
            ->sortBy(fn ($c) => $c->tipoAccion->nombre)
            ->values();
    }
}
