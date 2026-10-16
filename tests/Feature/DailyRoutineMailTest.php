<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\Profesional;
use App\Models\Recordatorio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyRoutineMailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_failed_scheduled_email_keeps_reminder_pending(): void
    {
        $persona = Persona::factory()->create([
            'email' => 'daily.reminder@example.test',
        ]);
        $profesional = Profesional::factory()->create([
            'id_persona' => $persona->id_persona,
        ]);
        $recordatorio = Recordatorio::factory()->create([
            'id_profesional' => $profesional->id_persona,
            'id_servicio' => null,
            'fecha_hora_programada' => now()->subMinute(),
            'fecha_hora_envio' => null,
            'medio_envio' => 'EMAIL',
            'estado' => 'PENDIENTE',
        ]);

        Mail::shouldReceive('to')
            ->zeroOrMoreTimes()
            ->andThrow(new \RuntimeException('private mail provider detail'));
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->artisan('veterinaria:rutina-diaria')->assertSuccessful();

        $this->assertDatabaseHas('recordatorios', [
            'id_recordatorio' => $recordatorio->id_recordatorio,
            'estado' => 'PENDIENTE',
            'fecha_hora_envio' => null,
        ]);
    }
}
