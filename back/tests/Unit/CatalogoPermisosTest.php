<?php

namespace Tests\Unit;

use App\Services\Seguridad\CatalogoPermisos;
use PHPUnit\Framework\TestCase;

class CatalogoPermisosTest extends TestCase
{
    public function test_protegidos_y_editables_estan_en_el_catalogo(): void
    {
        $catalogo = CatalogoPermisos::todos();

        foreach ([...array_keys(CatalogoPermisos::PROTEGIDOS), ...array_keys(CatalogoPermisos::EDITABLES)] as $permiso) {
            $this->assertArrayHasKey($permiso, $catalogo);
        }
    }

    public function test_incluye_ver_cartera_con_descripcion(): void
    {
        $this->assertNotEmpty(CatalogoPermisos::todos()['ver_cartera'] ?? null);
    }
}
