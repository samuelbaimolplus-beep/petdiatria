<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_canales_eventos_cita', function (Blueprint $table): void {
            $table->string('canal_id', 100)->primary();
            $table->foreignId('id_propietario')->constrained('propietarios', 'id_persona');
            $table->uuid('vinculo')->unique();
            $table->index('id_propietario');
            $table->timestamps();
        });

        Schema::create('n8n_entregas_eventos_cita', function (Blueprint $table): void {
            $table->id('id_entrega');
            $table->string('referencia', 100)->unique();
            $table->uuid('vinculo');
            $table->string('tipo', 24);
            $table->text('texto');
            $table->string('estado', 16)->default('PENDIENTE');
            $table->unsignedInteger('intentos')->default(0);
            $table->uuid('reclamo')->nullable();
            $table->timestamp('disponible_en');
            $table->timestamp('reclamado_en')->nullable();
            $table->timestamps();
            $table->index(['estado', 'disponible_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_entregas_eventos_cita');
        Schema::dropIfExists('n8n_canales_eventos_cita');
    }
};
