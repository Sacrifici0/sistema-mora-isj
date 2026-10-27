<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class AvanceCobros implements ShouldBroadcastNow
{
    public function __construct(public array $ejecucion, public int $fragmento = 0, public int $fragmentos = 1) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('sincronizacion')];
    }

    public function broadcastAs(): string
    {
        return 'cobros.actualizados';
    }

    public function broadcastWith(): array
    {
        return ['ejecucion' => $this->ejecucion, 'fragmento' => $this->fragmento, 'fragmentos' => $this->fragmentos];
    }
}
