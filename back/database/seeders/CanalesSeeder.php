<?php

namespace Database\Seeders;

use App\Models\Canal;
use Illuminate\Database\Seeder;

class CanalesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['SMS', 'WhatsApp', 'Email', 'Carta', 'Llamada'] as $nombre) {
            Canal::whereRaw('lower(nombre) = lower(?)', [$nombre])->firstOrCreate([], ['nombre' => $nombre]);
        }
    }
}
