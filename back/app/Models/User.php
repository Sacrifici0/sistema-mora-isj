<?php

namespace App\Models;

use App\Services\Seguridad\CatalogoPermisos;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    protected $attributes = [
        'estado' => 'activo',
        'debe_cambiar_password' => false,
        'version_sesion' => 0,
    ];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'estado',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'ultimo_acceso' => 'datetime',
            'debe_cambiar_password' => 'boolean',
            'version_sesion' => 'integer',
        ];
    }

    /** @return BelongsToMany<Rol, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_user');
    }

    public function tienePermiso(string $permiso): bool
    {
        // Estas capacidades nunca se delegan mediante la matriz de permisos.
        if (array_key_exists($permiso, CatalogoPermisos::PROTEGIDOS)) {
            return $this->roles()->where('nombre', CatalogoPermisos::ADMINISTRADOR)->exists();
        }

        return $this->roles()
            ->whereHas('permisos', fn ($q) => $q->where('nombre', $permiso))
            ->exists();
    }
}
