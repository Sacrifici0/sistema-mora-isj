<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Contacto;
use App\Models\ContactoInstitucional;
use App\Models\Padron;

final class ContactosPendiente
{
    public function guardar(Padron $padron, array $fila, ?int $personaId, array &$incidencias): bool
    {
        $cambio = false;
        foreach (['TELEFONO' => 'Llamada', 'EMAIL' => 'Email'] as $campo => $tipo) {
            $valor = $fila[$campo] ?? null;
            if ($valor === null || (is_string($valor) && trim($valor) === '')) {
                continue;
            }
            if ((! is_string($valor) && ! is_int($valor)) || mb_strlen((string) $valor) > 255
                || ($tipo === 'Email' && ! filter_var($valor, FILTER_VALIDATE_EMAIL))
                || ($tipo === 'Llamada' && ! Contacto::telefonoValido((string) $valor))) {
                $incidencias[] = "El campo {$campo} no contiene un contacto válido; se conserva en el JSON.";

                continue;
            }
            $normalizado = Contacto::normalizar($tipo, (string) $valor);
            $clave = hash('sha256', $tipo.':'.$normalizado);
            $referencia = ContactoInstitucional::where('padron_id', $padron->id)
                ->where('fuente_id', $padron->fuente_id)->where('clave', $clave)->first();
            $contacto = $referencia?->contacto;
            if ($contacto) {
                // Ni una baja ni una corrección manual pueden ser deshechas por la API.
                if ($contacto->clave_institucional !== null && ! $contacto->modificado_manualmente && $contacto->estado === 'activo') {
                    $contacto->contribuyente_id = $personaId;
                    $contacto->titular_descripcion = $fila['PERSONA'] ?? null;
                    $cambio = $contacto->isDirty() || $cambio;
                    $contacto->save();
                }

                continue;
            }
            $existente = Contacto::query()->where(function ($q) use ($padron, $personaId) {
                $q->where('padron_id', $padron->id);
                if ($personaId !== null) {
                    $q->orWhere(fn ($q) => $q->whereNull('padron_id')->where('contribuyente_id', $personaId));
                }
            })->where('tipo', $tipo)->get()->first(fn ($c) => Contacto::normalizar($tipo, $c->valor) === $normalizado);
            if ($existente) {
                $this->referenciar($existente, $padron, $clave, $fila);
                $cambio = true;

                continue;
            }
            $contacto = $padron->contactos()->create([
                'fuente_id' => $padron->fuente_id, 'contribuyente_id' => $personaId,
                'tipo' => $tipo, 'valor' => trim((string) $valor), 'clave_institucional' => $clave,
                'titular_descripcion' => $fila['PERSONA'] ?? null, 'fecha_obtencion' => now(),
            ]);
            $this->referenciar($contacto, $padron, $clave, $fila);
            $cambio = true;
        }

        return $cambio;
    }

    private function referenciar(Contacto $contacto, Padron $padron, string $clave, array $fila): void
    {
        $contacto->origenes()->create([
            'padron_id' => $padron->id, 'fuente_id' => $padron->fuente_id, 'clave' => $clave,
            'persona_informada' => $fila['PERSONA'] ?? null,
        ]);
    }
}
