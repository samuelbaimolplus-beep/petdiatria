<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\RecordatorioWebController;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\AgendaAtencion\Services\NotificacionInternaRecordatorio;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class RecordatorioEnvioTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'mail.default' => 'array', 'mail.from.address' => 'clinica@example.test', 'mail.from.name' => 'Clínica']);
        DB::purge('sqlite');
        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave');
            $table->text('valor')->nullable();
        });
        Schema::create('recordatorios', function (Blueprint $table) {
            $table->id('id_recordatorio');
            $table->string('estado');
            $table->dateTime('fecha_hora_envio')->nullable();
            $table->dateTime('fecha_hora_programada')->nullable();
            $table->string('tipo')->nullable();
            $table->text('mensaje')->nullable();
        });
        DB::table('recordatorios')->insert(['id_recordatorio' => 1, 'estado' => 'PENDIENTE']);
    }

    private function recordatorio(): Recordatorio
    {
        $recordatorio = Recordatorio::findOrFail(1);
        foreach (['paciente', 'servicio', 'profesional', 'cita'] as $relacion) {
            $recordatorio->setRelation($relacion, null);
        }
        return $recordatorio;
    }

    public function test_correo_interno_exitoso_actualiza_estado(): void
    {
        $this->assertTrue(app(NotificacionInternaRecordatorio::class)->enviar($this->recordatorio()));
        $this->assertDatabaseHas('recordatorios', ['id_recordatorio' => 1, 'estado' => 'CORREO_INTERNO']);
        $this->assertNotNull(Recordatorio::findOrFail(1)->fecha_hora_envio);
    }

    public function test_fallo_y_ausencia_de_destinatario_dejan_pendiente(): void
    {
        config(['mail.from.address' => null]);
        $this->assertFalse(app(NotificacionInternaRecordatorio::class)->enviar($this->recordatorio()));
        config(['mail.from.address' => 'clinica@example.test']);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Fallo simulado'));
        $this->assertFalse(app(NotificacionInternaRecordatorio::class)->enviar($this->recordatorio()));
        $this->assertDatabaseHas('recordatorios', ['id_recordatorio' => 1, 'estado' => 'PENDIENTE', 'fecha_hora_envio' => null]);
    }

    public function test_confirmacion_manual_no_envia_correo(): void
    {
        DB::table('recordatorios')->where('id_recordatorio', 1)->update(['estado' => 'CORREO_INTERNO']);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('recordatorios')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
        Mail::shouldReceive('to')->never();
        app(RecordatorioWebController::class)->confirmarManual($this->recordatorio());
        $this->assertDatabaseHas('recordatorios', ['id_recordatorio' => 1, 'estado' => 'CONFIRMADO_MANUAL']);
    }
}
