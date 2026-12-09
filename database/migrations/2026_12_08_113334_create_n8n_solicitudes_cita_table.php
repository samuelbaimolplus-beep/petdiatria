<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servicios', function (Blueprint $table): void {
            $table->string('modalidad_reserva_n8n', 16)->default('APROBACION');
        });

        Schema::create('n8n_solicitudes_cita', function (Blueprint $table): void {
            $table->id('id_solicitud');
            $table->foreignId('id_propietario')->constrained('propietarios', 'id_persona');
            $table->foreignId('id_paciente')->constrained('pacientes', 'id_paciente');
            $table->foreignId('id_servicio')->constrained('servicios', 'id_servicio');
            $table->foreignId('id_profesional')->constrained('profesionales', 'id_persona');
            $table->foreignId('id_cita')->nullable()->constrained('citas', 'id_cita')->nullOnDelete();
            $table->foreignId('id_cita_original')->nullable()->constrained('citas', 'id_cita')->nullOnDelete();
            $table->string('clave', 100);
            $table->timestamp('inicio');
            $table->timestamp('inicio_original')->nullable();
            $table->string('estado', 16);
            $table->timestamps();
            $table->unique(['id_propietario', 'clave']);
            $table->index(['estado', 'inicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_solicitudes_cita');
        Schema::table('servicios', fn (Blueprint $table) => $table->dropColumn('modalidad_reserva_n8n'));
    }
};
