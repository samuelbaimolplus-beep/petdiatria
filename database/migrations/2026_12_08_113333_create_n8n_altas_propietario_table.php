<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_altas_propietario', function (Blueprint $table): void {
            $table->string('clave', 64)->primary();
            $table->string('codigo_hash', 64);
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->timestamp('expira_en')->index();
            $table->timestamp('consumido_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_altas_propietario');
    }
};
