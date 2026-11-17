<?php

namespace App\Services\Gestiones;

use App\Models\Accion;
use App\Models\Canal;
use App\Models\TipoAccion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class HistorialGestionesService
{
    private const RELACIONES = ['tipoAccion:id,nombre', 'canal:id,nombre', 'usuario:id,name', 'deuda.padron.contribuyente'];

    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Accion::query()->with(self::RELACIONES)->withCount('revisiones');
        $this->filtrar($query, $filtros);
        $direccion = $filtros['direccion'] ?? 'desc';

        return $query->orderBy('fecha_hora', $direccion)->orderBy('id', $direccion)
            ->paginate($filtros['per_page'] ?? 25)
            ->appends(request()->query());
    }

    public function detalle(Accion $accion): Accion
    {
        return $accion->load([
            ...self::RELACIONES,
            'contacto:id,tipo,valor',
            'revisiones' => fn ($q) => $q->orderBy('fecha_hora'),
            'revisiones.usuario:id,name',
        ]);
    }

    /** @return array{usuarios: list<array{id:int,nombre:string}>, tipos_accion: list<array{id:int,nombre:string}>, canales: list<array{id:int,nombre:string}>, estados: list<string>} */
    public function filtros(): array
    {
        return [
            'usuarios' => User::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name])
                ->values()
                ->all(),
            'tipos_accion' => TipoAccion::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn ($t) => ['id' => $t->id, 'nombre' => $t->nombre])
                ->values()
                ->all(),
            'canales' => Canal::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre])
                ->values()
                ->all(),
            'estados' => Accion::query()->distinct()->orderBy('estado')->pluck('estado')->values()->all(),
        ];
    }

    private function filtrar(Builder $query, array $filtros): void
    {
        if (! empty($filtros['q'])) {
            $patron = '%'.addcslashes($filtros['q'], '%_\\').'%';
            $query->whereHas('deuda.padron', function (Builder $p) use ($patron) {
                $p->where('cm', 'ILIKE', $patron)
                    ->orWhere('numero_padron', 'ILIKE', $patron)
                    ->orWhereHas('contribuyente', function (Builder $c) use ($patron) {
                        $c->where('nombre', 'ILIKE', $patron)
                            ->orWhere('documento', 'ILIKE', $patron)
                            ->orWhere('codigo_contribuyente', 'ILIKE', $patron);
                    });
            });
        }

        // Rangos y no whereDate: así se usa el índice de fecha_hora.
        if (! empty($filtros['desde'])) {
            $query->where('fecha_hora', '>=', CarbonImmutable::parse($filtros['desde'])->startOfDay());
        }

        if (! empty($filtros['hasta'])) {
            $query->where('fecha_hora', '<', CarbonImmutable::parse($filtros['hasta'])->addDay()->startOfDay());
        }

        if (! empty($filtros['user_id'])) {
            $query->where('user_id', $filtros['user_id']);
        }

        if (! empty($filtros['tipo_accion_id'])) {
            $query->where('tipo_accion_id', $filtros['tipo_accion_id']);
        }

        if (! empty($filtros['canal_id'])) {
            $query->where('canal_id', $filtros['canal_id']);
        }

        if (! empty($filtros['deuda_id'])) {
            $query->where('deuda_id', $filtros['deuda_id']);
        }

        if (! empty($filtros['contribuyente_id'])) {
            $query->whereHas('deuda.padron', fn (Builder $p) => $p->where('contribuyente_id', $filtros['contribuyente_id']));
        }

        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }
    }
}
