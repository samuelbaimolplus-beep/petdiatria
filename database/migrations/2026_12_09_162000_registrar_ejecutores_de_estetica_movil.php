<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atencion_servicios', function (Blueprint $table): void {
            $table->foreignId('id_profesional_ejecutor')->nullable()->constrained('profesionales', 'id_persona');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Conserve el historial de ejecución y corrija hacia adelante.');
    }
};
