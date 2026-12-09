<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_limites_verificacion', function (Blueprint $table): void {
            $table->string('clave', 64)->primary();
            $table->unsignedSmallInteger('solicitudes');
            $table->timestamp('vence_en')->index();
            $table->timestamp('ultima_solicitud')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_limites_verificacion');
    }
};
