<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\EstudioLaboratorio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EstudiosAdjuntosTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $nombreRol = 'VETERINARIO'): void
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => $nombreRol, 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $this->actingAs($usuario);
        Storage::fake('local');
    }

    public function test_pdf_se_guarda_y_se_consulta_despues_de_recargar(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $archivo = UploadedFile::fake()->createWithContent('informe.pdf', "%PDF-1.4\nDocumento ficticio\n%%EOF");

        $this->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', [
            'tipo_estudio' => 'Hemograma de prueba', 'fecha_resultado' => '2026-11-02',
            'resultado' => 'Resultado ficticio', 'interpretacion' => 'Interpretación de prueba', 'archivo' => $archivo,
        ])->assertSessionHasNoErrors()->assertRedirect(route('historial.show', ['id' => $paciente->id_paciente, 'tab' => 'estudios']));

        $estudio = EstudioLaboratorio::sole();
        Storage::disk('local')->assertExists($estudio->archivo_adjunto);
        $this->assertSame('informe.pdf', $estudio->nombre_archivo_original);
        $this->assertSame($paciente->id_paciente, $estudio->procedimiento->atencion->id_paciente);
        $this->get('/historial-clinico/'.$paciente->id_paciente.'?tab=estudios')
            ->assertOk()->assertSee('Hemograma de prueba')->assertSee('Resultado ficticio')->assertSee('Interpretación de prueba');
        $this->get('/historial-clinico/'.$paciente->id_paciente.'/estudios/'.$estudio->id_procedimiento.'/archivo')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertStreamedContent("%PDF-1.4\nDocumento ficticio\n%%EOF");
    }

    public function test_png_valido_se_conserva_como_imagen_privada(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1cAAAAASUVORK5CYII=');
        $this->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', [
            'tipo_estudio' => 'Imagen de prueba', 'archivo' => UploadedFile::fake()->createWithContent('imagen.png', $png),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $estudio = EstudioLaboratorio::sole();
        $this->assertTrue($estudio->esImagen());
        Storage::disk('local')->assertExists($estudio->archivo_adjunto);
    }

    public function test_archivo_invalido_ausente_o_grande_no_crea_registros(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        foreach ([null, UploadedFile::fake()->create('texto.txt', 1, 'text/plain'), UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')] as $archivo) {
            $this->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', ['tipo_estudio' => 'Prueba', 'archivo' => $archivo])->assertSessionHasErrors('archivo');
        }
        $this->assertDatabaseCount('estudio_laboratorios', 0);
        $this->assertDatabaseCount('procedimientos', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_recepcion_no_puede_adjuntar_ni_abrir_archivos_clinicos(): void
    {
        $this->ingresar('RECEPCION');
        $paciente = Paciente::factory()->create();
        $this->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', ['tipo_estudio' => 'Prueba', 'archivo' => UploadedFile::fake()->create('prueba.pdf', 1, 'application/pdf')])->assertForbidden();
        $this->get('/historial-clinico/'.$paciente->id_paciente.'/estudios/1/archivo')->assertForbidden();
        $this->assertDatabaseCount('estudio_laboratorios', 0);
    }

    public function test_no_vincula_estudio_a_atencion_de_otro_paciente(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $otra = AtencionVeterinaria::factory()->create();
        $this->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', ['id_atencion' => $otra->id_atencion, 'tipo_estudio' => 'Prueba', 'archivo' => UploadedFile::fake()->create('prueba.pdf', 1, 'application/pdf')])->assertSessionHasErrors('id_atencion');
        $this->assertDatabaseCount('estudio_laboratorios', 0);
    }

    public function test_tipo_largo_no_excede_la_columna_y_el_error_reabre_el_modal(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $this->from('/historial-clinico/'.$paciente->id_paciente.'?tab=estudios')
            ->post('/historial-clinico/'.$paciente->id_paciente.'/estudios', ['tipo_estudio' => str_repeat('a', 51), 'resultado' => 'Conservar resumen', 'archivo' => UploadedFile::fake()->create('prueba.pdf', 1, 'application/pdf')])
            ->assertSessionHasErrors('tipo_estudio');
        $this->get('/historial-clinico/'.$paciente->id_paciente.'?tab=estudios')->assertOk()->assertSee('Conservar resumen')->assertSee('selecciona el archivo nuevamente');
        $this->assertDatabaseCount('estudio_laboratorios', 0);
    }
}
