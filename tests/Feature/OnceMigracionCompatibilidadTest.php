<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\GestionClinica\Models\Tratamiento;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnceMigracionCompatibilidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_migracion_sobre_datos_previos_conserva_historia_y_permiso_existente(): void
    {
        // Volver hasta la migración evaluada, incluso si después se añaden otras.
        $posteriores = DB::table('migrations')->where('migration', '>=', '2026_11_01_190000_alinear_once_casos_de_uso')->count();
        Artisan::call('migrate:rollback', ['--step' => $posteriores, '--force' => true]);
        $u = Usuario::factory()->create();
        $r = Rol::create(['nombre' => 'ADMIN', 'estado' => 'ACTIVO']);
        $u->roles()->attach($r->id_rol);
        $permiso = Permiso::where('nombre', 'GESTIONAR_INVENTARIO')->firstOrFail();
        $permiso->update(['codigo' => null, 'modulo' => 'GENERAL']);
        $r->permisos()->attach($permiso->id_permiso);
        $a = Atencion::factory()->create(['id_cita' => null, 'total_final' => 123.45]);
        $t = Tratamiento::create(['id_paciente' => $a->id_paciente, 'descripcion' => 'Historia no estructurada', 'observaciones' => 'Conservar literalmente']);
        $c = CierreCaja::create(['id_usuario' => $u->id_usuario, 'total_registrado' => 99.50, 'fecha_hora_apertura' => '2026-10-01 08:00:00', 'fecha_hora_cierre' => '2026-10-01 18:00:00']);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($permiso->id_permiso, Permiso::where('nombre', 'GESTIONAR_INVENTARIO')->value('id_permiso'));
        $this->assertTrue((bool) $r->fresh()->permisos_configurados);
        $this->assertTrue($u->fresh()->canAccessModule('caja'));
        $this->assertSame('Historia no estructurada', $t->fresh()->descripcion);
        $this->assertNull($t->fresh()->via_administracion);
        $this->assertEquals(123.45, $a->fresh()->total_final);
        $this->assertFalse((bool) $a->fresh()->es_urgencia);
        $this->assertEquals(99.50, $c->fresh()->total_registrado);
        $this->assertNull($c->fresh()->periodo_desde);
    }

    public function test_instalacion_limpia_admite_catalogos_demo_sin_colision_de_permisos(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseHas('roles', ['nombre' => 'ADMIN', 'permisos_configurados' => true]);
        $this->assertDatabaseHas('permisos', ['nombre' => 'GESTIONAR_INVENTARIO', 'modulo' => 'inventario']);
    }
}
