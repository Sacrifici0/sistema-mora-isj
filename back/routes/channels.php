<?php

use Illuminate\Support\Facades\Broadcast;
use App\Services\Sincronizacion\EjecucionesSincronizacion;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('sincronizacion', fn ($user) => EjecucionesSincronizacion::puedeVer($user));
