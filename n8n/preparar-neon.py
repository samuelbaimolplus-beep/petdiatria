"""Provision the dedicated runtime role using a private Neon admin URL."""

import argparse
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import tempfile
from urllib.parse import parse_qs, unquote, urlsplit


def private_contents(path):
    if path.is_symlink() or not path.is_file():
        raise ValueError("Falta un archivo privado requerido.")
    metadata = path.stat()
    if stat.S_IMODE(metadata.st_mode) != 0o600 or metadata.st_uid != os.getuid():
        raise ValueError("Los archivos privados deben pertenecer al usuario actual y tener permisos 600.")
    return path.read_text()


def query(connection, statement):
    result = subprocess.run(
        ["psql", "-X", "-w", "-At", "-v", "ON_ERROR_STOP=1"],
        input=statement,
        text=True,
        capture_output=True,
        env=connection,
        timeout=45,
    )
    if result.returncode:
        raise ValueError("La operación de PostgreSQL falló. Revisa el propietario y los permisos de la base independiente.")
    return result.stdout.strip()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("admin_url", type=Path, help="Archivo 600 con la cadena directa del proyecto n8n.")
    args = parser.parse_args()
    env_file = Path(__file__).resolve().parents[1] / ".env.render.n8n"
    contents = private_contents(env_file)
    settings = dict(line.split("=", 1) for line in contents.splitlines() if line and not line.startswith("#"))
    password = settings["DB_POSTGRESDB_PASSWORD"]
    if not re.fullmatch(r"[0-9a-f]{64}", password) or settings["DB_POSTGRESDB_USER"] != "n8n_runtime":
        raise ValueError("La cuenta de ejecución preparada no coincide con la configuración esperada.")

    url = urlsplit(private_contents(args.admin_url).strip())
    host = url.hostname or ""
    expected_host = settings["DB_POSTGRESDB_HOST"]
    if (
        url.scheme not in {"postgresql", "postgres"}
        or not re.fullmatch(r"ep-[a-z0-9-]+(?:\.[a-z0-9-]+)?\.us-east-1\.aws\.neon\.tech", host)
        or "-pooler" in host
        or host.split(".")[0] == "ep-noisy-rain-awq974p6"
        or (expected_host and expected_host != host)
        or unquote(url.path) != "/n8n_production"
        or (url.port or 5432) != 5432
        or not url.username or not url.password
        or unquote(url.username) == "n8n_runtime"
        or parse_qs(url.query).get("sslmode", [""])[0] not in {"require", "verify-full", "verify-ca"}
    ):
        raise ValueError("Se requiere la URL directa de n8n_production en un proyecto Neon distinto de pet_vet, en Virginia.")

    connection = {key: value for key, value in os.environ.items() if not key.startswith("PG")}
    connection.update(
        PGHOST=host, PGPORT="5432", PGDATABASE="n8n_production",
        PGUSER=unquote(url.username), PGPASSWORD=unquote(url.password),
        PGSSLMODE="verify-full", PGSSLROOTCERT="system", PGCONNECT_TIMEOUT="10",
    )
    state = json.loads(query(connection, """
        SELECT json_build_object(
            'base', current_database(),
            'owner', pg_get_userbyid(datdba) = current_user,
            'role_exists', EXISTS (SELECT FROM pg_roles WHERE rolname = 'n8n_runtime'),
            'schema_exists', EXISTS (SELECT FROM pg_namespace WHERE nspname = 'n8n'),
            'empty', NOT EXISTS (SELECT FROM pg_tables WHERE schemaname NOT IN ('pg_catalog', 'information_schema', 'neon'))
        )
        FROM pg_database WHERE datname = current_database();
    """))
    if state["base"] != "n8n_production" or not state["owner"]:
        raise ValueError("La cuenta inicial debe ser propietaria de n8n_production.")
    if not state["role_exists"] and not state["schema_exists"] and state["empty"]:
        query(connection, f"""
            BEGIN;
            SELECT pg_advisory_xact_lock(746132904);
            CREATE ROLE n8n_runtime LOGIN PASSWORD '{password}'
                NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
            REVOKE CONNECT, TEMPORARY ON DATABASE n8n_production FROM PUBLIC;
            REVOKE CREATE ON SCHEMA public FROM PUBLIC;
            GRANT CONNECT, CREATE ON DATABASE n8n_production TO n8n_runtime;
            CREATE SCHEMA n8n;
            GRANT USAGE, CREATE ON SCHEMA n8n TO n8n_runtime;
            COMMIT;
        """)
    elif not (state["role_exists"] and state["schema_exists"]):
        raise ValueError("La base no está vacía o ya existe parte de la infraestructura. No se modificaron objetos.")

    runtime = connection | {"PGUSER": "n8n_runtime", "PGPASSWORD": password}
    safe = query(runtime, """
        SELECT current_database() = 'n8n_production'
           AND session_user = 'n8n_runtime'
           AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls OR rolinherit)
           AND NOT EXISTS (SELECT FROM pg_auth_members WHERE member = pg_roles.oid)
           AND has_schema_privilege(current_user, 'n8n', 'CREATE')
           AND NOT has_schema_privilege(current_user, 'public', 'CREATE')
           AND has_database_privilege(current_user, current_database(), 'CONNECT,CREATE')
           AND NOT has_database_privilege(current_user, current_database(), 'TEMPORARY')
        FROM pg_roles WHERE rolname = current_user;
    """)
    if safe != "t":
        raise ValueError("Verifica el rol restringido, incluido CREATE sobre n8n_production para que n8n pueda inicializar el esquema.")

    updated = re.sub(r"(?m)^DB_POSTGRESDB_HOST=.*$", f"DB_POSTGRESDB_HOST={host}", contents)
    with tempfile.NamedTemporaryFile(mode="w", dir=env_file.parent, prefix=".env.render.n8n.", delete=False) as staging:
        staging.write(updated)
    os.replace(staging.name, env_file)
    print("n8n_production y rol n8n_runtime verificados por TLS. Archivo de Render completado.")


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, KeyError, subprocess.TimeoutExpired) as error:
        if type(error) is ValueError:
            raise SystemExit(str(error)) from None
        raise SystemExit("No se pudo preparar Neon. Comprueba los archivos privados y la conexión.") from None
