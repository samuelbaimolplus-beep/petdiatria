<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_contactos_recepcion', function (Blueprint $table): void {
            $table->id('id_contacto');
            $table->foreignId('id_propietario')->constrained('propietarios', 'id_persona');
            $table->string('canal_id', 100);
            $table->string('clave', 100);
            $table->string('motivo', 250);
            $table->timestamp('atendido_en')->nullable();
            $table->timestamps();
            $table->unique(['id_propietario', 'clave']);
            $table->index('atendido_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_contactos_recepcion');
    }
};
