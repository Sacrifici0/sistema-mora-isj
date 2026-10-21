<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\Rol;
use App\Models\Permiso;
use App\Models\User;
use App\Models\Fuente;
use App\Models\Tributo;
use App\Models\Canal;
use App\Models\TipoAccion;
use App\Models\RangoMora;
use App\Models\Contribuyente;
use App\Models\Padron;
use App\Models\Deuda;
use App\Models\Factura;
use App\Models\Contacto;
use App\Models\Convenio;
use App\Models\Accion;
use App\Models\ConfiguracionAccionMora;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Roles
        $admin = Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'], ['descripcion' => 'Rol de administrador']);
        $notificador = Rol::firstOrCreate(['nombre' => 'NOTIFICADOR'], ['descripcion' => 'Rol de notificador']);
        $aprobador = Rol::firstOrCreate(['nombre' => 'APROBADOR'], ['descripcion' => 'Rol de aprobador']);
        $analista = Rol::firstOrCreate(['nombre' => 'ANALISTA'], ['descripcion' => 'Rol de analista']);

        // Permisos
        $permisos = [
            ['nombre' => 'ver_cartera', 'descripcion' => 'Ver cartera'],
            ['nombre' => 'registrar_acciones', 'descripcion' => 'Registrar acciones'],
            ['nombre' => 'editar_contactos', 'descripcion' => 'Editar contactos'],
            ['nombre' => 'validar_acciones', 'descripcion' => 'Validar acciones'],
            ['nombre' => 'configurar_rangos', 'descripcion' => 'Configurar rangos de mora'],
            ['nombre' => 'administrar_tipos_accion', 'descripcion' => 'Administrar tipos de acción'],
            ['nombre' => 'ver_auditoria', 'descripcion' => 'Ver auditoría'],
            ['nombre' => 'exportar', 'descripcion' => 'Exportar datos'],
            ['nombre' => 'ver_sincronizacion', 'descripcion' => 'Ver estado de la sincronización'],
            ['nombre' => 'sincronizar', 'descripcion' => 'Ejecutar la sincronización con la API institucional'],
        ];

        foreach ($permisos as $p) {
            Permiso::firstOrCreate($p);
        }

        // Por nombre y no por id: los ids dependen del orden de insercion y la
        // asignacion se rompe en silencio al agregar un permiso.
        // Reparto provisorio sujeto a USR-01 (la matriz no esta validada).
        $porNombre = fn (array $nombres) => Permiso::whereIn('nombre', $nombres)->pluck('id')->toArray();

        $admin->permisos()->sync(Permiso::pluck('id')->toArray());
        $analista->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones', 'editar_contactos', 'ver_auditoria']));
        $notificador->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones']));
        $aprobador->permisos()->sync($porNombre(['ver_cartera', 'validar_acciones', 'ver_auditoria']));

        // Usuarios
        $userAdmin = User::firstOrCreate(
            ['email' => 'silvana.pereyra@imsj.gub.uy'],
            [
                'name' => 'Silvana Pereyra',
                'password' => Hash::make('password'),
                'estado' => 'activo'
            ]
        );
        $userAdmin->roles()->sync([$admin->id]);

        $userAnalista = User::firstOrCreate(
            ['email' => 'martin.cabrera@imsj.gub.uy'],
            [
                'name' => 'Martin Cabrera',
                'password' => Hash::make('password'),
                'estado' => 'activo'
            ]
        );
        $userAnalista->roles()->sync([$analista->id]);

        $userNotificador = User::firstOrCreate(
            ['email' => 'lorena.bentancor@imsj.gub.uy'],
            [
                'name' => 'Lorena Bentancor',
                'password' => Hash::make('password'),
                'estado' => 'activo'
            ]
        );
        $userNotificador->roles()->sync([$notificador->id]);

        $userAprobador = User::firstOrCreate(
            ['email' => 'gustavo.methol@imsj.gub.uy'],
            [
                'name' => 'Gustavo Methol',
                'password' => Hash::make('password'),
                'estado' => 'activo'
            ]
        );
        $userAprobador->roles()->sync([$aprobador->id]);

        // Fuentes
        $fuentes = [
            ['nombre' => 'SUCIVE', 'tipo' => 'externa'],
            ['nombre' => 'Intendencia', 'tipo' => 'interna'],
            ['nombre' => 'App Padrones', 'tipo' => 'interna'],
            ['nombre' => 'App Tributaria', 'tipo' => 'interna'],
            ['nombre' => 'Terceros', 'tipo' => 'externa'],
            ['nombre' => 'GeoPagos', 'tipo' => 'externa'],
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
        $rangos = [
            ['tributo_id' => null, 'nombre' => 'Temprana', 'dia_desde' => 0, 'dia_hasta' => 90, 'nivel' => 1, 'activo' => true],
            ['tributo_id' => null, 'nombre' => 'Inicial', 'dia_desde' => 91, 'dia_hasta' => 365, 'nivel' => 2, 'activo' => true],
            ['tributo_id' => null, 'nombre' => 'Tardía', 'dia_desde' => 366, 'dia_hasta' => null, 'nivel' => 3, 'activo' => true],
        ];

        foreach ($rangos as $rango) {
            RangoMora::firstOrCreate($rango);
        }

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

        // Nombres de demostracion: personas y razones sociales verosimiles de la
        // zona. No corresponden a contribuyentes reales de la Intendencia.
        $personas = [
            'Alvarez Sosa, Rodrigo', 'Barrios Cuello, Mariela', 'Methol Pereyra, Juan Ignacio',
            'Silveira Duarte, Alma', 'Caraballo Nunez, Walter', 'Estevez Rossi, Carolina',
            'Dominguez Olivera, Hector', 'Fagundez Lima, Natalia', 'Gimenez Artigas, Pablo',
            'Hernandez Viera, Lucia', 'Izaguirre Pose, Daniel', 'Jaureguiberry Soto, Valeria',
            'Larrosa Medina, Fernando', 'Machado Ferreira, Soledad', 'Nin Castro, Agustin',
            'Olivera Techera, Beatriz', 'Pintos Garcia, Ramiro', 'Quintana Mendez, Virginia',
            'Rodriguez Umpierrez, Sergio', 'Sanguinetti Lopez, Adriana', 'Tabarez Cruz, Milton',
            'Urruzola Diaz, Paula', 'Vazquez Correa, Leonardo', 'Zunino Balbi, Gabriela',
            'Acosta Freire, Nicolas', 'Benitez Mujica, Rosario', 'Cardozo Elizalde, Marcelo',
            'Delgado Sarmiento, Fatima', 'Echeverria Pons, Tomas', 'Ferrari Antunez, Mabel',
        ];
        $empresas = [
            'Molinos del Rio Santa Lucia S.A.', 'Transportes Delta Sur S.R.L.',
            'Agropecuaria Rincon del Pino S.A.', 'Panificadora La Estacion S.R.L.',
            'Metalurgica San Jose S.A.', 'Frigorifico Ruta 3 S.A.',
            'Distribuidora Ciudad del Plata S.R.L.', 'Tambo Las Violetas S.R.L.',
            'Constructora Mangrullo S.A.', 'Supermercados Libertad Centro S.R.L.',
            'Forestal Cerro Chato S.A.', 'Automotora Kiyu S.R.L.',
            'Cooperativa Agraria Rodriguez', 'Textiles Villa Maria S.A.',
            'Logistica Puerto Viejo S.R.L.', 'Hormigones del Oeste S.A.',
            'Vivero Costa Azul S.R.L.', 'Carpinteria Delta Norte S.R.L.',
            'Servicios Rurales Capurro S.A.', 'Avicola San Gregorio S.R.L.',
            'Estancia La Cantera S.A.', 'Taller Mecanico Progreso S.R.L.',
            'Comercial Playa Pascual S.A.', 'Lacteos Mal Abrigo S.R.L.',
            'Areneras del Santa Lucia S.A.', 'Garage Ituzaingo S.R.L.',
            'Inmobiliaria Plaza 33 S.R.L.', 'Granja Don Bosco S.A.',
            'Electricidad Rodo S.R.L.', 'Barraca Ecilda Paullier S.A.',
        ];

        // Demo Cartera
        for ($i = 1; $i <= 60; $i++) {
            $tipoPersona = ($i % 2 == 0) ? 'FISICA' : 'JURIDICA';
            $nombre = $tipoPersona === 'FISICA'
                ? $personas[intdiv($i - 1, 2) % count($personas)]
                : $empresas[intdiv($i - 1, 2) % count($empresas)];

            $contribuyente = Contribuyente::create([
                'codigo_contribuyente' => sprintf('%06d', 104200 + $i * 83),
                'nombre' => $nombre,
                'tipo_persona' => $tipoPersona,
                'estado' => 'activo'
            ]);

            $padrones = ['URBANO', 'RURAL', 'VEHICULO'];
            $padronTipo = $padrones[($i - 1) % count($padrones)];

            $tributosIds = Tributo::pluck('id')->toArray();
            $fuenteIds = Fuente::pluck('id')->toArray();

            $tributoId = $tributosIds[($i - 1) % count($tributosIds)];
            $fuenteId = $fuenteIds[($i - 1) % count($fuenteIds)];

            // El CM identifica al padron dentro de su fuente, no entre fuentes.
            $padron = Padron::create([
                'cm' => sprintf('48-%06d', 11407 + $i * 613),
                'contribuyente_id' => $contribuyente->id,
                'fuente_id' => $fuenteId,
                'pad_tipo' => $padronTipo,
                'estado' => 'activo'
            ]);

            $diasMora = ($i * 37) % 900;
            $rangoMora = RangoMora::where('dia_desde', '<=', $diasMora)
                ->where(function ($query) use ($diasMora) {
                    $query->where('dia_hasta', '>=', $diasMora)
                          ->orWhereNull('dia_hasta');
                })
                ->first();

            $importeVencido = round(14380 + (($i * 8123) % 486420) + ($i * 37) % 100 + 0.4 * (($i * 13) % 7), 2);
            $importeTotal = round($importeVencido * 1.1, 2);

            $deuda = Deuda::create([
                'padron_id' => $padron->id,
                'tributo_id' => $tributoId,
                'fuente_id' => $fuenteId,
                'estado' => 'vencida',
                'dias_mora' => $diasMora,
                'rango_mora_id' => $rangoMora->id,
                'importe_vencido' => $importeVencido,
                'importe_total' => $importeTotal,
                'fecha_primera_vencida' => now()->subDays($diasMora)
            ]);

            for ($n = 1; $n <= 2; $n++) {
                Factura::create([
                    'deuda_id' => $deuda->id,
                    'numero_factura' => sprintf('%04d-%06d', 2024 + $n, 318045 + $i * 29 + $n),
                    'fecha_emision' => now()->subDays($diasMora + 30),
                    'fecha_vencimiento' => now()->subDays($diasMora),
                    'importe' => $importeVencido / 2,
                    'saldo' => $importeVencido / 2,
                    'estado' => 'VENCIDA',
                    'posicion_secuencia' => $n
                ]);
            }

            if ($i % 3 != 0) {
                $fuentePadrones = Fuente::where('nombre', 'App Padrones')->first();
                $tipoContacto = ($i % 2 == 0) ? 'Llamada' : 'Email';
                $valor = ($tipoContacto === 'Llamada') ?
                    sprintf('+598 4%d %d %d', 34 + $i % 5, 200 + ($i * 7) % 790, 100 + ($i * 31) % 890) :
                    strtolower(str_replace([' ', ',', '.'], ['', '', ''], mb_substr($nombre, 0, 12))) . $i . '@correo.uy';

                Contacto::create([
                    'contribuyente_id' => $contribuyente->id,
                    'fuente_id' => $fuentePadrones->id,
                    'tipo' => $tipoContacto,
                    'valor' => $valor,
                    'principal' => true,
                    'estado' => 'activo',
                    'fecha_obtencion' => now()->subMonths(3)
                ]);
            }

            if ($i % 7 == 0) {
                Convenio::create([
                    'codigo' => sprintf('CV-2026-%04d', 1180 + $i * 7),
                    'contribuyente_id' => $contribuyente->id,
                    'estado' => 'vigente',
                    'fecha_inicio' => now()->subMonths(2)
                ]);
            }

            if ($i % 4 == 0) {
                $tipoAccion = TipoAccion::first();
                $canal = Canal::first();
                Accion::create([
                    'deuda_id' => $deuda->id,
                    'tipo_accion_id' => $tipoAccion->id,
                    'canal_id' => $canal->id,
                    'user_id' => $userAnalista->id,
                    'fecha_hora' => now()->subDays($i),
                    'resultado' => 'sin respuesta',
                    'hubo_respuesta' => false,
                    'estado' => 'REGISTRADA'
                ]);
            }
        }
    }
}
