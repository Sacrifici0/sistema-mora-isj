<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ClienteInstitucionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
        ]);
        Http::preventStrayRequests();
    }

    public function test_paginas_avanza_mientras_has_more_sea_true(): void
    {
        Http::fakeSequence()
            ->push(['data' => [['CM' => 1], ['CM' => 2]], 'meta' => ['has_more' => true]])
            ->push(['data' => [['CM' => 3], ['CM' => 4]], 'meta' => ['has_more' => true]])
            ->push(['data' => [['CM' => 5]], 'meta' => ['has_more' => false]]);

        $paginas = iterator_to_array(app(ClienteInstitucional::class)->paginas('sucive/facturas/pendientes', ['convenio' => 'NO'], 2), false);

        $this->assertSame([[['CM' => 1], ['CM' => 2]], [['CM' => 3], ['CM' => 4]], [['CM' => 5]]], $paginas);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request['page'] == 3 && $request['per_page'] == 2
            && $request['include_total'] == 0 && $request['convenio'] === 'NO'
            && str_starts_with($request->url(), 'https://institucional.test/api/v1/utec/sucive/facturas/pendientes'));
    }

    public function test_paginas_corta_si_falta_meta(): void
    {
        Http::fake(['*' => Http::response(['data' => [['CM' => 1]]])]);

        $paginas = iterator_to_array(app(ClienteInstitucional::class)->paginas('facturas/pendientes'), false);

        $this->assertCount(1, $paginas);
        Http::assertSentCount(1);
    }

    public function test_paginas_se_detiene_en_el_tope_de_seguridad(): void
    {
        Http::fake(['*' => Http::response(['data' => [], 'meta' => ['has_more' => true]])]);
        $this->expectException(RuntimeException::class);

        foreach (app(ClienteInstitucional::class)->paginas('facturas/pendientes') as $pagina) {
            // Consumir hasta el tope.
        }
    }
}
