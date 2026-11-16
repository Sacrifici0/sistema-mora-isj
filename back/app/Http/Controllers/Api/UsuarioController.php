<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UsuarioRequest;
use App\Http\Requests\UsuariosIndexRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Rol;
use App\Models\User;
use App\Services\Seguridad\UsuariosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UsuarioController extends Controller
{
    public function __construct(private readonly UsuariosService $servicio) {}

    public function index(UsuariosIndexRequest $request): AnonymousResourceCollection
    {
        $datos = $request->validated();
        $consulta = User::with('roles')->orderBy('name')->orderBy('id');
        if (! empty($datos['q'])) {
            $busqueda = '%'.addcslashes($datos['q'], '%_\\').'%';
            $consulta->where(fn ($q) => $q->where('name', 'ilike', $busqueda)->orWhere('email', 'ilike', $busqueda));
        }
        if (! empty($datos['estado'])) {
            $consulta->where('estado', $datos['estado']);
        }
        if (! empty($datos['rol_id'])) {
            $consulta->whereHas('roles', fn ($q) => $q->where('roles.id', $datos['rol_id']));
        }

        return UsuarioResource::collection($consulta->paginate($datos['per_page'] ?? 25)->withQueryString());
    }

    public function roles(): JsonResponse
    {
        return response()->json(['data' => Rol::whereIn('nombre', UsuarioRequest::ROLES)->orderBy('nombre')->get(['id', 'nombre', 'descripcion'])]);
    }

    public function show(User $usuario): UsuarioResource
    {
        return new UsuarioResource($usuario->load('roles'));
    }

    public function store(UsuarioRequest $request): JsonResponse
    {
        return (new UsuarioResource($this->servicio->guardar($request->user(), null, $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function update(UsuarioRequest $request, User $usuario): UsuarioResource
    {
        return new UsuarioResource($this->servicio->guardar($request->user(), $usuario->id, $request->validated()));
    }

    public function estado(UsuarioRequest $request, User $usuario): UsuarioResource
    {
        return new UsuarioResource($this->servicio->estado($request->user(), $usuario->id, $request->validated('estado')));
    }

    public function password(UsuarioRequest $request, User $usuario): UsuarioResource
    {
        return new UsuarioResource($this->servicio->restablecerPassword($request->user(), $usuario->id, $request->validated('password')));
    }
}
