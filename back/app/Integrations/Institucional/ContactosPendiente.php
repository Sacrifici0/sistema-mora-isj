<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Accion;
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
            $anterior = $referencia?->contacto;
            if ($anterior && ($anterior->modificado_manualmente || $anterior->estado !== 'activo' || ! $anterior->clave_institucional)) {
                // La sincronización no revierte correcciones ni bajas.
                continue;
            }
            $unicoOrigen = false;
            if ($anterior && $anterior->contribuyente_id === $personaId) {
                $contacto = $anterior;
            } else {
                $contacto = $this->buscarContacto($padron, $personaId, $tipo, $normalizado, $clave, $anterior?->id);
                // Un origen que cambia de titular no puede reasignar los demás orígenes.
                $unicoOrigen = $anterior && ! $anterior->origenes()->where('id', '<>', $referencia->id)->exists();
                if (! $contacto && $unicoOrigen) {
                    $contacto = $anterior;
                    $contacto->contribuyente_id = $personaId;
                    $contacto->padron_id = $personaId === null ? $padron->id : null;
                    $contacto->titular_descripcion = $fila['PERSONA'] ?? null;
                }
            }
            $contacto ??= new Contacto([
                'fuente_id' => $padron->fuente_id, 'contribuyente_id' => $personaId,
                'padron_id' => $personaId === null ? $padron->id : null,
                'tipo' => $tipo, 'valor' => trim((string) $valor), 'clave_institucional' => $clave,
                'fecha_obtencion' => now(),
            ]);
            if (! $contacto->exists || ($contacto === $anterior && $contacto->titular_descripcion === null)) {
                $contacto->titular_descripcion = $fila['PERSONA'] ?? null;
            }
            if ($contacto->isDirty()) {
                $contacto->save();
                $cambio = true;
            }
            $origen = $referencia ?? new ContactoInstitucional([
                'padron_id' => $padron->id, 'fuente_id' => $padron->fuente_id, 'clave' => $clave,
            ]);
            $origen->fill(['contacto_id' => $contacto->id, 'persona_informada' => $fila['PERSONA'] ?? null]);
            if ($origen->isDirty()) {
                $origen->save();
                $cambio = true;
            }
            if ($anterior && $anterior->id !== $contacto->id && $unicoOrigen) {
                Accion::withoutTimestamps(fn () => Accion::query()->where('contacto_id', $anterior->id)
                    ->update(['contacto_id' => $contacto->id]));
                $anterior->delete();
            }
        }

        return $cambio;
    }

    private function buscarContacto(Padron $padron, ?int $personaId, string $tipo, string $normalizado, string $clave, ?int $excepto): ?Contacto
    {
        $contactos = Contacto::where(function ($q) use ($personaId, $padron) {
            // También se conserva el contacto local cargado manualmente en este padrón.
            $q->where(fn ($p) => $p->whereNull('contribuyente_id')->where('padron_id', $padron->id));
            if ($personaId !== null) {
                $q->orWhere('contribuyente_id', $personaId);
            }
        })->where(fn ($q) => $q->where('tipo', $tipo)->orWhere('clave_institucional', $clave))
            ->when($excepto !== null, fn ($q) => $q->where('id', '<>', $excepto))
            ->orderByRaw('contribuyente_id IS NULL')->orderBy('estado')->orderBy('id')->get();

        return $contactos->first(fn ($c) => $c->clave_institucional === $clave
            || ($c->tipo === $tipo && Contacto::normalizar($tipo, $c->valor) === $normalizado));
    }
}
