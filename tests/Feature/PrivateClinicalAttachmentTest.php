<?php

namespace Tests\Feature;

use App\Models\Atencion;
use App\Models\AtencionVeterinaria;
use App\Models\EstudioLaboratorio;
use App\Models\Paciente;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrivateClinicalAttachmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_download_a_clinical_attachment(): void
    {
        $this->post(route('historial.estudios.download'), [
            'id_paciente' => 1,
            'id_procedimiento' => 1,
        ])->assertRedirect(route('login'));
    }

    public function test_user_without_history_permission_cannot_download_an_attachment(): void
    {
        Storage::fake('clinical');
        $paciente = Paciente::factory()->create();
        $estudio = $this->createStudy($paciente, 'estudios/'.$paciente->id_paciente.'/resultado.pdf');
        Storage::disk('clinical')->put($estudio->archivo_adjunto, 'clinical report');
        $usuario = $this->createUser('SPA');

        $this->actingAs($usuario)
            ->post(route('historial.estudios.download'), [
                'id_paciente' => $paciente->id_paciente,
                'id_procedimiento' => $estudio->id_procedimiento,
            ])
            ->assertForbidden();
    }

    public function test_user_cannot_download_a_study_through_another_patients_record(): void
    {
        Storage::fake('clinical');
        $pacientePropietario = Paciente::factory()->create();
        $pacienteSolicitado = Paciente::factory()->create();
        $estudio = $this->createStudy($pacientePropietario, 'estudios/'.$pacientePropietario->id_paciente.'/resultado.pdf');
        Storage::disk('clinical')->put($estudio->archivo_adjunto, 'clinical report');
        $veterinario = $this->createUser('VETERINARIO');

        $this->actingAs($veterinario)
            ->post(route('historial.estudios.download'), [
                'id_paciente' => $pacienteSolicitado->id_paciente,
                'id_procedimiento' => $estudio->id_procedimiento,
            ])
            ->assertNotFound();
    }

    public function test_authorized_download_supports_private_and_legacy_files(): void
    {
        Storage::fake('clinical');
        Storage::fake('public');
        $veterinario = $this->createUser('VETERINARIO');
        $pacientePrivado = Paciente::factory()->create();
        $privateStudy = $this->createStudy($pacientePrivado, 'estudios/'.$pacientePrivado->id_paciente.'/private.pdf');
        Storage::disk('clinical')->put($privateStudy->archivo_adjunto, 'private clinical report');

        $privateResponse = $this->actingAs($veterinario)->post(route('historial.estudios.download'), [
            'id_paciente' => $pacientePrivado->id_paciente,
            'id_procedimiento' => $privateStudy->id_procedimiento,
        ]);

        $privateResponse->assertOk();
        $this->assertStringContainsString('attachment', $privateResponse->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $privateResponse->headers->get('X-Content-Type-Options'));
        $this->assertSame('private clinical report', $privateResponse->streamedContent());

        $pacienteImagen = Paciente::factory()->create();
        $imageStudy = $this->createStudy($pacienteImagen, 'estudios/'.$pacienteImagen->id_paciente.'/imagen.jpg');
        Storage::disk('clinical')->put($imageStudy->archivo_adjunto, 'private clinical image');

        $imageResponse = $this->post(route('historial.estudios.download'), [
            'id_paciente' => $pacienteImagen->id_paciente,
            'id_procedimiento' => $imageStudy->id_procedimiento,
        ]);

        $imageResponse->assertOk();
        $this->assertStringContainsString('inline', $imageResponse->headers->get('Content-Disposition'));
        $this->assertSame('private clinical image', $imageResponse->streamedContent());

        $pacienteLegacy = Paciente::factory()->create();
        $legacyStudy = $this->createStudy($pacienteLegacy, 'estudios/'.$pacienteLegacy->id_paciente.'/legacy.pdf');
        Storage::disk('public')->put($legacyStudy->archivo_adjunto, 'legacy clinical report');

        $legacyResponse = $this->post(route('historial.estudios.download'), [
            'id_paciente' => $pacienteLegacy->id_paciente,
            'id_procedimiento' => $legacyStudy->id_procedimiento,
        ]);

        $legacyResponse->assertOk();
        $this->assertStringContainsString('attachment', $legacyResponse->headers->get('Content-Disposition'));
        $this->assertSame('legacy clinical report', $legacyResponse->streamedContent());
    }

    public function test_new_study_uploads_are_stored_outside_the_public_disk(): void
    {
        Storage::fake('clinical');
        Storage::fake('public');
        $veterinario = $this->createUser('VETERINARIO');
        $paciente = Paciente::factory()->create();
        $atencion = Atencion::factory()->create([
            'id_paciente' => $paciente->id_paciente,
            'id_cita' => null,
        ]);
        AtencionVeterinaria::create(['id_atencion' => $atencion->id_atencion]);

        $response = $this->actingAs($veterinario)->post(route('historial.estudios.store', $paciente->id_paciente), [
            'tipo_estudio' => 'Hemograma',
            'id_atencion' => $atencion->id_atencion,
            'archivo' => UploadedFile::fake()->create('resultado.pdf', 10, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $estudio = EstudioLaboratorio::query()
            ->whereHas('procedimiento', fn ($query) => $query->where('id_atencion', $atencion->id_atencion))
            ->firstOrFail();

        Storage::disk('clinical')->assertExists($estudio->archivo_adjunto);
        Storage::disk('public')->assertMissing($estudio->archivo_adjunto);
    }

    public function test_history_view_uses_the_controlled_post_route_instead_of_public_urls(): void
    {
        $paciente = Paciente::factory()->create();
        $estudio = $this->createStudy($paciente, 'estudios/'.$paciente->id_paciente.'/resultado.pdf');
        $veterinario = $this->createUser('VETERINARIO');

        $response = $this->actingAs($veterinario)->get(route('historial.show', $paciente->id_paciente));

        $response->assertOk();
        $response->assertSee(route('historial.estudios.download'), false);
        $response->assertDontSee('/storage/estudios/');
        $response->assertSee('name="id_procedimiento" value="'.$estudio->id_procedimiento.'"', false);
    }

    public function test_user_cannot_delete_another_patients_attachment_by_changing_the_patient_id(): void
    {
        Storage::fake('clinical');
        $pacientePropietario = Paciente::factory()->create();
        $pacienteSolicitado = Paciente::factory()->create();
        $estudio = $this->createStudy($pacientePropietario, 'estudios/'.$pacientePropietario->id_paciente.'/resultado.pdf');
        Storage::disk('clinical')->put($estudio->archivo_adjunto, 'clinical report');
        $veterinario = $this->createUser('VETERINARIO');

        $this->actingAs($veterinario)
            ->delete(route('historial.estudios.destroy', [
                'id' => $pacienteSolicitado->id_paciente,
                'idProcedimiento' => $estudio->id_procedimiento,
            ]))
            ->assertNotFound();

        Storage::disk('clinical')->assertExists($estudio->archivo_adjunto);
    }

    private function createUser(string $roleName): Usuario
    {
        $persona = Persona::factory()->create();
        $role = Rol::firstOrCreate(
            ['nombre' => $roleName],
            ['descripcion' => 'Rol de prueba '.$roleName],
        );

        $usuario = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'attachment_'.Str::random(10),
            'password_hash' => Hash::make('ComplexPassword123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $usuario->roles()->attach($role->id_rol);

        return $usuario;
    }

    private function createStudy(Paciente $paciente, string $path): EstudioLaboratorio
    {
        $atencion = Atencion::factory()->create([
            'id_paciente' => $paciente->id_paciente,
            'id_cita' => null,
        ]);
        AtencionVeterinaria::create(['id_atencion' => $atencion->id_atencion]);
        $procedimiento = Procedimiento::create([
            'id_atencion' => $atencion->id_atencion,
            'fecha_hora' => now(),
            'descripcion' => 'Estudio clínico de prueba',
        ]);

        return EstudioLaboratorio::create([
            'id_procedimiento' => $procedimiento->id_procedimiento,
            'tipo_estudio' => 'Laboratorio',
            'fecha_resultado' => now(),
            'archivo_adjunto' => $path,
            'nombre_archivo_original' => basename($path),
        ]);
    }
}
