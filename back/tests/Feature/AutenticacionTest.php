<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AuthSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    private const ENCABEZADOS = ['Referer' => 'http://localhost', 'Origin' => 'http://localhost'];

    private const EMAIL = 'silvana.pereyra@imsj.gub.uy';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AuthSeeder::class);
    }

    private function ingresar(string $email, string $password)
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => $password], self::ENCABEZADOS);
    }

    #[Group('AUTH-01')]
    public function test_login_valido_inicia_sesion(): void
    {
        $this->ingresar(self::EMAIL, 'password')->assertOk();

        $this->getJson('/api/me', self::ENCABEZADOS)->assertOk()->assertJsonPath('email', self::EMAIL);
    }

    #[Group('AUTH-02')]
    public function test_credenciales_incorrectas_no_exponen_informacion(): void
    {
        $respuesta = $this->ingresar(self::EMAIL, 'incorrecta')->assertStatus(422);

        $cuerpo = $respuesta->getContent();
        $this->assertStringNotContainsString('Silvana', $cuerpo);
        $this->assertStringNotContainsString('"password"', $cuerpo);
        $this->assertStringNotContainsString('"id"', $cuerpo);
        $this->getJson('/api/me', self::ENCABEZADOS)->assertUnauthorized();
    }

    #[Group('AUTH-02')]
    public function test_email_inexistente_responde_igual_que_clave_incorrecta(): void
    {
        $claveIncorrecta = $this->ingresar(self::EMAIL, 'incorrecta');
        $emailInexistente = $this->ingresar('nadie@imsj.gub.uy', 'incorrecta');

        $this->assertSame($claveIncorrecta->status(), $emailInexistente->status());
        $this->assertSame($claveIncorrecta->json(), $emailInexistente->json());
    }

    #[Group('AUTH-02')]
    public function test_usuario_inactivo_no_inicia_sesion(): void
    {
        User::where('email', self::EMAIL)->update(['estado' => 'inactivo']);

        $this->ingresar(self::EMAIL, 'password')->assertStatus(422);

        $this->getJson('/api/me', self::ENCABEZADOS)->assertUnauthorized();
    }

    #[Group('AUTH-03')]
    public function test_api_sin_sesion_responde_401_aunque_no_pida_json(): void
    {
        // Sin Accept: application/json Laravel intentaba redirigir a una ruta «login» inexistente (500).
        $this->get('/api/auditoria')->assertUnauthorized();
        $this->get('/api/cartera')->assertUnauthorized();
    }
}
