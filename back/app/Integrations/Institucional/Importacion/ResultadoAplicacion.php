<?php

declare(strict_types=1);

namespace App\Integrations\Institucional\Importacion;

/** Qué hizo un importador con un registro y dónde quedó. */
final readonly class ResultadoAplicacion
{
    public function __construct(
        public bool $creado,
        public ?string $entidad = null,
        public ?int $entidadId = null,
    ) {}

    public static function creado(?string $entidad = null, ?int $entidadId = null): self
    {
        return new self(true, $entidad, $entidadId);
    }

    public static function actualizado(?string $entidad = null, ?int $entidadId = null): self
    {
        return new self(false, $entidad, $entidadId);
    }
}
