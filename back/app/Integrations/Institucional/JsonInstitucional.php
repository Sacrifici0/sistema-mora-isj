<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

/** Ordena objetos sin convertir los tokens numéricos a float ni confundir objetos con listas. */
final class JsonInstitucional
{
    private array $tokens;

    private int $posicion = 0;

    private array $filas = [];

    private function __construct(string $json)
    {
        // Valida la sintaxis; el resultado convertido no se usa como evidencia.
        json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        preg_match_all('/"(?:[^"\\\\]|\\\\.)*"|-?\d+(?:\.\d+)?(?:[eE][+\-]?\d+)?|true|false|null|[{}\[\]:,]/s', $json, $tokens);
        $this->tokens = $tokens[0];
    }

    public static function canonicalizar(string $json): string
    {
        return (new self($json))->valor();
    }

    /** @return list<string> JSON canónico de cada registro de data, incluidos los rechazados. */
    public static function filas(string $json): array
    {
        $lector = new self($json);
        $lector->valor([]);

        return $lector->filas;
    }

    private function valor(?array $ruta = null): string
    {
        $token = $this->tokens[$this->posicion++];
        if ($token === '{') {
            $campos = [];
            while ($this->tokens[$this->posicion] !== '}') {
                $clave = json_decode($this->tokens[$this->posicion++], true, 512, JSON_THROW_ON_ERROR);
                $this->posicion++; // Dos puntos.
                $valor = $this->valor($ruta === null ? null : [...$ruta, $clave]);
                $claveJson = json_encode($clave, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $campos[] = ['clave' => $claveJson, 'json' => $claveJson.':'.$valor];
                if ($this->tokens[$this->posicion] !== ',') {
                    break;
                }
                $this->posicion++;
            }
            $this->posicion++;
            // Orden estable: incluso las claves repetidas conservan toda su evidencia y su orden relativo.
            usort($campos, fn ($a, $b) => strcmp($a['clave'], $b['clave']));

            return '{'.implode(',', array_column($campos, 'json')).'}';
        }
        if ($token === '[') {
            $elementos = [];
            while ($this->tokens[$this->posicion] !== ']') {
                $elementos[] = $this->valor();
                if ($this->tokens[$this->posicion] !== ',') {
                    break;
                }
                $this->posicion++;
            }
            $this->posicion++;
            if ($ruta === ['data']) {
                $this->filas = $elementos;
            }

            return '['.implode(',', $elementos).']';
        }
        if (str_starts_with($token, '"')) {
            return json_encode(json_decode($token, true, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        // Conserva también la representación decimal/exponencial recibida.
        return $token;
    }
}
