<?php

namespace App\Services\Padrones;

use App\Models\Padron;
use App\Services\Cartera\MoraActual;
use Illuminate\Pagination\LengthAwarePaginator;

class PadronService
{
    public function __construct(private readonly MoraActual $mora) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Padron::query()
            ->with('contribuyente')
            ->withCount('deudas');

        if (($filtros['q'] ?? '') !== '') {
            $patron = '%' . $filtros['q'] . '%';

            $query->where(function ($q) use ($patron) {
                $q->where('cm', 'ILIKE', $patron)
                    ->orWhereHas('contribuyente', function ($c) use ($patron) {
                        $c->where('nombre', 'ILIKE', $patron)
                            ->orWhere('codigo_contribuyente', 'ILIKE', $patron);
                    });
            });
        }

        if (!empty($filtros['contribuyente_id'])) {
            $query->where(
                'contribuyente_id',
                $filtros['contribuyente_id']
            );
        }

        if (!empty($filtros['pad_tipo'])) {
            $query->where('pad_tipo', $filtros['pad_tipo']);
        }

        if (isset($filtros['con_gestion'])) {
            if ($filtros['con_gestion']) {
                $query->has('deudas.acciones');
            } else {
                $query->doesntHave('deudas.acciones');
            }
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        return $query
            ->orderBy('cm')
            ->orderBy('id')
            ->paginate($filtros['per_page'] ?? 25);
    }

    public function obtener(Padron $padron): Padron
    {
        return $padron->load(['contribuyente', ...$this->relacionesDeDetalle()]);
    }

    public function relacionesDeDetalle(): array
    {
        return [
            'deudas' => fn ($query) => $this->mora->proyectar($query->getQuery()),
            'deudas.tributo',
            'deudas.fuente',
            'deudas.rangoMora',
        ];
    }
}
