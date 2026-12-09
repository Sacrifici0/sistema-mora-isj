<?php

namespace App\Services\Contribuyentes;

use App\Models\Contribuyente;
use App\Services\Padrones\PadronService;
use Illuminate\Pagination\LengthAwarePaginator;

class ContribuyenteService
{
    public function __construct(private readonly PadronService $padrones) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Contribuyente::query()
            ->withCount('padrones');

        if (!empty($filtros['q'])) {
            $patron = '%' . $filtros['q'] . '%';

            $query->where(function ($q) use ($patron) {
                $q->where('nombre', 'ILIKE', $patron)
                    ->orWhere('codigo_contribuyente', 'ILIKE', $patron)
                    ->orWhere('documento', 'ILIKE', $patron);
            });
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        return $query
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate($filtros['per_page'] ?? 25);
    }

    public function obtener(Contribuyente $contribuyente): Contribuyente
    {
        return $contribuyente->load([
            'padrones' => fn ($query) => $query->with($this->padrones->relacionesDeDetalle()),
        ]);
    }
}
