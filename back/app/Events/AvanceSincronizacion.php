<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class AvanceSincronizacion implements ShouldBroadcastNow
{
    public function __construct(public array $ejecucion) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('sincronizacion')];
    }

    public function broadcastAs(): string
    {
        return 'sincronizacion.actualizada';
    }

    public function broadcastWith(): array
    {
        return ['ejecucion' => $this->ejecucion];
    }
}
