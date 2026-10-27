<?php

declare(strict_types=1);

namespace App\Services\Sincronizacion;

use App\Http\Resources\SincronizacionResource;
use App\Integrations\Institucional\EndpointsInstitucionales;
use App\Models\Sincronizacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaSincronizacionService
{
    private const RELACIONES = ['fuente:id,nombre', 'usuario:id,name'];

    public function listar(array $filtros): LengthAwarePaginator
    {
        $consulta = Sincronizacion::query()->with(self::RELACIONES);

        $this->filtrar($consulta, $filtros);

        return $consulta
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id')
            ->paginate($filtros['per_page'] ?? 25)
            ->appends(request()->query());
    }

    private function filtrar(Builder $consulta, array $filtros): void
    {
        if (! empty($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        if (! empty($filtros['tipo'])) {
            $consulta->where('tipo', $filtros['tipo']);
        }

        if (! empty($filtros['origen'])) {
            $consulta->whereHas('fuente', fn ($q) => $q->where('nombre', $filtros['origen']));
        }

        if (! empty($filtros['desde'])) {
            $consulta->where('fecha_inicio', '>=', CarbonImmutable::parse($filtros['desde'])->startOfDay());
        }

        if (! empty($filtros['hasta'])) {
            $consulta->where('fecha_inicio', '<', CarbonImmutable::parse($filtros['hasta'])->addDay()->startOfDay());
        }
    }

    public function errores(Sincronizacion $sincronizacion): LengthAwarePaginator
    {
        return $sincronizacion->errores()
            ->orderBy('id')
            ->paginate(50, ['id', 'tipo', 'clave', 'pagina', 'mensaje', 'created_at']);
    }

    public function estado(): array
    {
        $activa = Sincronizacion::where('tipo', Sincronizacion::COMPLETA)
            ->where('estado', Sincronizacion::EN_CURSO)
            ->whereNotNull('ejecucion_id')
            ->orderByDesc('fecha_inicio')
            ->first();

        $enCurso = null;

        if ($activa) {
            $filas = Sincronizacion::where('ejecucion_id', $activa->ejecucion_id)->with(self::RELACIONES)->orderBy('id')->get();
            $enCurso = [
                'ejecucion_id' => $activa->ejecucion_id,
                'fecha_inicio' => $filas->first()->fecha_inicio->toIso8601String(),
                'endpoints' => SincronizacionResource::collection($filas)->resolve(),
            ];
        }

        return [
            'en_curso' => $enCurso,
            'ultima_ejecucion' => $this->resumenEjecucion(
                $this->recientes()
                    ->where('estado', '!=', Sincronizacion::EN_CURSO)
                    ->where('tipo', Sincronizacion::COMPLETA)
                    ->value('ejecucion_id')
            ),
            'ultima_exitosa' => $this->recurso($this->recientes()->where('estado', Sincronizacion::OK)->first()),
            'automatica' => (bool) config('sincronizacion.automatica'),
            'proxima_programada' => $this->proximaProgramada(),
            'por_endpoint' => collect(EndpointsInstitucionales::CATALOGO)
                ->map(fn ($datos, $endpoint) => [
                    'endpoint' => $endpoint,
                    'nombre' => $datos['nombre'],
                    'origen' => $datos['origen'],
                    'ultima' => $this->recurso(
                        $this->recientes()->where('tipo', Sincronizacion::COMPLETA)->where('endpoint', $endpoint)->first()
                    ),
                ])
                ->values()
                ->all(),
        ];
    }

    private function recientes(): Builder
    {
        return Sincronizacion::query()->with(self::RELACIONES)->orderByDesc('fecha_inicio')->orderByDesc('id');
    }

    private function recurso(?Sincronizacion $sincronizacion): ?array
    {
        return $sincronizacion ? (new SincronizacionResource($sincronizacion))->resolve() : null;
    }

    private function resumenEjecucion(?string $ejecucionId): ?array
    {
        if ($ejecucionId === null) {
            return null;
        }

        $filas = Sincronizacion::where('ejecucion_id', $ejecucionId)->get();

        if ($filas->isEmpty()) {
            return null;
        }

        return [
            'ejecucion_id' => $ejecucionId,
            'fecha_inicio' => $filas->min('fecha_inicio')?->toIso8601String(),
            'fecha_fin' => $filas->max('fecha_fin')?->toIso8601String(),
            'estado' => $this->estadoGeneral($filas->pluck('estado')->all()),
            'cantidad_registros' => (int) $filas->sum('cantidad_registros'),
            'cantidad_errores' => (int) $filas->sum('cantidad_errores'),
            'endpoints' => $filas->count(),
        ];
    }

    private function estadoGeneral(array $estados): string
    {
        foreach (['error', 'interrumpida', 'parcial'] as $estado) {
            if (in_array($estado, $estados, true)) {
                return $estado;
            }
        }

        return 'ok';
    }

    private function proximaProgramada(): ?string
    {
        if (! config('sincronizacion.automatica')) {
            return null;
        }

        $zona = config('sincronizacion.zona_horaria');
        [$hora, $minuto] = array_map('intval', explode(':', (string) config('sincronizacion.hora')));

        $proxima = CarbonImmutable::now($zona)->setTime($hora, $minuto);

        if ($proxima->isPast()) {
            $proxima = $proxima->addDay();
        }

        return $proxima->toIso8601String();
    }
}
