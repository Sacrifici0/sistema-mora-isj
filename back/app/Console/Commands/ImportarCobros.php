<?php

namespace App\Console\Commands;

use App\Integrations\Institucional\ImportadorCobros;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ImportarCobros extends Command
{
    protected $signature = 'institucional:importar-cobros {desde : Fecha inicial incluida (AAAA-MM-DD)} {hasta : Fecha final excluida (AAAA-MM-DD)} {--origen=ambos : Geo Tributo, SUCIVE o ambos} {--por-pagina=100 : Registros por página, entre 1 y 1000}';

    protected $description = 'Importar cobros informados por períodos diarios, conservando su procedencia.';

    public function handle(ImportadorCobros $importador): int
    {
        try {
            if (! ctype_digit((string) $this->option('por-pagina'))) {
                throw new InvalidArgumentException('La cantidad por página debe ser un entero entre 1 y 1000.');
            }
            $resultados = $importador->importar($this->argument('desde'), $this->argument('hasta'),
                $this->option('origen'), (int) $this->option('por-pagina'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['ID', 'Origen', 'Desde', 'Hasta (excluido)', 'Estado', 'Provisional', 'Recibidas', 'Creadas', 'Actualizadas', 'Incidencias'],
            array_map(fn ($r) => [$r['id'], $r['origen'], $r['desde'], $r['hasta'], $r['estado'],
                $r['provisional'] ? 'Sí' : 'No', $r['resumen']['recibidas'], $r['resumen']['creadas'],
                $r['resumen']['actualizadas'], $r['resumen']['con_incidencias']], $resultados));
        foreach ($resultados as $resultado) {
            if ($resultado['error']) {
                $this->error($resultado['origen'].': '.$resultado['error']);
            }
        }

        return collect($resultados)->contains(fn ($r) => $r['estado'] !== 'ok') ? self::FAILURE : self::SUCCESS;
    }
}
