<?php

namespace App\Services\Cartera;

use App\Models\Contribuyente;
use App\Models\Deuda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class CarteraService
{
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Deuda::query()
            ->with([
                'padron.contribuyente' => fn ($q) => $q->withCount([
                    'contactos as contactos_activos' => fn ($c) => $c->where('estado', 'activo'),
                    'convenios as convenios_vigentes' => fn ($c) => $c->where('estado', 'vigente'),
                ]),
                'tributo',
                'fuente',
                'rangoMora',
            ])
            ->withCount('facturas')
            ->withMax('acciones as ultima_gestion', 'fecha_hora');

        $this->filtrar($query, $filtros);

        $orden = $filtros['orden'] ?? 'mora';
        $direccion = $filtros['direccion'] ?? 'desc';
        $perPage = $filtros['per_page'] ?? 25;

        switch ($orden) {
            case 'importe':
                $query->orderBy('importe_vencido', $direccion);
                break;
            case 'contribuyente':
                $query->orderBy(
                    Contribuyente::query()
                        ->select('contribuyentes.nombre')
                        ->join('padrones', 'padrones.contribuyente_id', '=', 'contribuyentes.id')
                        ->whereColumn('padrones.id', 'deudas.padron_id')
                        ->limit(1),
                    $direccion
                );
                break;
            case 'mora':
            default:
                $query->orderBy('dias_mora', $direccion);
        }

        return $query->paginate($perPage)->appends(request()->query());
    }

    public function resumen(array $filtros): array
    {
        $base = $this->filtrar(Deuda::query(), $filtros);

        $totales = (clone $base)
            ->selectRaw('COUNT(DISTINCT padron_id) AS padrones, COALESCE(SUM(importe_vencido), 0) AS deuda_vencida')
            ->first();

        $facturas = (clone $base)
            ->join('facturas', 'facturas.deuda_id', '=', 'deudas.id')
            ->count('facturas.id');

        $segmentos = (clone $base)
            ->join('rangos_mora', 'deudas.rango_mora_id', '=', 'rangos_mora.id')
            ->selectRaw('deudas.rango_mora_id, rangos_mora.nombre, rangos_mora.nivel, COUNT(DISTINCT deudas.padron_id) AS padrones, COALESCE(SUM(deudas.importe_vencido), 0) AS deuda_vencida')
            ->groupBy('deudas.rango_mora_id', 'rangos_mora.nombre', 'rangos_mora.nivel')
            ->orderBy('rangos_mora.nivel')
            ->get()
            ->map(fn ($fila) => [
                'rango_mora_id' => (int) $fila->rango_mora_id,
                'nombre' => $fila->nombre,
                'nivel' => (int) $fila->nivel,
                'padrones' => (int) $fila->padrones,
                'deuda_vencida' => (float) $fila->deuda_vencida,
            ])
            ->all();

        return [
            'padrones' => (int) $totales->padrones,
            'deuda_vencida' => (float) $totales->deuda_vencida,
            'facturas' => $facturas,
            'segmentos' => $segmentos,
        ];
    }

   
    public function ficha(Deuda $deuda): Deuda
    {
        return $deuda->load([
            'padron.contribuyente.contactos',
            'padron.contribuyente.convenios',
            'tributo',
            'fuente',
            'claseDeudor',
            'rangoMora',
            'facturas',
            'acciones.tipoAccion',
            'acciones.canal',
            'acciones.usuario',
            'historialMora' => fn ($query) => $query
                ->with('rangoMora')
                ->orderByDesc('fecha_desde')
                ->orderByDesc('id'),
        ]);
    }


    private function filtrar(Builder $query, array $filtros): Builder
    {
        if (!empty($filtros['q'])) {
            $patron = '%'.$filtros['q'].'%';
            $query->where(function (Builder $q) use ($patron) {
                $q->whereHas('padron', fn (Builder $p) => $p->where('cm', 'ILIKE', $patron))
                    ->orWhereHas('padron.contribuyente', fn (Builder $c) => $c
                        ->where('codigo_contribuyente', 'ILIKE', $patron)
                        ->orWhere('nombre', 'ILIKE', $patron));
            });
        }

        if (!empty($filtros['tributo_id'])) {
            $query->where('tributo_id', $filtros['tributo_id']);
        }

        if (!empty($filtros['fuente_id'])) {
            $query->where('fuente_id', $filtros['fuente_id']);
        }

        if (!empty($filtros['rango_mora_id'])) {
            $query->where('rango_mora_id', $filtros['rango_mora_id']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['importe_min'])) {
            $query->where('importe_vencido', '>=', $filtros['importe_min']);
        }

        if (isset($filtros['con_contacto'])) {
            if ($filtros['con_contacto']) {
                $query->whereHas('padron.contribuyente.contactos', function ($q) {
                    $q->where('estado', 'activo');
                });
            } else {
                $query->whereDoesntHave('padron.contribuyente.contactos', function ($q) {
                    $q->where('estado', 'activo');
                });
            }
        }

        if (isset($filtros['con_convenio'])) {
            if ($filtros['con_convenio']) {
                $query->whereHas('padron.contribuyente.convenios', function ($q) {
                    $q->where('estado', 'vigente');
                });
            } else {
                $query->whereDoesntHave('padron.contribuyente.convenios', function ($q) {
                    $q->where('estado', 'vigente');
                });
            }
        }

        return $query;
    }
}
