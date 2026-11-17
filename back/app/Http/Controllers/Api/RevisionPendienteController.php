<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Cartera\ResolverDeuda;
use App\Services\Sincronizacion\ConsultasRevision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RevisionPendienteController extends Controller
{
    public function consultar(Request $request, int $revision, ConsultasRevision $consultas)
    {
        abort_unless(DB::table('revisiones_pendientes')->where('id', $revision)->exists(), 404);
        $id = $consultas->solicitar($revision, $request->user()->id);

        return response()->json(['message' => 'Consulta de cobros encolada.', 'consulta_id' => $id], 202);
    }

    public function confirmar(Request $request, int $revision, ResolverDeuda $resolver)
    {
        $datos = $request->validate([
            'observacion_cobro_id' => 'required|integer|min:1',
            'verificado_en_origen' => 'required|accepted',
            'observaciones' => 'required|string|max:2000',
        ], ['verificado_en_origen.accepted' => 'Debés revisar la ausencia y los cobros asociados antes de confirmar la deuda como pagada.'], [
            'observacion_cobro_id' => 'cobro utilizado como evidencia', 'verificado_en_origen' => 'confirmación de la revisión',
            'observaciones' => 'observaciones de la revisión',
        ]);
        $id = $resolver->confirmar($revision, $datos['observacion_cobro_id'], $datos['observaciones'], $request->user());

        return response()->json(['message' => 'Deuda confirmada como pagada.', 'confirmacion_id' => $id]);
    }

    public function revertir(Request $request, int $confirmacion, ResolverDeuda $resolver)
    {
        $datos = $request->validate(['motivo' => 'required|string|max:2000']);
        $resolver->revertir($confirmacion, $datos['motivo'], $request->user());

        return response()->json(['message' => 'Confirmación revertida. La deuda volvió a la cartera activa.']);
    }
}
