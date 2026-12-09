<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Propietario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPropietariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_abre_las_consultas_sin_exigir_ruta_para_solicitar_citas(): void
    {
        $propietario = Propietario::factory()->create();
        $usuario = Usuario::factory()->create(['tipo_cuenta' => Usuario::CLIENTE, 'id_persona' => $propietario->getKey()]);

        $this->actingAs($usuario)->get(route('portal.index'))
            ->assertOk()
            ->assertSee('Mis mascotas')
            ->assertSee('Mis próximas citas')
            ->assertDontSee('Solicitar Cita Online');
    }

    public function test_inicio_y_menu_movil_priorizan_accesos_permitidos_para_recepcion(): void
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => 'RECEPCION', 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);

        $response = $this->actingAs($usuario)->get(route('dashboard'))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $links = fn (string $selector) => array_map(
            fn (\DOMNode $link) => trim($link->textContent),
            iterator_to_array($xpath->query($selector))
        );

        $this->assertSame(['Agenda', 'Clientes y mascotas', 'Caja y cobros', 'Atenciones'],
            $links('//section[@aria-labelledby="accesos-rapidos"]//a'));
        $this->assertSame(['Inicio', 'Agenda', 'Clientes y mascotas', 'Caja y cobros'],
            $links('//nav[@aria-label="Navegación Rápida Móvil"]//a'));
        $this->assertNotContains('Medicamentos e insumos', $links('//nav[@aria-label="Inventario y ventas"]//a/span/span'));
        $this->assertNotContains('Historial clínico', $links('//nav[@aria-label="Operación"]//a/span/span'));
        $this->assertSame(['CU13, 14, 30, 36'], $links('//nav[@aria-label="Operación"]//a[span/span="Agenda"]//small'));
        $this->assertSame(['CU41'], $links('//nav[@aria-label="Catálogos e informes"]//a[span/span="Vacunaciones"]//small'));
        $response->assertSee('Más')->assertSee(route('domicilios.index'))->assertSee(route('recordatorios.index'));
    }

    public function test_panel_cuenta_y_lista_los_propietarios_del_modelo_de_clientes(): void
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => 'ADMIN', 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $propietarios = Propietario::factory()->count(2)->create();

        $this->actingAs($usuario)->get('/dashboard')
            ->assertOk()
            ->assertViewHas('totalClientes', 2)
            ->assertViewHas('ultimosClientes', fn ($clientes) => $clientes->modelKeys() === $propietarios->sortByDesc('id_persona')->values()->modelKeys()
                && $clientes->every(fn ($cliente) => $cliente instanceof Propietario && $cliente->relationLoaded('persona')));
    }
}
