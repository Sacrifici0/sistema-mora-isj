<?php

namespace App\Services\Cartera;

use App\Integrations\Institucional\CedulaUruguaya;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\RangoMora;
use App\Services\Acciones\AccionesDisponiblesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CarteraService
{
    public function __construct(private readonly MoraActual $mora, private readonly AccionesDisponiblesService $acciones) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        // Se pagina sin la proyección de mora y se proyectan solo las filas de la página:
        // proyectar todo el filtro evaluaba las reglas de cada deuda antes del LIMIT y en el COUNT.
        $query = $this->filtrar(Deuda::query(), $filtros);

        $orden = $filtros['orden'] ?? 'mora';
        $direccion = $filtros['direccion'] ?? 'desc';
        $perPage = $filtros['per_page'] ?? 25;

        switch ($orden) {
            case 'importe':
                $query->orderByRaw('importe_vencido '.$direccion.' NULLS LAST');
                break;
            case 'contribuyente':
                $query->orderByRaw('CASE WHEN deudas.actualizado_institucional_en IS NOT NULL THEN deudas.persona_informada
                    ELSE (SELECT c.nombre FROM padrones p JOIN contribuyentes c ON c.id = p.contribuyente_id
                          WHERE p.id = deudas.padron_id) END '.$direccion.' NULLS LAST');
                break;
            case 'mora':
            default:
                $query->orderByRaw('('.$this->mora->diasSql().') '.$direccion.' NULLS LAST');
        }

        $pagina = $query->orderBy('deudas.id')->paginate($perPage, ['deudas.id'])->appends(request()->query());
        $ids = $pagina->getCollection()->pluck('id')->all();
        $filas = $this->mora->proyectar(Deuda::query())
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
            ->withCount(['facturas', 'acciones'])
            ->withExists(['revisionesPendientes as revision_pendientes_abierta' => fn ($q) => $q->where('estado', 'abierta')])
            ->selectSub(DB::table('confirmaciones_pago')->whereColumn('id', 'deudas.confirmacion_pago_id')->select('confirmada_en'), 'pago_confirmado_en')
            ->selectSub(DB::table('confirmaciones_pago as c')->join('users as u', 'u.id', '=', 'c.usuario_id')
                ->whereColumn('c.id', 'deudas.confirmacion_pago_id')->select('u.name'), 'pago_confirmado_por')
            ->withMax('acciones as ultima_gestion', 'fecha_hora')
            ->whereIn('deudas.id', $ids)
            ->get()
            ->sortBy(fn (Deuda $deuda) => array_search($deuda->id, $ids, true))
            ->values();

        // Acción sugerida: una sola consulta de la matriz para los segmentos de la página.
        $niveles = $filas->mapWithKeys(fn (Deuda $d) => [$d->id => array_values(array_unique(array_filter(
            array_column($d->evaluaciones_mora ?? [], 'nivel'), fn ($n) => $n !== null)))]);
        $configuradas = $niveles->flatten()->isEmpty() ? collect() : $this->acciones->configuradas($niveles->flatten()->unique()->all());
        foreach ($filas as $deuda) {
            $deuda->setAttribute('acciones_sugeridas', $configuradas
                ->filter(fn ($c) => in_array($c->rangoMora->nivel, $niveles[$deuda->id], true))
                ->map(fn ($c) => ['nombre' => $c->tipoAccion->nombre, 'canal' => $c->canal?->nombre])
                ->values()->all());
        }

        return $pagina->setCollection($filas);
    }

    public function resumen(array $filtros): array
    {
        $base = $this->filtrar(Deuda::query(), $filtros);

        $clase = $filtros['clasificacion_deudor'] ?? null;
        // Una sola pasada: cada deuda evalúa sus reglas una vez y da sus niveles
        // (todos y los de la clase filtrada). Antes eran cuatro pasadas completas.
        $niveles = 'SELECT array_agg(DISTINCT e.nivel) FILTER (WHERE e.nivel IS NOT NULL) AS todos,
            array_agg(DISTINCT e.nivel) FILTER (WHERE e.nivel IS NOT NULL'.($clase !== null ? ' AND e.codigo = ?' : '').') AS de_clase
            FROM ('.$this->mora->evaluacionesSql().') e';
        $porNivel = fn (int $n) => "COUNT(DISTINCT deudas.padron_id) FILTER (WHERE $n = ANY(m.de_clase)) AS padrones_$n,
            SUM(deudas.importe_vencido) FILTER (WHERE $n = ANY(m.de_clase)) AS deuda_$n, ".$this->mora->idRangoSql((string) $n)." AS rango_$n";

        $consulta = (clone $base)
            ->join(DB::raw("LATERAL ($niveles) AS m"), DB::raw('true'), '=', DB::raw('true'))
            ->selectRaw('COUNT(DISTINCT deudas.padron_id) AS padrones, SUM(deudas.importe_vencido) AS deuda_vencida,
                COUNT(*) FILTER (WHERE deudas.importe_vencido IS NULL) AS sin_importe, COUNT(*) FILTER (WHERE m.todos IS NULL) AS sin_clasificar,
                COUNT(*) FILTER (WHERE deudas.actualizado_institucional_en IS NOT NULL) AS institucionales, '.implode(', ', array_map($porNivel, [1, 2, 3])));
        if ($clase !== null) {
            $consulta->addBinding($clase, 'join');
        }
        $totales = $consulta->first();

        $facturas = (clone $base)
            ->join('facturas', 'facturas.deuda_id', '=', 'deudas.id')
            ->count('facturas.id');

        $segmentos = [];
        foreach ([1, 2, 3] as $nivel) {
            if ((int) $totales->{"padrones_$nivel"} === 0) {
                continue;
            }
            $deuda = $totales->{"deuda_$nivel"};
            $segmentos[] = [
                'rango_mora_id' => $totales->{"rango_$nivel"} === null ? null : (int) $totales->{"rango_$nivel"},
                'nombre' => MoraActual::nombreSegmento($nivel),
                'nivel' => $nivel,
                'padrones' => (int) $totales->{"padrones_$nivel"},
                'deuda_vencida' => $deuda === null ? null : (string) $deuda,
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
            $patron = '%'.addcslashes($filtros['q'], '%_\\').'%';
            $documento = CedulaUruguaya::normalizar($filtros['q'], false);
            $query->where(function (Builder $q) use ($patron, $documento) {
                $q->whereHas('padron', fn (Builder $p) => $p->where('cm', 'ILIKE', $patron)
                    ->orWhere('numero_padron', 'ILIKE', $patron)->orWhere('matricula', 'ILIKE', $patron))
                    ->orWhere('deudas.persona_informada', 'ILIKE', $patron)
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

        if (isset($filtros['con_gestion'])) {
            $filtros['con_gestion'] ? $query->has('acciones') : $query->doesntHave('acciones');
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

    public function consultaExportacion(array $filtros): Builder
{
    $fechaReferencia = now('America/Montevideo');

    return $this->filtrar(Deuda::query(), $filtros)
        ->select([
            'deudas.id',
            'deudas.importe_vencido',
            'deudas.convenio_informado',
        ])
        ->selectSub(
            DB::table('padrones')
                ->whereColumn('padrones.id', 'deudas.padron_id')
                ->select('cm'),
            'cm'
        )
        ->selectSub(
            DB::table('padrones')
                ->whereColumn('padrones.id', 'deudas.padron_id')
                ->select('numero_padron'),
            'numero_padron'
        )
        ->selectRaw("
            COALESCE(
                NULLIF(BTRIM(deudas.tributos_informados), ''),
                (
                    SELECT tributos.nombre
                    FROM tributos
                    WHERE tributos.id = deudas.tributo_id
                )
            ) AS tributo_nombre
        ")
        ->selectRaw(
            $this->mora->diasSql($fechaReferencia).' AS dias_mora'
        );
}
}
