<?php

namespace App\Services\Auditoria;

use App\Models\Auditoria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaAuditoriaService
{
    public function listar(array $filtros): LengthAwarePaginator
    {
        $consulta = Auditoria::query()->with('usuario:id,name')
            ->whereNotIn('tipo_operacion', Auditor::OPERACIONES_RETIRADAS);

        $this->filtrar($consulta, $filtros);

        return $consulta
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id')
            ->paginate($filtros['per_page'] ?? 25)
            ->appends(request()->query());
    }

    /** @return array{usuarios: list<array{id:int,nombre:string}>, entidades: list<string>, tipos_operacion: list<string>, resultados: list<string>} */
    public function filtros(): array
    {
        return [
            'usuarios' => User::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name])
                ->values()
                ->all(),

            'entidades' => Auditoria::query()
                // Solo los últimos meses: un DISTINCT sobre toda la tabla recorrería todas las particiones.
                ->where('fecha_hora', '>=', CarbonImmutable::now()->subMonths(3)->startOfMonth())
                ->whereNotIn('tipo_operacion', Auditor::OPERACIONES_RETIRADAS)
                ->distinct()
                ->orderBy('entidad')
                ->pluck('entidad')
                ->values()
                ->all(),

            'tipos_operacion' => [
                Auditor::CREAR,
                Auditor::ACTUALIZAR,
                Auditor::ELIMINAR,
                Auditor::EJECUTAR,
                Auditor::VALIDAR,
                Auditor::OBSERVAR,
            ],

            'resultados' => [
                Auditor::EXITOSA,
                Auditor::FALLIDA,
            ],
        ];
    }

    private function filtrar(Builder $consulta, array $filtros): void
    {
        // Rangos sobre fecha_hora: Postgres descarta las particiones fuera del período.
        if (! empty($filtros['desde'])) {
            $consulta->where('fecha_hora', '>=', CarbonImmutable::parse($filtros['desde'])->startOfDay());
        }

        if (! empty($filtros['hasta'])) {
            $consulta->where('fecha_hora', '<', CarbonImmutable::parse($filtros['hasta'])->addDay()->startOfDay());
        }

        if (! empty($filtros['user_id'])) {
            $consulta->where('user_id', $filtros['user_id']);
        }

        if (! empty($filtros['entidad'])) {
            $consulta->where('entidad', $filtros['entidad']);
        }

        if (! empty($filtros['tipo_operacion'])) {
            $consulta->where('tipo_operacion', $filtros['tipo_operacion']);
        }

        if (! empty($filtros['resultado'])) {
            $consulta->where('resultado', $filtros['resultado']);
        }

        if (! empty($filtros['q'])) {
            $patron = '%'.addcslashes($filtros['q'], '%_\\').'%';
            $consulta->where(fn (Builder $q) => $q
                ->where('accion', 'ilike', $patron)
                ->orWhere('entidad', 'ilike', $patron)
                ->orWhereRaw('entidad_id::text ilike ?', [$patron])
                ->orWhereIn('user_id', User::query()->select('id')
                    ->where(fn (Builder $u) => $u->where('name', 'ilike', $patron)->orWhere('email', 'ilike', $patron))));
        }
    }
}
