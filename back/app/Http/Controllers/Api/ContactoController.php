<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contacto;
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

    public function index(string $ambito, int $entidad)
    {
        [$campo, $modelo] = $this->contexto($ambito, $entidad);

        $consulta = Contacto::where($campo, $modelo->id);
        if ($campo === 'padron_id') {
            $consulta->orWhereHas('origenes', fn ($q) => $q->where('padron_id', $modelo->id));
        }

        return response()->json($consulta->with(['fuente:id,nombre', 'origenes.fuente:id,nombre', 'origenes.padron:id,cm'])->orderBy('id')->get());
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

    public function destroy(Contacto $contacto)
    {
        DB::transaction(function () use ($contacto) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $contacto = Contacto::lockForUpdate()->findOrFail($contacto->id);
            if ($contacto->estado !== 'activo') {
                return;
            }
            $antes = $contacto->toArray();
            $contacto->fill(['estado' => 'baja', 'fecha_baja' => now(), 'principal' => false,
                'motivo_baja' => 'Eliminado por el usuario.', 'modificado_manualmente' => true])->save();
            app(Auditor::class)->registrar(Auditor::ELIMINAR, 'contactos', $contacto->id, $antes, $contacto->toArray());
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
