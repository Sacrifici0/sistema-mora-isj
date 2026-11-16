<?php

namespace App\Services\Cartera;

use App\Integrations\Institucional\CedulaUruguaya;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\RangoMora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CarteraService
{
    public function __construct(private readonly MoraActual $mora) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = $this->mora->proyectar(Deuda::query())
            ->with([
                'padron' => fn ($q) => $q->withCount(['contactos as contactos_activos' => fn ($c) => $c->where('estado', 'activo')]),
                'padron.contribuyente' => fn ($q) => $q->withCount([
                    'contactos as contactos_activos' => fn ($c) => $c->where('estado', 'activo'),
                    'convenios as convenios_vigentes' => fn ($c) => $c->where('estado', 'vigente'),
                ]),
                'tributo',
                'fuente',
                'rangoMora',
            ])
            ->withCount('facturas')
            ->withExists(['revisionesPendientes as revision_pendientes_abierta' => fn ($q) => $q->where('estado', 'abierta')])
            ->withMax('acciones as ultima_gestion', 'fecha_hora');
        $query->selectSub(DB::table('confirmaciones_pago')->whereColumn('id', 'deudas.confirmacion_pago_id')->select('confirmada_en'), 'pago_confirmado_en');
        $query->selectSub(DB::table('confirmaciones_pago as c')->join('users as u', 'u.id', '=', 'c.usuario_id')
            ->whereColumn('c.id', 'deudas.confirmacion_pago_id')->select('u.name'), 'pago_confirmado_por');

        $this->filtrar($query, $filtros);

        $orden = $filtros['orden'] ?? 'mora';
        $direccion = $filtros['direccion'] ?? 'desc';
        $perPage = $filtros['per_page'] ?? 25;

        switch ($orden) {
            case 'importe':
                $query->orderByRaw('importe_vencido '.$direccion.' NULLS LAST');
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
                $query->orderByRaw('('.$this->mora->diasSql().') '.$direccion.' NULLS LAST');
        }

        return $query->orderBy('deudas.id')->paginate($perPage)->appends(request()->query());
    }

    public function resumen(array $filtros): array
    {
        $base = $this->filtrar(Deuda::query(), $filtros);

        $totales = (clone $base)
            ->selectRaw('COUNT(DISTINCT padron_id) AS padrones, SUM(importe_vencido) AS deuda_vencida, COUNT(*) FILTER (WHERE importe_vencido IS NULL) AS sin_importe, COUNT(*) FILTER (WHERE '.$this->mora->sinSegmentoSql().') AS sin_clasificar, COUNT(*) FILTER (WHERE actualizado_institucional_en IS NOT NULL) AS institucionales')
            ->first();

        $facturas = (clone $base)
            ->join('facturas', 'facturas.deuda_id', '=', 'deudas.id')
            ->count('facturas.id');

        $segmentos = [];
        // Tres consultas acotadas, no una consulta por deuda o clasificación.
        // EXISTS cuenta una deuda una sola vez dentro de cada segmento.
        foreach ([1, 2, 3] as $nivel) {
            $porSegmento = clone $base;
            $this->mora->filtrarSegmento($porSegmento, $nivel, $filtros['clasificacion_deudor'] ?? null);
            $fila = $porSegmento->selectRaw('COUNT(DISTINCT deudas.padron_id) AS padrones, SUM(deudas.importe_vencido) AS deuda_vencida, '.$this->mora->idRangoSql((string) $nivel).' AS rango_mora_id')->first();
            if ((int) $fila->padrones === 0) {
                continue;
            }
            $segmentos[] = [
                'rango_mora_id' => $fila->rango_mora_id === null ? null : (int) $fila->rango_mora_id,
                'nombre' => MoraActual::nombreSegmento($nivel),
                'nivel' => $nivel,
                'padrones' => (int) $fila->padrones,
                'deuda_vencida' => $fila->deuda_vencida === null ? null : (string) $fila->deuda_vencida,
            ];
        }

        return [
            'padrones' => (int) $totales->padrones,
            'deuda_vencida' => $totales->deuda_vencida === null ? null : (string) $totales->deuda_vencida,
            'sin_importe' => (int) $totales->sin_importe,
            'sin_clasificar' => (int) $totales->sin_clasificar,
            'institucionales' => (int) $totales->institucionales,
            'fuentes' => Fuente::orderBy('nombre')->get(['id', 'nombre']),
            'clasificaciones_deudor' => ClasificacionDeudor::catalogo(),
            'facturas' => $facturas,
            'segmentos' => $segmentos,
            'segmentos_no_sumables' => true,
        ];
    }

    public function ficha(Deuda $deuda): Deuda
    {
        $deuda = $this->mora->proyectar(Deuda::query())->findOrFail($deuda->id);
        $deuda->loadExists(['revisionesPendientes as revision_pendientes_abierta' => fn ($q) => $q->where('estado', 'abierta')]);
        $deuda->setAttribute('revisiones_pendientes', $deuda->revisionesPendientes()->orderByDesc('id')->limit(20)->get());
        $deuda->setAttribute('total_revisiones_pendientes', $deuda->revisionesPendientes()->count());
        $revisiones = $deuda->getAttribute('revisiones_pendientes');
        $consultas = DB::table('consultas_revision')->whereIn('revision_id', $revisiones->pluck('id'))->orderByDesc('id')->get();
        $intentos = DB::table('intentos_consulta_revision')->whereIn('consulta_id', $consultas->pluck('id'))->orderByDesc('id')->get();
        $evidencias = DB::table('observaciones_cobros')->whereIn('importacion_id', $intentos->pluck('importacion_cobros_id')->filter())->orderBy('id')->get();
        foreach ($revisiones as $revision) {
            $revision->consultas_cobros = $consultas->where('revision_id', $revision->id)->values()->map(function ($consulta) use ($intentos, $evidencias) {
                $consulta->intentos_detalle = $intentos->where('consulta_id', $consulta->id)->values()->map(function ($intento) use ($evidencias) {
                    $intento->evidencias = $evidencias->where('importacion_id', $intento->importacion_cobros_id)->values()->map(function ($evidencia) {
                        $datos = json_decode($evidencia->datos, true);
                        $campos = is_array($datos) ? array_map(fn ($valor) => is_scalar($valor) ? (string) $valor : null, $datos) : [];

                        return ['id' => $evidencia->id, 'resultado' => $evidencia->resultado,
                            'datos' => (object) $campos, 'datos_json' => $evidencia->datos,
                            'incidencias' => json_decode($evidencia->incidencias, true)];
                    });

                    return $intento;
                });

                return $consulta;
            });
        }
        $deuda->setAttribute('confirmaciones_pago', DB::table('confirmaciones_pago as c')->join('users as u', 'u.id', '=', 'c.usuario_id')
            ->leftJoin('users as rev', 'rev.id', '=', 'c.revertida_por')->join('observaciones_cobros as o', 'o.id', '=', 'c.observacion_cobro_id')
            ->where('c.deuda_id', $deuda->id)->orderByDesc('c.id')->get(['c.*', 'u.name as usuario_nombre', 'rev.name as reversion_usuario_nombre', 'o.datos as evidencia_json']));
        $deuda->load([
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
        ]);
        foreach ($this->mora->presentar($deuda, $deuda->padron->pad_tipo) as $campo => $valor) {
            $deuda->setAttribute($campo, $valor);
        }
        // Última observación del CM, incluso si quedó pendiente por un conflicto.
        $observacion = DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')
            ->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
            ->where('i.fuente_id', $deuda->fuente_id)->where('o.cm', $deuda->padron->cm)
            ->whereIn('i.endpoint', ['facturas/pendientes', 'sucive/facturas/pendientes'])
            ->orderByDesc('o.id')->select('o.*', 'v.datos', 'i.fecha_inicio', 'i.endpoint', 'i.documentos_ficticios')->first();
        $deuda->setAttribute('observacion_institucional', $observacion ? [
            'fecha' => $observacion->fecha_inicio, 'endpoint' => $observacion->endpoint,
            'version_id' => $observacion->version_id,
            'resultado' => $observacion->resultado, 'documentos_ficticios' => $observacion->documentos_ficticios,
            'datos' => json_decode($observacion->datos, true),
            'incidencias' => json_decode($observacion->incidencias, true),
        ] : null);

        return $deuda;
    }

    private function filtrar(Builder $query, array $filtros): Builder
    {
        $query->where('deudas.estado', ($filtros['seccion'] ?? 'activas') === 'pagadas' ? '=' : '!=', 'pagada');
        if (! empty($filtros['revision_pendientes'])) {
            $query->whereHas('revisionesPendientes', fn ($q) => $filtros['revision_pendientes'] === 'abierta'
                ? $q->where('estado', 'abierta') : $q->whereNotNull('reaparecida_en'));
        }
        if (! empty($filtros['clasificacion_deudor'])) {
            ClasificacionDeudor::filtrar($query, $filtros['clasificacion_deudor']);
        }
        if (! empty($filtros['q'])) {
            $patron = '%'.$filtros['q'].'%';
            $documento = CedulaUruguaya::normalizar($filtros['q'], false);
            $query->where(function (Builder $q) use ($patron, $documento) {
                $q->whereHas('padron', fn (Builder $p) => $p->where('cm', 'ILIKE', $patron)
                    ->orWhere('numero_padron', 'ILIKE', $patron)->orWhere('matricula', 'ILIKE', $patron))
                    ->orWhereHas('padron.contribuyente', fn (Builder $c) => $c
                        ->where('codigo_contribuyente', 'ILIKE', $patron)
                        ->orWhere('nombre', 'ILIKE', $patron)->orWhere('documento', 'ILIKE', $patron)
                        ->when($documento !== null, fn ($c) => $c->orWhere('cedula_normalizada', $documento)));
            });
        }

        if (! empty($filtros['tributo_id'])) {
            $query->where('tributo_id', $filtros['tributo_id']);
        }

        if (! empty($filtros['fuente_id'])) {
            $query->where('fuente_id', $filtros['fuente_id']);
        }

        if (! empty($filtros['rango_mora_id'])) {
            $nivel = RangoMora::whereKey($filtros['rango_mora_id'])->value('nivel');
            $this->mora->filtrarSegmento($query, (int) $nivel, $filtros['clasificacion_deudor'] ?? null);
        }
        if (! empty($filtros['segmento_nivel'])) {
            $this->mora->filtrarSegmento($query, (int) $filtros['segmento_nivel'], $filtros['clasificacion_deudor'] ?? null);
        }

        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }
        if (isset($filtros['sin_vincular'])) {
            $query->whereHas('padron', fn ($p) => $filtros['sin_vincular']
                ? $p->whereNull('contribuyente_id') : $p->whereNotNull('contribuyente_id'));
        }
        if (! empty($filtros['sin_clasificar'])) {
            $query->whereRaw($this->mora->sinSegmentoSql());
        }
        if (! empty($filtros['convenio_informado'])) {
            $query->where('convenio_informado', $filtros['convenio_informado']);
        }

        if (isset($filtros['importe_min'])) {
            $query->where('importe_vencido', '>=', $filtros['importe_min']);
        }

        if (isset($filtros['con_contacto'])) {
            if ($filtros['con_contacto']) {
                $query->where(function ($q) {
                    $q->whereHas('padron.contactos', fn ($c) => $c->where('estado', 'activo'))
                        ->orWhereHas('padron.contribuyente.contactos', fn ($c) => $c->where('estado', 'activo'));
                });
            } else {
                $query->whereDoesntHave('padron.contactos', fn ($c) => $c->where('estado', 'activo'));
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
