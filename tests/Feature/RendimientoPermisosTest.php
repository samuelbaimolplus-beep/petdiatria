<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RendimientoPermisosTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(): array
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $rol = Rol::firstOrCreate(['nombre' => 'RECEPCION']);
        $rol->update(['estado' => 'ACTIVO', 'permisos_configurados' => true]);
        $permiso = Permiso::firstOrCreate(['nombre' => 'VER_CLIENTES'], ['codigo' => 'VER_CLIENTES', 'modulo' => 'clientes']);
        $rol->permisos()->sync([$permiso->getKey()]);
        $usuario->roles()->sync([$rol->getKey()]);
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);

        return [$usuario, $rol, $permiso];
    }

    public function test_repetir_comprobaciones_no_repite_consultas_y_no_conserva_permisos_entre_peticiones(): void
    {
        [$usuario, $rol] = $this->ingresar();
        Route::middleware('web')->get('/prueba-rendimiento-permisos', function () use ($usuario) {
            $lecturas = 0;
            DB::listen(function ($consulta) use (&$lecturas) {
                if (str_starts_with($consulta->sql, 'select') && preg_match('/\b(?:usuario_rol|rol_permiso)\b/', $consulta->sql)) {
                    $lecturas++;
                }
            });
            for ($i = 0; $i < 25; $i++) {
                $permite = $usuario->canAccessModule('clientes');
                $this->assertTrue($usuario->hasRole('RECEPCION'));
                $this->assertFalse($usuario->canWriteClinical());
            }

            return response()->json(compact('lecturas', 'permite'));
        });
        $this->getJson('/prueba-rendimiento-permisos')->assertOk()->assertJsonPath('lecturas', 2)->assertJsonPath('permite', true);
        $rol->permisos()->detach();
        $this->getJson('/prueba-rendimiento-permisos')->assertOk()->assertJsonPath('permite', false);
    }

    public function test_revocar_permisos_o_roles_dentro_de_la_peticion_invalida_las_lecturas(): void
    {
        [$usuario, $rol, $permiso] = $this->ingresar();
        Route::middleware('web')->get('/prueba-revocacion-permisos', function () use ($usuario, $rol, $permiso) {
            $resultados = [$usuario->canAccessModule('clientes')];
            $rol->permisos()->detach();
            $resultados[] = $usuario->canAccessModule('clientes');
            $rol->permisos()->attach($permiso);
            $resultados[] = $usuario->canAccessModule('clientes');
            $rol->update(['estado' => 'INACTIVO']);
            $resultados[] = $usuario->canAccessModule('clientes');
            $rol->update(['estado' => 'ACTIVO']);
            $usuario->roles()->detach();
            $resultados[] = $usuario->canAccessModule('clientes');
            $usuario->roles()->attach($rol);
            $resultados[] = $usuario->canAccessModule('clientes');

            return response()->json($resultados);
        });
        $this->getJson('/prueba-revocacion-permisos')->assertOk()->assertExactJson([true, false, true, false, false, true]);
    }
}
