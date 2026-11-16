<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Services\Seguridad\SeguridadCuenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeguridadCuentaTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuenta_temporal_solo_accede_a_perfil_cambio_y_logout(): void
    {
        $usuario = $this->usuarioCon('ver_cartera', 'sincronizar', 'ver_sincronizacion');
        $usuario->forceFill(['debe_cambiar_password' => true])->save();
        $this->actingAs($usuario);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('debe_cambiar_password', true);
        $this->getJson('/api/cartera')->assertForbidden()->assertJsonPath('codigo', 'CAMBIO_PASSWORD_OBLIGATORIO');
        $this->postJson('/api/sincronizacion/ejecutar')->assertForbidden();
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sincronizacion'])->assertForbidden();
        $this->postJson('/api/logout', [], ['Origin' => 'http://localhost'])->assertOk();
    }

    public function test_cambio_valida_actual_longitud_confirmacion_y_reutilizacion(): void
    {
        $usuario = $this->usuarioCon();
        $usuario->forceFill(['password' => 'TemporalLarga123', 'debe_cambiar_password' => true])->save();
        $this->actingAs($usuario);
        $this->putJson('/api/me/password', ['password_actual' => 'mal', 'password' => 'NuevaSegura123', 'password_confirmation' => 'NuevaSegura123'])
            ->assertUnprocessable()->assertJsonValidationErrors('password_actual');
        $this->putJson('/api/me/password', ['password_actual' => 'TemporalLarga123', 'password' => 'corta', 'password_confirmation' => 'corta'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/me/password', ['password_actual' => 'TemporalLarga123', 'password' => 'NuevaSegura123', 'password_confirmation' => 'Distinta12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/me/password', ['password_actual' => 'TemporalLarga123', 'password' => 'TemporalLarga123', 'password_confirmation' => 'TemporalLarga123'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue($usuario->refresh()->debe_cambiar_password);
        $this->assertSame(0, Auditoria::count());
    }

    public function test_cambio_con_sesion_real_conserva_sesion_actual_y_revoca_anteriores(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $usuario->forceFill(['debe_cambiar_password' => true])->save();
        $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost']);
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'secreta123'])->assertOk();
        $this->putJson('/api/me/password', [
            'password_actual' => 'secreta123', 'password' => 'MiNuevaClave123', 'password_confirmation' => 'MiNuevaClave123',
        ])->assertOk()->assertJsonPath('debe_cambiar_password', false);
        Auth::forgetGuards();
        $this->getJson('/api/me')->assertOk();
        $this->assertTrue(Hash::check('MiNuevaClave123', $usuario->refresh()->password));
        $this->assertSame(1, $usuario->version_sesion);
        $this->withSession(['version_sesion' => 0])->getJson('/api/me')->assertUnauthorized();
        $registro = Auditoria::where('accion', 'Cambiar contraseña')->sole();
        $this->assertNull($registro->valores_antes);
        $this->assertNull($registro->valores_despues);
    }

    public function test_restablecimiento_revoca_sesion_tokens_y_recordarme_y_exige_nuevo_cambio(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $usuario->forceFill(['remember_token' => 'anterior'])->save();
        $usuario->createToken('prueba');
        $this->withHeaders(['Origin' => 'http://localhost']);
        $this->actingAs($usuario)->withSession(['version_sesion' => 0]);
        app(SeguridadCuenta::class)->restablecerPassword($usuario, 'TemporalNueva123');
        $usuario->refresh();
        Auth::guard('web')->setUser($usuario);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->assertTrue($usuario->debe_cambiar_password);
        $this->assertNotSame('anterior', $usuario->remember_token);
        $this->assertSame(0, $usuario->tokens()->count());
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'secreta123'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'TemporalNueva123'])->assertOk()->assertJsonPath('debe_cambiar_password', true);
        Auth::forgetGuards();
        $this->getJson('/api/cartera')->assertForbidden();
    }

    public function test_desactivar_bloquea_toda_la_api_y_reactivar_no_recupera_sesion_anterior(): void
    {
        $usuario = $this->usuarioCon('ver_cartera', 'ver_auditoria');
        app(SeguridadCuenta::class)->desactivar($usuario);
        $this->actingAs($usuario->refresh());
        foreach (['/api/me', '/api/cartera', '/api/auditoria'] as $ruta) {
            $this->getJson($ruta)->assertForbidden();
        }
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->withHeaders(['Origin' => 'http://localhost'])->withSession(['version_sesion' => 0]);
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_permisos_revocados_se_reflejan_en_perfil_y_api_sin_reingresar(): void
    {
        $usuario = $this->usuarioCon('ver_auditoria');
        $this->actingAs($usuario);
        $this->getJson('/api/auditoria')->assertOk();
        $usuario->roles()->firstOrFail()->permisos()->detach();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('permisos', []);
        $this->getJson('/api/auditoria')->assertForbidden();
    }
}
