<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesiones_caja', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('id_responsable')->constrained('usuarios', 'id_usuario');
            $table->unsignedSmallInteger('unidad')->default(1);
            $table->dateTime('apertura');
            $table->decimal('monto_inicial', 11, 2);
            $table->string('observaciones', 500)->nullable();
            $table->dateTime('cierre')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX sesiones_caja_abierta_unique ON sesiones_caja (unidad) WHERE cierre IS NULL');
        DB::statement('ALTER TABLE sesiones_caja ADD CHECK (unidad = 1 AND monto_inicial >= 0 AND (cierre IS NULL OR cierre >= apertura))');
        foreach (['pagos', 'egresos_caja', 'devolucion_pagos', 'cierre_cajas'] as $nombre) {
            Schema::table($nombre, function (Blueprint $table) use ($nombre): void {
                $table->foreignId('id_sesion_caja')->nullable()->constrained('sesiones_caja');
                if ($nombre === 'cierre_cajas') {
                    $table->unique('id_sesion_caja');
                } else {
                    $table->index('id_sesion_caja');
                }
            });
        }
        Schema::table('cierre_cajas', function (Blueprint $table): void {
            $table->decimal('diferencia', 12, 2)->nullable();
            $table->string('justificacion_diferencia', 500)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Conserve el historial de caja y corrija hacia adelante.');
    }
};
