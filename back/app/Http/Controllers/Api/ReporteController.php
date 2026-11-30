<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReporteRequest;
use App\Jobs\GenerarReporteJob;
use App\Models\Reporte;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();

        // Obtener los tipos de reportes que el usuario
        // está autorizado a exportar.
        $tipos = array_values(array_filter([
            Reporte::TIPO_CARTERA,
            Reporte::TIPO_GESTIONES,
            Reporte::TIPO_SEGUIMIENTO,
        ], fn (string $tipo) => Reporte::puedeExportar(
            $usuario,
            $tipo
        )));

        // Listar únicamente los reportes del usuario autenticado.
        $reportes = Reporte::query()
            ->where('usuario_id', $usuario->id)
            ->whereIn('tipo', $tipos)
            ->orderByDesc('id')
            ->paginate(20);

        return response()
            ->json($reportes)
            ->header('Cache-Control', 'no-store');
    }

    public function store(
        ReporteRequest $request
    ): JsonResponse {
        $datos = $request->validated();

        $usuario = $request->user();

        // Verificar los permisos según el tipo de reporte.
        abort_unless(
            Reporte::puedeExportar(
                $usuario,
                $datos['tipo']
            ),
            403
        );

        $reporte = DB::transaction(function () use (
            $datos,
            $usuario
        ) {
            // Serializar solicitudes del mismo usuario.
            $usuarioActual = User::query()
                ->whereKey($usuario->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Volver a verificar los permisos dentro
            // de la transacción.
            abort_unless(
                Reporte::puedeExportar(
                    $usuarioActual,
                    $datos['tipo']
                ),
                403
            );

            // Evitar múltiples reportes simultáneos
            // solicitados por el mismo usuario.
            $enCurso = Reporte::query()
                ->where('usuario_id', $usuario->id)
                ->whereIn('estado', [
                    Reporte::PENDIENTE,
                    Reporte::PROCESANDO,
                ])
                ->exists();

            if ($enCurso) {
                throw ValidationException::withMessages([
                    'reporte' =>
                        'Ya tenés un reporte en generación. '
                        .'Esperá a que finalice.',
                ]);
            }

            // Registrar la solicitud del reporte.
            $reporte = Reporte::query()->create([
                'usuario_id' => $usuario->id,
                'tipo' => $datos['tipo'],
                'parametros' => $datos['parametros'],
                'estado' => Reporte::PENDIENTE,
            ]);

            // Enviar el trabajo a la cola dedicada de reportes.
            GenerarReporteJob::dispatch($reporte->id)
                ->onConnection('reportes')
                ->onQueue('reportes')
                ->beforeCommit();

            return $reporte;
        });

        return response()
            ->json($reporte, 202)
            ->header('Cache-Control', 'no-store');
    }

    public function show(
        Request $request,
        Reporte $reporte
    ): JsonResponse {
        $this->autorizarReporte($request, $reporte);

        return response()
            ->json($reporte)
            ->header('Cache-Control', 'no-store');
    }

    public function descargar(
        Request $request,
        Reporte $reporte
    ): StreamedResponse {
        // Verificar propiedad y permisos del reporte.
        $this->autorizarReporte($request, $reporte);

        // Impedir la descarga de reportes vencidos.
        abort_if(
            $reporte->estado === Reporte::EXPIRADO
            || (
                $reporte->expira_en !== null
                && ! $reporte->expira_en->isFuture()
            ),
            410,
            'El reporte ha expirado.'
        );

        // Verificar que el reporte haya finalizado.
        abort_unless(
            $reporte->disponible(),
            409,
            'El reporte todavía no está disponible.'
        );

        $disco = Storage::disk(
            config('reportes.disco')
        );

        // Comprobar que el archivo exista físicamente.
        abort_unless(
            $disco->exists($reporte->ruta_archivo),
            410,
            'El archivo ya no está disponible.'
        );

        // Descargar el archivo desde el almacenamiento privado.
        return $disco->download(
            $reporte->ruta_archivo,
            $reporte->nombre_archivo,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',

                'Cache-Control' =>
                    'private, no-store',

                'X-Content-Type-Options' =>
                    'nosniff',
            ]
        );
    }

    private function autorizarReporte(
        Request $request,
        Reporte $reporte
    ): void {
        $usuario = $request->user();

        // Cada usuario solamente puede acceder
        // a los reportes que él mismo solicitó.
        abort_unless(
            (int) $reporte->usuario_id === (int) $usuario->id,
            404
        );

        // Verificar los permisos actuales según
        // el tipo de reporte solicitado.
        abort_unless(
            Reporte::puedeExportar(
                $usuario,
                $reporte->tipo
            ),
            403
        );
    }
}