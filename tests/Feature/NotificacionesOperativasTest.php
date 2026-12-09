<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificacionesOperativasTest extends TestCase
{
    use RefreshDatabase;

    public function test_campana_enlaza_solicitudes_y_mensajes_y_respeta_el_rol_efectivo(): void
    {
        config(['services.n8n.recepcion_chat_activo' => true]);
        $usuario = Usuario::factory()->create();
        $usuario->roles()->attach(Rol::factory()->create(['nombre' => 'SUPER_ADMIN']));
        Rol::factory()->create(['nombre' => 'VETERINARIO']);
        $this->actingAs($usuario);

        $mascota = Paciente::factory()->create();
        $servicio = Servicio::factory()->create();
        $cita = Cita::factory()->create(['id_paciente' => $mascota->getKey()]);
        $nueva = SolicitudCitaN8n::create([
            'id_propietario' => $mascota->id_propietario, 'id_paciente' => $mascota->getKey(),
            'id_servicio' => $servicio->getKey(), 'id_profesional' => $cita->id_profesional,
            'clave' => 'notificaciones-nueva', 'inicio' => now()->addDay(), 'estado' => 'PENDIENTE',
        ]);
        $reprogramacion = $nueva->replicate()->fill(['clave' => 'notificaciones-reprogramar',
            'id_cita_original' => $cita->getKey(), 'inicio_original' => $cita->fecha_hora_inicio]);
        $reprogramacion->save();

        $contacto = ContactoRecepcionN8n::create(['id_propietario' => $mascota->id_propietario,
            'canal_id' => 'telegram:123', 'clave' => 'notificaciones-cancelar', 'motivo' => 'Solicito cancelar mi cita']);
        $mensaje = $contacto->mensajes()->create(['remitente' => 'PROPIETARIO', 'referencia' => 'notificaciones-mensaje',
            'estado' => 'RECIBIDO', 'texto' => 'Contenido privado']);
        $producto = Producto::factory()->create(['estado' => 'ACTIVO', 'uso_catalogo' => 'MEDICO', 'stock_minimo' => 3]);

        $id = $reprogramacion->getKey();
        $alertas = $this->getJson(route('notificaciones.index'))->assertOk()
            ->assertJsonFragment(['id' => 'stock-'.$producto->getKey()])
            ->assertJsonFragment(['id' => 'solicitud-'.$nueva->getKey(), 'titulo' => 'Solicitud de cita de Telegram'])
            ->assertJsonFragment(['id' => "solicitud-{$id}", 'titulo' => 'Solicitud de reprogramación', 'sonido' => true])
            ->assertJsonFragment(['id' => 'contacto-'.$contacto->getKey(), 'titulo' => 'Cancelación pendiente de recepción'])
            ->assertJsonFragment(['id' => 'mensaje-'.$mensaje->getKey(), 'titulo' => 'Mensajes de propietario sin leer'])
            ->assertJsonMissing(['detalle' => 'Contenido privado']);

        $enlace = collect($alertas->json('notificaciones'))->firstWhere('id', "solicitud-{$id}")['url'];
        $this->get($enlace)->assertOk()->assertViewHas('solicitudes', fn ($solicitudes) => $solicitudes->total() === 1);
        $this->patchJson(route('notificaciones.leer', ['id' => "solicitud-{$id}"]))->assertOk();
        $this->getJson(route('notificaciones.index'))->assertJsonFragment(['id' => "solicitud-{$id}", 'leida' => true]);
        $this->assertNull($mensaje->fresh()->leido_en);

        $this->post(route('demo.switch-role'), ['role' => 'VETERINARIO'])->assertRedirect(route('dashboard'));
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonMissing(['tipo' => 'telegram']);
        $this->get($enlace)->assertForbidden();
    }
}
