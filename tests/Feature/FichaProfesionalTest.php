<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FichaProfesionalTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $nombreRol): Usuario
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => $nombreRol, 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $this->withSession(['auth_password_hash' => $usuario->password_hash])->actingAs($usuario);

        return $usuario;
    }

    private function vinculado(string $nombreUsuario, string $rol, bool $conAcceso = true): Profesional
    {
        $profesional = Profesional::factory()->create();
        $usuario = Usuario::factory()->create([
            'id_persona' => $profesional->id_persona,
            'nombre_usuario' => $nombreUsuario,
            'ultimo_acceso' => $conAcceso ? now()->subHour() : null,
        ]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO'])->id_rol);

        return $profesional;
    }

    public function test_superadministracion_abre_fichas_con_cuentas_veterinaria_y_estetica(): void
    {
        $this->ingresar('SUPER_ADMIN');
        foreach ([['pedro_demo', 'ESTETICO', true], ['sofia_demo', 'VETERINARIO', false]] as [$nombre, $rol, $acceso]) {
            $profesional = $this->vinculado($nombre, $rol, $acceso);
            $this->get('/profesionales/'.$profesional->id_persona)
                ->assertOk()->assertSee($nombre)->assertSee($rol)
                ->assertSee('Eliminar cuenta de acceso');
        }
    }

    public function test_administracion_y_recepcion_consultan_cuentas_sin_accion_de_eliminacion(): void
    {
        $profesional = $this->vinculado('profesional_demo', 'VETERINARIO');
        foreach (['ADMIN', 'RECEPCION'] as $rol) {
            $this->ingresar($rol);
            $this->get('/profesionales/'.$profesional->id_persona)
                ->assertOk()->assertSee('profesional_demo')->assertDontSee('Eliminar cuenta de acceso');
        }
    }

    public function test_ficha_sin_cuenta_de_usuario_sigue_abriendo(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $profesional = Profesional::factory()->create();
        $this->get('/profesionales/'.$profesional->id_persona)
            ->assertOk()->assertSee('Crear Cuenta de Usuario')->assertDontSee('Eliminar cuenta de acceso');
    }

    public function test_la_ficha_del_usuario_actual_no_ofrece_eliminar_su_propia_cuenta(): void
    {
        $usuario = $this->ingresar('SUPER_ADMIN');
        Profesional::factory()->create(['id_persona' => $usuario->id_persona]);
        $this->get('/profesionales/'.$usuario->id_persona)
            ->assertOk()->assertSee($usuario->nombre_usuario)->assertDontSee('Eliminar cuenta de acceso');
    }
}
