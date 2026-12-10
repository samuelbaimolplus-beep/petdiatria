<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planificaciones_domicilio', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('id_vehiculo')->constrained('vehiculos', 'id_vehiculo');
            $table->foreignId('id_usuario')->constrained('usuarios', 'id_usuario');
            $table->dateTime('inicio')->index();
            $table->dateTime('fin');
            $table->unsignedSmallInteger('traslado_minutos');
            $table->string('observaciones', 500)->nullable();
            $table->string('estado', 20)->default('PROGRAMADO');
            $table->dateTime('inicio_real')->nullable();
            $table->dateTime('fin_real')->nullable();
            $table->index(['id_vehiculo', 'inicio', 'fin']);
        });
        DB::statement("ALTER TABLE planificaciones_domicilio ADD CHECK (fin > inicio AND estado IN ('PROGRAMADO','EN_CURSO','FINALIZADO','CANCELADO'))");
        Schema::create('planificacion_domicilio_profesionales', function (Blueprint $table): void {
            $table->foreignId('id_planificacion')->constrained('planificaciones_domicilio')->cascadeOnDelete();
            $table->foreignId('id_profesional')->constrained('profesionales', 'id_persona');
            $table->primary(['id_planificacion', 'id_profesional'], 'plan_profesionales_pk');
            $table->index('id_profesional');
        });
        Schema::create('planificacion_domicilio_servicios', function (Blueprint $table): void {
            $table->foreignId('id_planificacion')->constrained('planificaciones_domicilio')->cascadeOnDelete();
            $table->foreignId('id_servicio')->constrained('servicios', 'id_servicio');
            $table->primary(['id_planificacion', 'id_servicio'], 'plan_servicios_pk');
        });
        Schema::table('servicio_domicilios', function (Blueprint $table): void {
            $table->foreignId('id_planificacion')->nullable()->constrained('planificaciones_domicilio');
            $table->index('id_planificacion');
            foreach (['desplazamiento_real', 'llegada_real', 'atencion_real', 'salida_real'] as $campo) {
                $table->dateTime($campo)->nullable();
            }
            $table->string('incidencia', 500)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Conserve los equipos y el historial y corrija hacia adelante.');
    }
};
