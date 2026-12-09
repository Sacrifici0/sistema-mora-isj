<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contacto;
use App\Models\Auditoria;
use App\Models\Contribuyente;
use App\Models\Padron;
use App\Services\Auditoria\Auditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContactoController extends Controller
{
    private function contexto(string $ambito, int $entidad): array
    {
        if ($ambito === 'padrones') {
            return ['padron_id', Padron::findOrFail($entidad)];
        }

        return ['contribuyente_id', Contribuyente::findOrFail($entidad)];
    }

    public function index(Request $request, string $ambito, int $entidad)
    {
        [$campo, $modelo] = $this->contexto($ambito, $entidad);

        $consulta = Contacto::where($campo, $modelo->id);
        if ($campo === 'padron_id') {
            $consulta->orWhereHas('origenes', fn ($q) => $q->where('padron_id', $modelo->id));
        } elseif ($request->boolean('incluir_padrones')) {
            $padrones = $modelo->padrones()->select('id');
            $consulta->orWhereIn('padron_id', $padrones->getQuery())
                ->orWhereHas('origenes', fn ($q) => $q->whereIn('padron_id', $padrones->getQuery()))
                ->with('padron:id,cm');
        }

        return response()->json($consulta->with(['fuente:id,nombre', 'origenes.fuente:id,nombre', 'origenes.padron:id,cm'])->orderBy('id')->get());
    }

    public function historial(Contribuyente $contribuyente)
    {
        $contactos = $contribuyente->contactos()->orderBy('id')->get();
        $eventos = Auditoria::where('entidad', 'contactos')->whereIn('entidad_id', $contactos->modelKeys())
            ->where('resultado', Auditor::EXITOSA)->whereIn('tipo_operacion', [Auditor::CREAR, Auditor::ACTUALIZAR, Auditor::ELIMINAR])
            ->with('usuario:id,name')->orderBy('id')->get()->groupBy('entidad_id');

        return response()->json($contactos->map(function ($c) use ($eventos) {
            $historial = $eventos->get($c->id, collect());
            $alta = $historial->firstWhere('tipo_operacion', Auditor::CREAR);
            return [
                'id' => $c->id, 'valor' => $c->valor, 'estado' => $c->estado,
                'creador' => $alta?->usuario?->name ?? (!$alta && $c->clave_institucional ? 'Importado' : 'Creador no registrado'),
                'eventos' => $historial->map(function ($a) {
                    $baja = $a->tipo_operacion === Auditor::ELIMINAR || $a->accion === 'Dar de baja contacto';
                    return ['id' => $a->id, 'fecha' => $a->fecha_hora, 'responsable' => $a->usuario?->name ?? ($a->fuente === 'SISTEMA' ? 'Sistema' : 'Responsable no registrado'),
                        'accion' => $baja ? 'Baja' : ($a->tipo_operacion === Auditor::CREAR ? 'Alta' : ($a->accion === 'Reactivar contacto' ? 'Reactivación' : 'Edición')),
                        'motivo' => $baja ? ($a->valores_despues['motivo_baja'] ?? null) : null];
                })->values(),
            ];
        }))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, string $ambito, int $entidad)
    {
        [$campo, $modelo] = $this->contexto($ambito, $entidad);
        $datos = $this->validar($request);
        $this->validarTitularidad($datos);
        $contacto = DB::transaction(function () use ($campo, $modelo, $datos) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $this->sinDuplicados($campo, $modelo->id, $datos);
            $contacto = Contacto::create([
                ...$datos, $campo => $modelo->id, 'modificado_manualmente' => true, 'fecha_obtencion' => now(),
            ]);
            app(Auditor::class)->registrar(Auditor::CREAR, 'contactos', $contacto->id, despues: $contacto->toArray());

            return $contacto;
        });

        return response()->json($contacto->load('fuente:id,nombre'), 201);
    }

    public function update(Request $request, Contacto $contacto)
    {
        $datos = $this->validar($request);

        return DB::transaction(function () use ($contacto, $datos) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $contacto = Contacto::lockForUpdate()->findOrFail($contacto->id);
            abort_if($contacto->estado !== 'activo', 422, 'No se puede editar un contacto dado de baja.');
            $this->validarTitularidad($datos, $contacto);
            $campo = $contacto->padron_id ? 'padron_id' : 'contribuyente_id';
            $this->sinDuplicados($campo, $contacto->$campo, $datos, $contacto->id);
            $antes = $contacto->toArray();
            $contacto->fill([...$datos, 'modificado_manualmente' => true])->save();
            app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'contactos', $contacto->id, $antes, $contacto->toArray());

            return response()->json($contacto->load('fuente:id,nombre'));
        });
    }

    public function destroy(Request $request, Contacto $contacto)
    {
        $motivo = $request->validate(['motivo_baja' => 'required|string|max:255'], [
            'motivo_baja.required' => 'Indicá el motivo de la baja.',
            'motivo_baja.string' => 'El motivo debe ser un texto.',
            'motivo_baja.max' => 'El motivo no puede superar los 255 caracteres.',
        ])['motivo_baja'];
        DB::transaction(function () use ($contacto, $motivo) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $contacto = Contacto::lockForUpdate()->findOrFail($contacto->id);
            if ($contacto->estado !== 'activo') {
                return;
            }
            $antes = $contacto->toArray();
            $contacto->fill(['estado' => 'baja', 'fecha_baja' => now(), 'principal' => false,
                'motivo_baja' => $motivo, 'modificado_manualmente' => true])->save();
            app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'contactos', $contacto->id, $antes, $contacto->toArray(), accion: 'Dar de baja contacto');
        });

        return response()->noContent();
    }

    public function reactivar(Contacto $contacto)
    {
        DB::transaction(function () use ($contacto) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $contacto = Contacto::lockForUpdate()->findOrFail($contacto->id);
            if ($contacto->estado === 'activo') {
                return;
            }
            abort_unless($contacto->estado === 'baja', 422, 'El contacto no está dado de baja.');
            if ($contacto->contribuyente_id) {
                $this->sinDuplicados('contribuyente_id', $contacto->contribuyente_id, $contacto->toArray(), $contacto->id);
            }
            foreach ($contacto->origenes()->pluck('padron_id')->push($contacto->padron_id)->filter()->unique() as $padronId) {
                $this->sinDuplicados('padron_id', $padronId, $contacto->toArray(), $contacto->id);
            }
            $antes = $contacto->toArray();
            $contacto->fill(['estado' => 'activo', 'principal' => false, 'fecha_baja' => null, 'motivo_baja' => null, 'modificado_manualmente' => true])->save();
            app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'contactos', $contacto->id, $antes, $contacto->toArray(), accion: 'Reactivar contacto');
        });

        return response()->noContent();
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['Celular', 'TelefonoLinea', 'Llamada', 'SMS', 'WhatsApp', 'Email', 'Carta'])],
            'valor' => ['required', 'string', 'max:255'],
            'principal' => ['sometimes', 'boolean'],
            'pertenece_a_tercero' => ['sometimes', 'boolean'],
            'titular_descripcion' => ['nullable', 'string', 'max:255'],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser un texto.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'in' => 'El tipo de contacto no es válido.',
            'boolean' => 'El campo :attribute debe indicar sí o no.',
        ]);
        $datos['valor'] = trim($datos['valor']);
        if ($datos['valor'] === ''
            || ($datos['tipo'] === 'Email' && ! filter_var($datos['valor'], FILTER_VALIDATE_EMAIL))
            || (in_array($datos['tipo'], ['Celular', 'TelefonoLinea', 'Llamada', 'SMS', 'WhatsApp'], true) && ! Contacto::telefonoValido($datos['valor']))) {
            throw ValidationException::withMessages(['valor' => 'Ingresá un teléfono o correo válido para el tipo seleccionado.']);
        }

        return $datos;
    }

    private function validarTitularidad(array $datos, ?Contacto $actual = null): void
    {
        if (($datos['principal'] ?? $actual?->principal) && ($datos['pertenece_a_tercero'] ?? $actual?->pertenece_a_tercero)) {
            throw ValidationException::withMessages(['principal' => 'Un contacto de un tercero no puede ser el contacto principal.']);
        }
    }

    private function sinDuplicados(string $campo, int $id, array $datos, ?int $excepto = null): void
    {
        $duplicado = Contacto::where(function ($q) use ($campo, $id) {
            $q->where($campo, $id);
            if ($campo === 'padron_id') {
                $q->orWhereHas('origenes', fn ($q) => $q->where('padron_id', $id));
            }
        })->where('estado', 'activo')->where('tipo', $datos['tipo'])
            ->when($excepto, fn ($q) => $q->where('id', '<>', $excepto))->get()
            ->contains(fn ($c) => Contacto::normalizar($c->tipo, $c->valor) === Contacto::normalizar($datos['tipo'], $datos['valor']));
        if ($duplicado) {
            throw ValidationException::withMessages(['valor' => 'Ya existe un contacto activo con ese valor.']);
        }
    }
}
