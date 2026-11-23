<?php

namespace App\Http\Controllers\Api;

use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\CobroInstitucional;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConsultaCobrosPerfilController
{
    public function __invoke(Request $request, Contribuyente $contribuyente, ClienteInstitucional $cliente): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo', 403);
        $documento = trim((string) $contribuyente->documento);
        abort_if($documento === '', 422, 'El contribuyente no tiene documento asociado.');
        $padrones = $contribuyente->padrones()->with('fuente')->get();
        $hoy = now('America/Montevideo')->startOfDay();
        if ($request->hasAny(['desde', 'hasta'])) {
            $fechas = $request->validate([
                'desde' => ['required', 'date_format:Y-m-d'],
                'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:'.$hoy->toDateString()],
            ], ['required' => 'Seleccioná ambas fechas.', 'date_format' => 'La fecha debe tener el formato aaaa-mm-dd.',
                'after_or_equal' => 'Hasta no puede ser anterior a Desde.', 'before_or_equal' => 'Hasta no puede ser posterior a hoy.']);
            $desde = $fechas['desde'];
            $hasta = $fechas['hasta'];
        } else {
            $desde = Deuda::query()->whereIn('padron_id', $padrones->modelKeys())->where('fecha_primera_vencida', '<>', '1000-01-01')->min('fecha_primera_vencida');
            $hasta = $hoy->toDateString();
            abort_if(!$desde || $desde > $hasta, 422, 'Seleccioná un período para consultar cobros.');
        }
        $finExclusivo = \Carbon\CarbonImmutable::parse($hasta, 'America/Montevideo')->addDay()->toDateString();
        $grupos = $padrones->filter(fn ($p) => in_array($p->fuente?->nombre, Fuente::INSTITUCIONALES, true))->groupBy('fuente.nombre');
        abort_if($grupos->isEmpty(), 422, 'Los padrones no tienen una fuente institucional asociada.');
        $data = [];
        try {
            foreach ($grupos as $origen => $grupo) {
                $porCm = $grupo->keyBy(fn ($p) => CobroInstitucional::identificador($p->cm));
                foreach ($cliente->paginasCobros($origen, $desde, $finExclusivo, 100, ['documento' => $documento], reintentarHttp: false) as $filas) {
                    foreach ($filas as $fila) {
                        if (($fila['DOCUMENTO'] ?? null) !== $documento) {
                            throw new \UnexpectedValueException('Documento inesperado.');
                        }
                        $c = CobroInstitucional::proyectar($fila);
                        if ($p = $porCm->get($c['cm'])) {
                            $data[$p->id][$c['numero_cobro'].'/'.$c['fecha_cobro']] = $c;
                        }
                    }
                }
                foreach ($grupo as $p) {
                    $data[$p->id] = array_values($data[$p->id] ?? []);
                }
            }
        } catch (HttpClientException|\RuntimeException|\InvalidArgumentException $e) {
            return response()->json(['message' => 'No se pudieron consultar los cobros en la Intendencia.'], 502);
        }
        return response()->json(['padrones' => (object) $data, 'consultado_en' => now()->toIso8601String(), 'desde' => $desde, 'hasta' => $hasta])->header('Cache-Control', 'no-store');
    }
}
