<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FichaMascotaHistorialTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $nombreRol = 'ADMIN'): void
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => $nombreRol, 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $this->actingAs($usuario);
    }

    public function test_ficha_sin_servicios_abre_y_muestra_el_historial_vacio(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();

        $this->get('/mascotas/'.$paciente->id_paciente)
            ->assertOk()
            ->assertSee('Historial de servicios')
            ->assertSee('No hay servicios previos registrados para este paciente.');
    }

    public function test_ficha_con_cita_carga_los_servicios_desde_sus_detalles(): void
    {
        $this->ingresar();
        $cita = Cita::factory()->create(['estado' => 'CONFIRMADA']);
        $detalle = DetalleCita::factory()->create(['id_cita' => $cita->id_cita]);

        $this->get('/mascotas/'.$cita->id_paciente)
            ->assertOk()
            ->assertSee($detalle->servicio->nombre)
            ->assertSee('Confirmada')
            ->assertViewHas('paciente', fn ($paciente) => $paciente->citas->first()->detalles->first()->relationLoaded('servicio'));
    }

    public function test_recepcion_consulta_cita_sin_detalles_sin_inventar_un_servicio(): void
    {
        $this->ingresar('RECEPCION');
        $cita = Cita::factory()->create(['estado' => 'PROGRAMADA']);

        $this->get('/mascotas/'.$cita->id_paciente)
            ->assertOk()
            ->assertSee('Servicio no registrado')
            ->assertSee('Sin categoría');
    }
}
