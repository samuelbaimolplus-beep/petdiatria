<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermisoEscrituraClinicaTest extends TestCase
{
    public function test_usa_todos_los_roles_activos_para_escritura_clinica(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('roles', function (Blueprint $table) {
            $table->id('id_rol');
            $table->string('nombre');
            $table->string('estado')->nullable();
        });
        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->unsignedBigInteger('id_usuario');
            $table->unsignedBigInteger('id_rol');
        });
        DB::table('roles')->insert([
            ['id_rol' => 1, 'nombre' => 'ADMIN', 'estado' => 'ACTIVO'],
            ['id_rol' => 2, 'nombre' => 'VETERINARIO', 'estado' => 'ACTIVO'],
            ['id_rol' => 3, 'nombre' => 'SUPER_ADMIN', 'estado' => 'ACTIVO'],
            ['id_rol' => 4, 'nombre' => 'VETERINARIO', 'estado' => 'INACTIVO'],
            ['id_rol' => 5, 'nombre' => 'RECEPCION', 'estado' => 'ACTIVO'],
        ]);
        DB::table('usuario_rol')->insert([
            ['id_usuario' => 1, 'id_rol' => 1], ['id_usuario' => 1, 'id_rol' => 2],
            ['id_usuario' => 2, 'id_rol' => 1], ['id_usuario' => 2, 'id_rol' => 4],
            ['id_usuario' => 3, 'id_rol' => 3], ['id_usuario' => 4, 'id_rol' => 5],
        ]);

        $usuario = fn (int $id, string $estado = 'ACTIVO') => new Usuario(['id_usuario' => $id, 'estado' => $estado]);
        $this->assertTrue($usuario(1)->canWriteClinical());
        $this->assertFalse($usuario(2)->canWriteClinical());
        $this->assertTrue($usuario(3)->canWriteClinical());
        $this->assertFalse($usuario(4)->canWriteClinical());
        $this->assertFalse($usuario(1, 'INACTIVO')->canWriteClinical());
    }
}
