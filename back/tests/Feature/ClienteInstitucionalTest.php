<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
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

    private function paginaPendientes(array $cms, int $pagina, int $total, int $porPagina = 2): array
    {
        $ultima = max(1, (int) ceil($total / $porPagina));

        return ['data' => array_map(fn ($cm) => ['CM' => $cm], $cms), 'meta' => [
            'total' => $total, 'current_page' => $pagina, 'per_page' => $porPagina,
            'last_page' => $ultima, 'has_more' => $pagina < $ultima,
        ]];
    }

    public function test_cambio_de_total_entre_paginas_se_informa_y_no_aborta(): void
    {
        Http::fakeSequence()
            ->push($this->paginaPendientes([9, 8], 1, 4))
            ->push($this->paginaPendientes([7, 6], 2, 5))
            ->push($this->paginaPendientes([5], 3, 5));
        $cambios = [];

        $paginas = iterator_to_array(app(ClienteInstitucional::class)->pendientesParaImportar('SUCIVE', null, 2,
            function (int $anterior, int $nuevo, int $pagina) use (&$cambios) {
                $cambios[] = [$anterior, $nuevo, $pagina];
            }), false);

        $this->assertSame([[4, 5, 2]], $cambios);
        $this->assertCount(3, $paginas);
        Http::assertSentCount(3);
    }

    public function test_cambio_de_total_sin_callback_sigue_abortando(): void
    {
        Http::fakeSequence()
            ->push($this->paginaPendientes([9, 8], 1, 4))
            ->push($this->paginaPendientes([7, 6], 2, 5));
        $this->expectException(\UnexpectedValueException::class);

        iterator_to_array(app(ClienteInstitucional::class)->pendientesParaImportar('SUCIVE', null, 2));
    }

    public function test_reintenta_con_espera_creciente_ante_502_503_504_pero_no_ante_500(): void
    {
        Sleep::fake();
        Http::fakeSequence()->push('', 503)->push('', 504)->push(['data' => [['CM' => 1]]])->push('', 500)->push(['data' => []]);
        $this->assertSame([['CM' => 1]], app(ClienteInstitucional::class)->get('facturas/pendientes'));
        Sleep::assertSequence([Sleep::for(1000)->milliseconds(), Sleep::for(2000)->milliseconds()]);

        $this->expectException(RequestException::class);
        app(ClienteInstitucional::class)->get('facturas/pendientes');
    }
}
