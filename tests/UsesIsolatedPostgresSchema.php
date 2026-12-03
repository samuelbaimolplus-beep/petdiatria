<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesIsolatedPostgresSchema
{
    private function prepararEsquema(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Ejecutar con phpunit.pgsql.xml; esta prueba requiere PostgreSQL.');
        }

        // El DDL transaccional permite conservar las tablas reales y revertir todo.
        $conexion = DB::connection();
        $conexion->beginTransaction();
        $esquema = 'fixture_'.bin2hex(random_bytes(8));
        $conexion->statement('CREATE SCHEMA '.$esquema);
        $conexion->statement('SET LOCAL search_path TO '.$esquema);
        $this->beforeApplicationDestroyed(fn () => $conexion->rollBack(0));
        Schema::create('auditoria_logs', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->bigInteger('id_usuario')->nullable();
            foreach (['accion', 'modulo', 'entidad_tipo', 'entidad_id', 'resultado', 'descripcion', 'ip_address', 'user_agent'] as $campo) {
                $tabla->text($campo)->nullable();
            }
            $tabla->json('detalles')->nullable();
            $tabla->timestamp('created_at')->nullable();
        });
    }
}
