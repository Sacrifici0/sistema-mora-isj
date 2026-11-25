<?php

declare(strict_types=1);

namespace App\Services\Gestiones;

use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\CobroInstitucional;
use App\Models\Accion;
use App\Models\Fuente;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ConsultaCobrosGestionService
{
    public function __construct(
    private readonly ClienteInstitucional $cliente,
    private readonly ConfiguracionSeguimientoCobrosService $configuracion
    ) {}

    public function consultar(Accion $accion): array
    {
        // 1. Obtener el padrón y la fuente de la deuda.
        $accion->loadMissing([
            'deuda.padron',
            'deuda.fuente',
        ]);

        $padron = $accion->deuda?->padron;
        $origen = $accion->deuda?->fuente?->nombre;

        // 2. Validar el CM del padrón.
        $cm = CobroInstitucional::identificador($padron?->cm);

        if ($cm === null) {
            throw ValidationException::withMessages([
                'cm' => 'El padrón no tiene un CM válido.',
            ]);
        }

        // 3. Validar la fuente institucional.
        if (! in_array($origen, Fuente::INSTITUCIONALES, true)) {
            throw ValidationException::withMessages([
                'fuente' => 'La deuda no tiene una fuente institucional válida.',
            ]);
        }

        // 4. Calcular el período de consulta.
        $fechaGestion = CarbonImmutable::parse($accion->fecha_hora)
            ->setTimezone('America/Montevideo');

        $ahora = CarbonImmutable::now('America/Montevideo');

        if ($fechaGestion->greaterThan($ahora)) {
            throw ValidationException::withMessages([
                'fecha' => 'La fecha de gestión es posterior al momento actual.',
            ]);
        }

        // Obtener la configuración vigente.
        $periodo = $this->configuracion->obtener();

        // Calcular el límite según la regla de negocio.
        $fechaLimite = $this->configuracion->calcularFechaLimite(
            $fechaGestion,
            $periodo
        );

        // No consultar fechas posteriores al día actual.
        $fechaHasta = $fechaLimite->lessThan($ahora)
            ? $fechaLimite
            : $ahora;

        $desde = $fechaGestion->toDateString();
        $hasta = $fechaHasta->toDateString();

        // La fecha hasta de la API institucional es excluyente.
        $finExclusivo = $fechaHasta->addDay()->toDateString();

        $cobros = [];

        // 5. Consultar los cobros del padrón.
        foreach (
            $this->cliente->paginasCobros(
                $origen,
                $desde,
                $finExclusivo,
                100,
                ['cm' => $cm],
                reintentarHttp: false
            ) as $filas
        ) {
            foreach ($filas as $fila) {
                $cobro = CobroInstitucional::proyectar($fila);

                // Verificar que corresponda al padrón consultado.
                if ($cobro['cm'] !== $cm) {
                    throw new \UnexpectedValueException(
                        'La API devolvió un CM inesperado.'
                    );
                }

                if (
                    $cobro['fecha_cobro'] < $desde ||
                    $cobro['fecha_cobro'] > $hasta
                ) {
                    throw new \UnexpectedValueException(
                        'La API devolvió un cobro fuera del período.'
                    );
                }

                $clave = $cobro['numero_cobro']
                    . '/'
                    . $cobro['fecha_cobro'];

                $cobros[$clave] = $cobro;
            }
        }

        $cobros = array_values($cobros);

        // 6. Interpretar los cobros informados.
        $hayPagoPosterior = false;
        $hayPagoHorarioIndeterminado = false;

        foreach ($cobros as $cobro) {
            $motivo = mb_strtoupper(
                trim((string) $cobro['motivo_anulacion'])
            );

            if ($motivo !== 'PAGO') {
                continue;
            }

            // Si ocurrió en un día posterior, confirma
            // que es posterior al registro de la gestión.
            if ($cobro['fecha_cobro'] > $desde) {
                $hayPagoPosterior = true;
                continue;
            }

            // Si ocurrió el mismo día, necesitamos la hora.
            if ($cobro['hora_cobro'] === null) {
                $hayPagoHorarioIndeterminado = true;
                continue;
            }

            $fechaCobro = CarbonImmutable::parse(
                $cobro['fecha_cobro'] . ' ' . $cobro['hora_cobro'],
                'America/Montevideo'
            );

            if ($fechaCobro->greaterThan($fechaGestion)) {
                $hayPagoPosterior = true;
            }
        }

        // 7. Determinar el resultado de la consulta.
        $estado = match (true) {
            $hayPagoPosterior => 'PAGO_POSTERIOR',
            $hayPagoHorarioIndeterminado => 'HORARIO_INDETERMINADO',
            count($cobros) > 0 => 'COBRO_INFORMADO',
            default => 'SIN_COBROS',
        };

        // 8. Devolver el resultado al controlador.
        return [
    'gestion_id' => $accion->id,
    'cm' => $cm,
    'fuente' => $origen,
    'desde' => $desde,
    'hasta' => $hasta,

    'periodo_seguimiento' => [
        'cantidad' => $periodo->cantidad,
        'unidad' => $periodo->unidad,
        'version' => $periodo->version,
    ],

    'fecha_limite' => $fechaLimite->toDateString(),

    'consultado_en' => $ahora->toIso8601String(),
    'estado' => $estado,
    'hay_pago_posterior' => $hayPagoPosterior,
    'cobros' => $cobros,
];
    }
}