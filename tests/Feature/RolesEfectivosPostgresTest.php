<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Support\BaseDatosPruebas;
use App\Support\ClinicNavigation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RolesEfectivosPostgresTest extends TestCase
{
    public function test_los_roles_simulados_usan_los_mismos_permisos_que_los_usuarios_reales(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requiere petdiatria_test con el rol PostgreSQL restringido.');
        }
        BaseDatosPruebas::verificar(DB::connection());
        config(['mail.default' => 'log', 'services.n8n.recordatorios_activos' => false]);

        DB::beginTransaction();
        try {
            $super = $this->usuario('SUPER_ADMIN');
            $this->sesion($super);
            $this->get('/paquetes/crear')->assertOk();
            $this->get('/paquetes/suscripciones')->assertOk();
            $this->get('/api/v1/usuarios')->assertOk();

            foreach (['ADMIN', 'RECEPCION', 'VETERINARIO', 'ESTETICO', 'TRANSPORTE'] as $nombre) {
                $usuario = $this->usuario($nombre);
                $this->sesion($usuario);
                $esperado = $this->matriz($usuario);
                $this->get(route('dashboard'))->assertOk();
                $this->post(route('demo.switch-role'), ['role' => 'SUPER_ADMIN'])->assertForbidden();

                $this->sesion($super);
                $this->post(route('demo.switch-role'), ['role' => $nombre])->assertRedirect(route('dashboard'));
                $simulado = $this->get(route('dashboard'))->assertOk()->assertSee('Finalizar simulación');
                $this->assertSame($esperado, $this->matriz($super), $nombre);
                $this->assertAuthenticatedAs($super);
                $this->getJson('/api/v1/usuarios')->assertForbidden();

                if ($nombre === 'RECEPCION') {
                    $simulado->assertSee('Suscripciones')->assertDontSee('href="'.route('paquetes.index').'"', false);
                    $this->get('/paquetes/suscripciones')->assertOk();
                    $this->get('/paquetes/crear')->assertForbidden();
                    $this->postJson('/api/v1/paquetes')->assertForbidden();
                    $this->postJson('/paquetes', [])->assertForbidden();
                }
                if ($nombre === 'ADMIN') {
                    $this->get('/paquetes/crear')->assertOk();
                    $this->postJson('/paquetes/suscripciones', [])->assertForbidden();
                }
                if ($nombre === 'ESTETICO') {
                    $this->get('/paquetes/suscripciones')->assertOk()->assertSee('Mis sesiones de suscripción');
                    $this->get('/atenciones')->assertOk();
                    $this->postJson('/api/v1/citas', [])->assertForbidden();
                    $this->postJson('/api/v1/diagnosticos', [])->assertForbidden();
                }
                if ($nombre === 'TRANSPORTE') {
                    $this->get('/domicilios')->assertOk();
                    $this->get('/paquetes/suscripciones')->assertForbidden();
                    $this->get('/atenciones')->assertForbidden();
                }

                $this->post(route('demo.switch-role'), ['role' => 'SUPER_ADMIN'])->assertRedirect(route('dashboard'));
                $this->assertFalse(session()->has('demo_role'));
                $this->getJson('/api/v1/usuarios')->assertOk();
            }

            $this->post(route('demo.switch-role'), ['role' => 'RECEPCION'])->assertRedirect();
            Rol::where('nombre', 'RECEPCION')->update(['estado' => 'INACTIVO']);
            $this->getJson('/api/v1/usuarios')->assertForbidden();
            $this->get('/paquetes/suscripciones')->assertForbidden();
            $this->post(route('demo.switch-role'), ['role' => 'SUPER_ADMIN'])->assertRedirect();
            $this->getJson('/api/v1/usuarios')->assertOk();

            $this->assertSame(['SUPER_ADMIN'], $super->roles()->pluck('nombre')->all());
            $this->assertDatabaseHas('auditoria_logs', ['accion' => 'INICIAR_SIMULACION_ROL', 'id_usuario' => $super->getKey()]);
            $this->assertDatabaseHas('auditoria_logs', ['accion' => 'FINALIZAR_SIMULACION_ROL', 'id_usuario' => $super->getKey()]);
        } finally {
            DB::rollBack();
        }
    }

    private function usuario(string $nombre): Usuario
    {
        $rol = Rol::firstOrCreate(['nombre' => $nombre], ['estado' => 'ACTIVO']);
        if ($nombre === 'RECEPCION') {
            $permiso = Permiso::firstOrCreate(['nombre' => 'VER_CITAS'], ['codigo' => 'VER_CITAS', 'modulo' => 'citas']);
            $rol->permisos()->sync([$permiso->getKey()]);
            $rol->update(['permisos_configurados' => true]);
        }
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol);

        return $usuario;
    }

    private function sesion(Usuario $usuario): void
    {
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    private function matriz(Usuario $usuario): array
    {
        $modulos = [];
        foreach (array_keys(PermisosSistema::BASE) as $modulo) {
            $modulos[$modulo] = [$usuario->canAccessModule($modulo), $usuario->canAccessModule($modulo, 'write')];
        }

        return [
            'modulos' => $modulos, 'cierre' => $usuario->hasPermission('CERRAR_CAJA'), 'clinica' => $usuario->canWriteClinical(),
            'menu' => ClinicNavigation::groups($usuario),
        ];
    }
}
