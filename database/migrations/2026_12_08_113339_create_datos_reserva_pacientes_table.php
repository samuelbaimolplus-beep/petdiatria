<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('datos_reserva_pacientes', function (Blueprint $table): void {
            $table->foreignId('id_paciente')->primary()->constrained('pacientes', 'id_paciente')->cascadeOnDelete();
            $table->foreignId('id_raza')->nullable()->constrained('razas', 'id_raza')->nullOnDelete();
            $table->decimal('peso_kg', 7, 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datos_reserva_pacientes');
    }
};
