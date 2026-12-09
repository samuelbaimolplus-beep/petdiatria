<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_canales_recordatorio', function (Blueprint $table): void {
            $table->id('id_canal');
            $table->string('canal_id', 100)->unique();
            $table->foreignId('id_propietario')->constrained('propietarios', 'id_persona');
            $table->boolean('activo');
            $table->timestamps();
        });
        Schema::create('n8n_entregas_recordatorio', function (Blueprint $table): void {
            $table->id('id_entrega');
            $table->foreignId('id_canal')->constrained('n8n_canales_recordatorio', 'id_canal');
            $table->string('referencia', 64);
            $table->string('estado', 12);
            $table->timestamps();
            $table->unique(['id_canal', 'referencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_entregas_recordatorio');
        Schema::dropIfExists('n8n_canales_recordatorio');
    }
};
