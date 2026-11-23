<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Fuente;
use App\Models\Tributo;
use App\Models\Canal;
use App\Models\TipoAccion;
use App\Models\RangoMora;
use App\Models\ConfiguracionAccionMora;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AuthSeeder::class);

        // Fuentes
        $fuentes = [
            ['nombre' => Fuente::SUCIVE, 'tipo' => 'externa'],
            ['nombre' => 'Intendencia', 'tipo' => 'interna'],
            ['nombre' => 'App Padrones', 'tipo' => 'interna'],
            ['nombre' => 'App Tributaria', 'tipo' => 'interna'],
            ['nombre' => 'Terceros', 'tipo' => 'externa'],
            ['nombre' => Fuente::GEO_TRIBUTO, 'tipo' => 'externa'],
        ];

        foreach ($fuentes as $fuente) {
            Fuente::firstOrCreate($fuente);
        }

        // Tributos
        $tributos = [
            ['codigo' => 'PU', 'nombre' => 'Patente urbana'],
            ['codigo' => 'PR', 'nombre' => 'Patente rural'],
            ['codigo' => 'CI', 'nombre' => 'Contribución inmobiliaria'],
            ['codigo' => 'MT', 'nombre' => 'Multas de tránsito'],
        ];

        foreach ($tributos as $tributo) {
            Tributo::firstOrCreate($tributo);
        }

        // Canales
        $canales = [
            ['nombre' => 'SMS'],
            ['nombre' => 'WhatsApp'],
            ['nombre' => 'Email'],
            ['nombre' => 'Carta'],
            ['nombre' => 'Llamada'],
        ];

        foreach ($canales as $canal) {
            Canal::firstOrCreate($canal);
        }

        // RangosMora: los tres segmentos que desarrolla la politica (MOR-01).
        $this->call(RangosMoraSeeder::class);
        $this->call(ClasificacionesMoraSeeder::class);

        // Tipos de accion: las lineas de accion de la politica, con el segmento en
        // el que aplican y el canal cuando la politica lo nombra. La politica usa
        // las mismas lineas para todas las clases de deudor de un segmento.
        // "Priorizacion de grandes deudores" no es una accion sobre una deuda
        // sino un criterio de orden (MOR-06): no se siembra como tipo.
        $lineas = [
            'Temprana' => [
                ['Recordatorio por WhatsApp', 'Recordatorio automático de la deuda.', 'WhatsApp'],
                ['Promoción de medios de pago en línea', 'Información sobre los medios de pago en línea.', null],
                ['Promoción del débito automático', 'Información para adherirse al débito automático.', null],
            ],
            'Inicial' => [
                ['Intimación formal', 'Intimación de pago formal al contribuyente.', 'Carta'],
                ['Convenio de refinanciación', 'Ofrecimiento de un convenio para regularizar la deuda.', null],
                ['Contacto telefónico o personalizado', 'Contacto directo con el contribuyente.', 'Llamada'],
                ['Campaña específica por tributo', 'Inclusión en una campaña dirigida al tributo adeudado.', null],
                ['Alerta de consecuencias administrativas y judiciales', 'Aviso de las consecuencias del incumplimiento.', null],
            ],
            'Tardía' => [
                ['Clearing de informes', 'Registro de la deuda en el Clearing de Informes.', null],
                ['Derivación a ejecución judicial', 'Derivación del caso al área jurídica.', null],
                ['Embargo o medida cautelar', 'Embargo o medida cautelar cuando corresponda.', null],
                ['Depuración por prescripción', 'Revisión de la deuda para depurar cartera incobrable.', null],
            ],
        ];

        foreach ($lineas as $segmento => $tipos) {
            $rango = RangoMora::where('nombre', $segmento)->firstOrFail();
            foreach ($tipos as [$nombre, $descripcion, $canal]) {
                $tipo = TipoAccion::firstOrCreate(['nombre' => $nombre], ['descripcion' => $descripcion, 'estado' => 'activo']);
                ConfiguracionAccionMora::firstOrCreate([
                    'rango_mora_id' => $rango->id,
                    'tipo_accion_id' => $tipo->id,
                    'canal_id' => $canal ? Canal::where('nombre', $canal)->value('id') : null,
                ]);
            }
        }
    }
}
