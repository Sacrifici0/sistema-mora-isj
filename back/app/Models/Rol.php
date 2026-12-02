<?php

namespace App\Models;

use App\Services\Seguridad\CatalogoPermisos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends Model
{
    protected $table = 'roles';

    protected $guarded = [];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'rol_user');
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso');
    }

    public function permisosEfectivos(): array
    {
        $asignados = $this->permisos->pluck('nombre')->all();
        if ($this->nombre === CatalogoPermisos::ADMINISTRADOR) {
            return array_values(array_unique([...array_keys(CatalogoPermisos::todos()), ...$asignados]));
        }

        return array_values(array_diff($asignados, array_keys(CatalogoPermisos::PROTEGIDOS)));
    }
}
