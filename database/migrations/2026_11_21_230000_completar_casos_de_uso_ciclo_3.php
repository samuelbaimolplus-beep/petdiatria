<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehiculos')) {
            Schema::create('vehiculos', function (Blueprint $table) {
                $table->id('id_vehiculo');
                $table->string('placa', 30)->unique();
                $table->string('modelo', 100);
                $table->string('estado', 20)->default('DISPONIBLE');
            });
        }
        if (! Schema::hasColumn('servicio_domicilios', 'id_vehiculo')) {
            Schema::table('servicio_domicilios', function (Blueprint $table) {
                $table->foreignId('id_vehiculo')->nullable()->constrained('vehiculos', 'id_vehiculo');
            });
        }
        Schema::create('tarifas_servicio_especie', function (Blueprint $table) {
            $table->foreignId('id_servicio')->constrained('servicios', 'id_servicio');
            $table->foreignId('id_especie')->constrained('especies', 'id_especie');
            $table->decimal('precio', 10, 2);
            $table->primary(['id_servicio', 'id_especie']);
        });
        Schema::table('paquetes', function (Blueprint $table) {
            $table->boolean('es_promocion')->default(false);
            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->foreignId('id_especie_promocion')->nullable()->constrained('especies', 'id_especie');
            $table->decimal('descuento_porcentaje', 5, 2)->default(0);
        });
        Schema::table('atenciones', function (Blueprint $table) {
            $table->foreignId('id_promocion')->nullable()->constrained('paquetes', 'id_paquete');
            $table->string('motivo_gratuidad', 255)->nullable();
        });
        Schema::table('pagos', fn (Blueprint $table) => $table->boolean('es_anticipo')->default(false));
        Schema::create('operaciones_anticipo', function (Blueprint $table) {
            $table->uuid('clave')->primary();
            $table->string('huella', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operaciones_anticipo');
        Schema::table('pagos', fn (Blueprint $table) => $table->dropColumn('es_anticipo'));
        Schema::table('atenciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_promocion');
            $table->dropColumn('motivo_gratuidad');
        });
        Schema::table('paquetes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_especie_promocion');
            $table->dropColumn(['es_promocion', 'vigente_desde', 'vigente_hasta', 'descuento_porcentaje']);
        });
        Schema::dropIfExists('tarifas_servicio_especie');
        // Vehículos y su vínculo también existen en instalaciones anteriores.
    }
};
