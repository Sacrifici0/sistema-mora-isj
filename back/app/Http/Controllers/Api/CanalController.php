<?php

namespace App\Http\Controllers\Api;

use App\Models\Canal;
use App\Models\TipoAccion;
use App\Services\Acciones\TipoAccionService;
use App\Services\Auditoria\Auditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CanalController
{
    private const CAMPOS = ['id', 'nombre', 'activo'];

    public function __construct(private readonly Auditor $auditor) {}

    public function index(): JsonResponse
    {
        return response()->json(Canal::orderBy('nombre')->get(self::CAMPOS));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request);

        return DB::transaction(function () use ($datos) {
            $canal = Canal::create(['nombre' => $datos['nombre'], 'activo' => true]);
            $this->auditor->registrar(Auditor::CREAR, 'canal', $canal->id, null, $canal->only(self::CAMPOS));

            return response()->json($canal->only(self::CAMPOS), 201);
        });
    }

    public function update(Request $request, Canal $canal, TipoAccionService $tipos): JsonResponse
    {
        $datos = $this->validar($request, $canal);

        return DB::transaction(function () use ($datos, $canal, $tipos) {
            $canal = Canal::lockForUpdate()->findOrFail($canal->id);
            if ($canal->activo && array_key_exists('activo', $datos) && ! $datos['activo']) {
                $acciones = TipoAccion::where('estado', 'activo')->whereHas('configuraciones', fn ($q) => $q
                    ->where('canal_id', $canal->id)->where('habilitado', true)
                    ->whereIn('rango_mora_id', $tipos->rangosEditables()))->orderBy('nombre')->pluck('nombre');
                if ($acciones->isNotEmpty()) {
                    throw ValidationException::withMessages(['activo' => 'Antes de desactivar este canal, cambiá su asignación en Tipos de acción: '.$acciones->join(', ').'.']);
                }
            }
            $antes = $canal->only(self::CAMPOS);
            $canal->update($datos);
            if ($canal->wasChanged(['nombre', 'activo'])) {
                $this->auditor->registrar(Auditor::ACTUALIZAR, 'canal', $canal->id, $antes, $canal->only(self::CAMPOS));
            }

            return response()->json($canal->only(self::CAMPOS));
        });
    }

    private function validar(Request $request, ?Canal $canal = null): array
    {
        $datos = $request->validate([
            'nombre' => [$canal ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'activo' => $canal ? ['sometimes', 'required', 'boolean'] : ['prohibited'],
        ], [
            'nombre.required' => 'Ingresá un nombre para el canal.',
            'nombre.string' => 'El nombre debe ser texto.',
            'nombre.max' => 'El nombre no puede superar los 255 caracteres.',
            'activo.*' => 'El estado del canal no es válido.',
        ]);
        if (isset($datos['nombre']) && Canal::whereRaw('lower(nombre) = lower(?)', [$datos['nombre']])
            ->when($canal, fn ($q) => $q->whereKeyNot($canal->id))->exists()) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un canal con ese nombre.']);
        }

        return $datos;
    }
}
