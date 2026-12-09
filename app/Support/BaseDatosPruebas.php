<?php

namespace App\Support;

use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

final class BaseDatosPruebas
{
    public const BASE_POSTGRES = 'petdiatria_test';

    public const ROL_POSTGRES = 'petdiatria_test_runner';

    public static function verificar(Connection $conexion): void
    {
        if ($conexion->getDriverName() === 'sqlite' && $conexion->getDatabaseName() === ':memory:') {
            $conexion->reconnectIfMissingConnection();
            $archivos = $conexion->getPdo()->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC);
            if (collect($archivos)->every(fn (array $archivo): bool => $archivo['file'] === '')) {
                return;
            }
        }

        if ($conexion->getDriverName() === 'pgsql'
            && $conexion->getDatabaseName() === self::BASE_POSTGRES
            && $conexion->getConfig('username') === self::ROL_POSTGRES
            && in_array($conexion->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            && (string) $conexion->getConfig('port') === '5443') {
            $conexion->reconnectIfMissingConnection();
            $pdo = $conexion->getPdo();
            $sesion = $pdo->query("
                SELECT current_database() AS base, current_user AS rol, session_user AS rol_de_sesion,
                       NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls) AS restringido,
                       NOT EXISTS (SELECT 1 FROM pg_auth_members WHERE member = pg_roles.oid) AS sin_membresias,
                       NOT EXISTS (
                           SELECT 1 FROM pg_database
                           WHERE (datname = 'petdiatria_local' OR datname LIKE 'petdiatria_recuperacion_%')
                           AND has_database_privilege(current_user, oid, 'CONNECT')
                       ) AS sin_acceso_a_trabajo
                FROM pg_roles WHERE rolname = current_user
            ")->fetch(PDO::FETCH_ASSOC);

            if ($sesion
                && $sesion['base'] === self::BASE_POSTGRES
                && $sesion['rol'] === self::ROL_POSTGRES
                && $sesion['rol_de_sesion'] === self::ROL_POSTGRES
                && $sesion['restringido'] === true
                && $sesion['sin_membresias'] === true
                && $sesion['sin_acceso_a_trabajo'] === true) {
                return;
            }
        }

        throw new RuntimeException('Operación bloqueada: la conexión efectiva no corresponde a la base de pruebas autorizada.');
    }
}
