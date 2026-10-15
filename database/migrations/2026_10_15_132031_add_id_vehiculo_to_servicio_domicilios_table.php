<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('servicio_domicilios', function (Blueprint $table) {
            $table->foreignId('id_vehiculo')->nullable()->after('id_cita')
                ->constrained('vehiculos', 'id_vehiculo')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('servicio_domicilios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_vehiculo');
        });
    }
};
