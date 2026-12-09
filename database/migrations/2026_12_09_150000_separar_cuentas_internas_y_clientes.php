<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('LOCK TABLE usuarios, personas, propietarios, profesionales, usuario_rol, roles IN SHARE ROW EXCLUSIVE MODE');

        $rolesCliente = "upper(trim(r.nombre)) IN ('CLIENTE', 'PROPIETARIO')";
        $clasificacion = DB::table('usuarios as u')
            ->leftJoin('propietarios as p', 'p.id_persona', '=', 'u.id_persona')
            ->leftJoin('profesionales as pr', 'pr.id_persona', '=', 'u.id_persona')
            ->leftJoin('usuario_rol as ur', 'ur.id_usuario', '=', 'u.id_usuario')
            ->leftJoin('roles as r', 'r.id_rol', '=', 'ur.id_rol')
            ->groupBy('u.id_usuario', 'p.id_persona', 'pr.id_persona')
            ->selectRaw("u.id_usuario, p.id_persona IS NOT NULL AS propietario, pr.id_persona IS NOT NULL AS profesional,
                COUNT(r.id_rol) FILTER (WHERE {$rolesCliente}) AS roles_cliente,
                COUNT(r.id_rol) FILTER (WHERE NOT ({$rolesCliente})) AS roles_internos");

        $ambiguas = DB::query()->fromSub(clone $clasificacion, 'c')
            ->whereRaw('(roles_cliente > 0 AND (roles_internos > 0 OR NOT propietario))
                OR (roles_cliente = 0 AND roles_internos = 0 AND propietario AND profesional)')
            ->count();
        if ($ambiguas > 0) {
            throw new RuntimeException("Hay {$ambiguas} cuentas con clasificación ambigua. Revise sus roles y perfiles antes de continuar.");
        }

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('tipo_cuenta', 7)->default('INTERNO');
            $table->string('correo_seguridad', 100)->nullable();
        });

        $clientes = DB::query()->fromSub($clasificacion, 'c')->select('id_usuario')
            ->where('propietario', true)->where('roles_internos', 0);
        DB::table('usuarios')->whereIn('id_usuario', $clientes)->update(['tipo_cuenta' => 'CLIENTE']);
        DB::statement('UPDATE usuarios u SET correo_seguridad = p.email FROM personas p WHERE p.id_persona = u.id_persona');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_tipo_cuenta_check CHECK (tipo_cuenta IN ('INTERNO', 'CLIENTE'))");
        Schema::table('usuarios', fn (Blueprint $table) => $table->unique(['id_persona', 'tipo_cuenta']));
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE restriccion text;
            BEGIN
                FOR restriccion IN
                    SELECT c.conname
                    FROM pg_constraint c
                    JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attname = 'id_persona'
                    WHERE c.conrelid = 'usuarios'::regclass AND c.contype = 'u'
                      AND c.conkey = ARRAY[a.attnum]
                LOOP
                    EXECUTE format('ALTER TABLE usuarios DROP CONSTRAINT %I', restriccion);
                END LOOP;
            END;
            $$;
            SQL);
        DB::statement('DROP INDEX IF EXISTS usuarios_id_persona_unique');
    }

    public function down(): void
    {
        throw new RuntimeException('La migración conserva cuentas independientes. Recupere el servicio con una corrección hacia adelante o restaure el respaldo en una base separada.');
    }
};
