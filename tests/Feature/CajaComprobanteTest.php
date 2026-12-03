<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\PagoVenta;
use App\Modulos\InventarioProductos\Models\DetalleVenta;
use App\Modulos\InventarioProductos\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CajaComprobanteTest extends TestCase
{
    use RefreshDatabase;

    public function test_caja_con_pagos_muestra_el_enlace_del_comprobante(): void
    {
        $usuario = $this->usuarioConRol('RECEPCION');
        $pago = $this->pago();

        $this->actingAs($usuario)->get('/caja')
            ->assertOk()
            ->assertSee('/caja/pagos/'.$pago->id_pago.'/comprobante', false);
    }

    public function test_comprobante_genera_pdf_para_un_pago_vinculado_a_venta_con_productos(): void
    {
        $usuario = $this->usuarioConRol('RECEPCION');
        $pago = $this->pago();
        $venta = Venta::factory()->create(['id_usuario' => $usuario->id_usuario, 'total' => 35, 'estado' => 'COMPLETADA']);
        DetalleVenta::factory()->create(['id_venta' => $venta->id_venta, 'cantidad' => 1, 'precio_unitario' => 35, 'descuento' => 0]);
        PagoVenta::create(['id_pago' => $pago->id_pago, 'id_venta' => $venta->id_venta, 'monto_aplicado' => 35]);

        $response = $this->actingAs($usuario)->get('/caja/pagos/'.$pago->id_pago.'/comprobante');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('ticket-pago-'.$pago->id_pago.'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_comprobante_exige_sesion_permiso_de_caja_y_pago_existente(): void
    {
        $pago = $this->pago();
        $url = '/caja/pagos/'.$pago->id_pago.'/comprobante';
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->usuarioConRol('VETERINARIO'))->get($url)->assertForbidden();
        $recepcion = $this->usuarioConRol('RECEPCION');
        $this->withSession(['auth_password_hash' => $recepcion->password_hash])
            ->actingAs($recepcion)->get('/caja/pagos/999999/comprobante')->assertNotFound();
    }

    private function usuarioConRol(string $nombre): Usuario
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => $nombre, 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);

        return $usuario;
    }

    private function pago(): Pago
    {
        $pago = Pago::create(['id_cuenta' => null, 'id_cierre' => null, 'fecha_hora' => now(), 'estado' => 'COMPLETADO']);
        DetallePago::factory()->create(['id_pago' => $pago->id_pago, 'monto' => 35]);

        return $pago;
    }
}
