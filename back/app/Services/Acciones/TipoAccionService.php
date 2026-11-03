<?php

namespace App\Services\Acciones;

use App\Models\Canal;
use App\Models\ConfiguracionAccionMora;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use App\Services\Auditoria\Auditor;
use App\Services\Cartera\MoraActual;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class TipoAccionService
{
    private const CAMPOS_AUDITADOS = ['nombre', 'descripcion', 'estado'];

    public function __construct(private readonly Auditor $auditor) {}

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
        $segmentos = RangoMora::whereIn('id', $this->rangosEditables())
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
        $this->auditor->registrar(Auditor::CREAR, 'tipo_accion', $tipo->id, null, $tipo->only(self::CAMPOS_AUDITADOS));

        return $this->cargar($tipo);
    }

    public function actualizar(TipoAccion $tipo, array $datos): TipoAccion
    {
        $antes = $tipo->only(self::CAMPOS_AUDITADOS);
        $tipo->update(Arr::only($datos, self::CAMPOS_AUDITADOS));
        // Guardar sin cambios no deja registro: solo agregaría ruido a la auditoría.
        if ($tipo->wasChanged(self::CAMPOS_AUDITADOS)) {
            $this->auditor->registrar(Auditor::ACTUALIZAR, 'tipo_accion', $tipo->id, $antes, $tipo->only(self::CAMPOS_AUDITADOS));
        }

        return $this->cargar($tipo);
    }

    public function darDeBaja(TipoAccion $tipo): void
    {
        // Baja logica: las acciones registradas siguen apuntando al tipo (GES-01)
        $antes = $tipo->only(self::CAMPOS_AUDITADOS);
        $tipo->update(['estado' => 'inactivo']);
        $this->auditor->registrar(Auditor::ELIMINAR, 'tipo_accion', $tipo->id, $antes, $tipo->only(self::CAMPOS_AUDITADOS));
    }

    public function sincronizarSegmentos(TipoAccion $tipo, array $configuraciones): TipoAccion
    {
        DB::transaction(function () use ($tipo, $configuraciones) {
            $existentes = $tipo->configuraciones()->with(['rangoMora', 'canal'])->get();
            $antes = $this->describirSegmentos($existentes);
            $editables = $this->rangosEditables();
            $paresEntrantes = collect($configuraciones)->map(
                fn ($config) => $config['rango_mora_id'].'|'.($config['canal_id'] ?? '')
            );

            foreach ($existentes as $existente) {
                $par = $existente->rango_mora_id.'|'.($existente->canal_id ?? '');
                if (in_array($existente->rango_mora_id, $editables)
                    && ($existente->canal_id === null || $existente->canal?->activo)
                    && ! $paresEntrantes->contains($par)) {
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

            $despues = $this->describirSegmentos($tipo->configuraciones()->with(['rangoMora', 'canal'])->get());
            if ($antes !== $despues) {
                $this->auditor->registrar(Auditor::ACTUALIZAR, 'tipo_accion', $tipo->id, ['segmentos' => $antes], ['segmentos' => $despues], accion: 'segmentos');
            }
        });

        return $this->cargar($tipo);
    }

    /**
     * Nombres y no ids: la auditoría tiene que leerse sola, aunque después
     * se renombre o se dé de baja un segmento o un canal.
     *
     * @return list<string>
     */
    private function describirSegmentos(Collection $configuraciones): array
    {
        return $configuraciones
            ->sortBy(fn ($c) => [$c->rangoMora?->nivel, $c->canal?->nombre])
            ->map(fn ($c) => ($c->rangoMora?->nombre ?? 'Segmento '.$c->rango_mora_id).' · '.($c->canal?->nombre ?? 'Cualquier canal'))
            ->values()
            ->all();
    }

    private function cargar(TipoAccion $tipo): TipoAccion
    {
        return $tipo->load(['configuraciones.rangoMora', 'configuraciones.canal'])->loadCount('acciones');
    }

    public function rangosEditables(): array
    {
        $mora = app(MoraActual::class);

        return RangoMora::query()->whereRaw('id IN ('.implode(', ', array_map(
            fn ($nivel) => $mora->idRangoSql((string) $nivel), [1, 2, 3]
        )).')')->pluck('id')->all();
    }
}
