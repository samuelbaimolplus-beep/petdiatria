--
-- PostgreSQL database dump
--

\restrict IDDv8UJm6zdm1cyAqpkioGjoPePaR7LrQ20bl1RhunbXqM4q9rYDvxGIVH7i6yA

-- Dumped from database version 17.11
-- Dumped by pg_dump version 17.11

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: petdiatria_revision11_imp01; Type: DATABASE; Schema: -; Owner: -
--

CREATE DATABASE petdiatria_revision11_imp01 WITH TEMPLATE = template0 ENCODING = 'UTF8' LOCALE_PROVIDER = libc LOCALE = 'Spanish_Latin America.1252';


\unrestrict IDDv8UJm6zdm1cyAqpkioGjoPePaR7LrQ20bl1RhunbXqM4q9rYDvxGIVH7i6yA
\connect petdiatria_revision11_imp01
\restrict IDDv8UJm6zdm1cyAqpkioGjoPePaR7LrQ20bl1RhunbXqM4q9rYDvxGIVH7i6yA

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: proteger_cobertura_cobro_imp01(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.proteger_cobertura_cobro_imp01() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_TABLE_NAME='atencion_servicios' THEN
        IF OLD.id_sesion_suscripcion IS NOT NULL THEN
            IF TG_OP='DELETE' THEN RAISE EXCEPTION 'No se elimina una cobertura contratada' USING ERRCODE='23514';
            ELSIF ROW(NEW.id_atencion,NEW.id_servicio,NEW.cantidad,NEW.precio_unitario,NEW.descuento,NEW.id_sesion_suscripcion) IS DISTINCT FROM ROW(OLD.id_atencion,OLD.id_servicio,OLD.cantidad,OLD.precio_unitario,OLD.descuento,OLD.id_sesion_suscripcion) THEN
                RAISE EXCEPTION 'La cobertura de la sesión no se modifica' USING ERRCODE='23514';
            END IF;
        END IF;
    ELSIF TG_TABLE_NAME='cargos' THEN
        IF EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_cargo=OLD.id_cargo) AND (ROW(NEW.id_cuenta,NEW.monto,NEW.descuento) IS DISTINCT FROM ROW(OLD.id_cuenta,OLD.monto,OLD.descuento) OR (NEW.estado NOT IN ('PENDIENTE','PAGADO') AND NOT (NEW.estado='ANULADO' AND NOT EXISTS(SELECT 1 FROM suscripciones WHERE id_cargo=OLD.id_cargo AND fecha_pago IS NOT NULL) AND NOT EXISTS(SELECT 1 FROM aplicacion_pagos WHERE id_cargo=OLD.id_cargo)))) THEN
            RAISE EXCEPTION 'El cargo conserva el importe y titular contratados' USING ERRCODE='23514';
        END IF;
    ELSIF NEW.id_propietario IS DISTINCT FROM OLD.id_propietario AND EXISTS(SELECT 1 FROM cargos c JOIN suscripciones s USING(id_cargo) WHERE c.id_cuenta=OLD.id_cuenta AND s.arquitectura_imp01) THEN
        RAISE EXCEPTION 'La cuenta de la suscripción conserva su propietario' USING ERRCODE='23514';
    END IF;
    IF TG_OP='DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END $$;


--
-- Name: proteger_condiciones_imp01(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.proteger_condiciones_imp01() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_TABLE_NAME='contratos_suscripcion' THEN
        IF NEW.condiciones IS DISTINCT FROM OLD.condiciones OR NEW.id_suscripcion IS DISTINCT FROM OLD.id_suscripcion THEN
            RAISE EXCEPTION 'Las condiciones históricas no se modifican' USING ERRCODE='23514';
        END IF;
    ELSIF TG_TABLE_NAME='sesiones_suscripcion' THEN
        IF ROW(NEW.id_suscripcion,NEW.id_servicio,NEW.numero_sesion,NEW.fecha_programada_original,NEW.fecha_limite) IS DISTINCT FROM ROW(OLD.id_suscripcion,OLD.id_servicio,OLD.numero_sesion,OLD.fecha_programada_original,OLD.fecha_limite) THEN
            RAISE EXCEPTION 'La identidad y programación original de la sesión son históricas' USING ERRCODE='23514';
        END IF;
    ELSIF OLD.arquitectura_imp01 THEN
        IF ROW(NEW.arquitectura_imp01,NEW.id_paciente,NEW.id_propietario,NEW.id_paquete,NEW.inicio_programado,NEW.fecha_inicio,NEW.fecha_fin,NEW.precio_banio,NEW.descuento_porcentaje,NEW.precio_final,NEW.precio_manual,NEW.id_suscripcion_anterior) IS DISTINCT FROM ROW(OLD.arquitectura_imp01,OLD.id_paciente,OLD.id_propietario,OLD.id_paquete,OLD.inicio_programado,OLD.fecha_inicio,OLD.fecha_fin,OLD.precio_banio,OLD.descuento_porcentaje,OLD.precio_final,OLD.precio_manual,OLD.id_suscripcion_anterior) THEN
            RAISE EXCEPTION 'El período contratado conserva sus condiciones originales' USING ERRCODE='23514';
        END IF;
        IF OLD.id_cargo IS NOT NULL AND NEW.id_cargo IS DISTINCT FROM OLD.id_cargo THEN
            RAISE EXCEPTION 'El cargo asociado se conserva' USING ERRCODE='23514';
        END IF;
        IF OLD.fecha_pago IS NOT NULL AND ROW(NEW.fecha_pago,NEW.fecha_contratacion,NEW.id_pago) IS DISTINCT FROM ROW(OLD.fecha_pago,OLD.fecha_contratacion,OLD.id_pago) AND NOT (OLD.id_pago IS NULL AND NEW.id_pago IS NOT NULL AND NEW.fecha_pago=OLD.fecha_pago AND NEW.fecha_contratacion=OLD.fecha_contratacion) THEN
            RAISE EXCEPTION 'El pago contractual se conserva' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END $$;


--
-- Name: proteger_pago_completo_imp01(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.proteger_pago_completo_imp01() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE s record; p record; total numeric;
BEGIN
    IF TG_TABLE_NAME='aplicacion_pagos' THEN
        IF TG_OP='UPDATE' AND EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_cargo=OLD.id_cargo) THEN
            RAISE EXCEPTION 'No se reasigna ni modifica el pago contractual' USING ERRCODE='23514';
        END IF;
        IF TG_OP='DELETE' THEN
            IF EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_cargo=OLD.id_cargo) THEN
                RAISE EXCEPTION 'No se elimina el pago contractual' USING ERRCODE='23514';
            END IF;
            RETURN OLD;
        END IF;
        SELECT * INTO s FROM suscripciones WHERE arquitectura_imp01 AND id_cargo=NEW.id_cargo;
        IF FOUND THEN
            SELECT * INTO p FROM pagos WHERE id_pago=NEW.id_pago;
            SELECT coalesce(sum(monto),0) INTO total FROM detalle_pagos WHERE id_pago=NEW.id_pago;
            IF TG_OP <> 'INSERT' OR s.estado='DESCARTADA' OR p.es_anticipo OR p.estado IS DISTINCT FROM 'COMPLETADO'
               OR p.id_cuenta IS DISTINCT FROM (SELECT id_cuenta FROM cargos WHERE id_cargo=NEW.id_cargo)
               OR p.id_persona_pagador IS NULL OR NEW.monto_aplicado<>s.precio_final OR total<>s.precio_final
               OR EXISTS(SELECT 1 FROM aplicacion_pagos WHERE id_cargo=NEW.id_cargo OR id_pago=NEW.id_pago)
               OR EXISTS(SELECT 1 FROM pago_atencions WHERE id_pago=NEW.id_pago)
               OR EXISTS(SELECT 1 FROM pago_ventas WHERE id_pago=NEW.id_pago) THEN
                RAISE EXCEPTION 'La suscripción exige un único pago completo, sin anticipos' USING ERRCODE='23514';
            END IF;
        END IF;
    ELSIF TG_TABLE_NAME='pagos' THEN
        IF EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_pago=OLD.id_pago) AND
           (TG_OP='DELETE' OR ROW(NEW.estado,NEW.es_anticipo,NEW.id_cuenta,NEW.id_persona_pagador) IS DISTINCT FROM ROW(OLD.estado,OLD.es_anticipo,OLD.id_cuenta,OLD.id_persona_pagador)) THEN
            RAISE EXCEPTION 'No se altera un recibo contractual pagado' USING ERRCODE='23514';
        END IF;
    ELSE
        IF TG_OP <> 'INSERT' AND EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_pago=OLD.id_pago) THEN
            RAISE EXCEPTION 'Los medios del pago contractual no se modifican' USING ERRCODE='23514';
        END IF;
        IF TG_OP <> 'DELETE' AND EXISTS(SELECT 1 FROM suscripciones WHERE arquitectura_imp01 AND id_pago=NEW.id_pago) THEN
            RAISE EXCEPTION 'No se agregan medios a un pago contractual' USING ERRCODE='23514';
        END IF;
    END IF;
    IF TG_OP='DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END $$;


--
-- Name: revision_stock_demo(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.revision_stock_demo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_detalle_compra,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_detalle_compra,'ENTRADA',NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$;


--
-- Name: revision_stock_desconocido(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.revision_stock_desconocido() RETURNS trigger
    LANGUAGE plpgsql
    AS $$ BEGIN PERFORM count(*) FROM movimiento_inventarios; RETURN NEW; END; $$;


--
-- Name: revision_stock_uso_demo(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.revision_stock_uso_demo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_uso,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_uso,'SALIDA',-NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$;


--
-- Name: revision_stock_venta_demo(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.revision_stock_venta_demo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_detalle_venta,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_detalle_venta,'SALIDA',-NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: administracion_medicamentos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.administracion_medicamentos (
    id_uso bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    dosis numeric(10,2),
    unidad_dosis character varying(20),
    via_administracion character varying(50),
    observaciones_clinicas text
);


--
-- Name: ajustes_tiempo_razas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ajustes_tiempo_razas (
    id_ajuste bigint NOT NULL,
    id_tiempo_estimado bigint NOT NULL,
    id_raza bigint NOT NULL,
    duracion_minutos integer
);


--
-- Name: ajustes_tiempo_razas_id_ajuste_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ajustes_tiempo_razas_id_ajuste_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ajustes_tiempo_razas_id_ajuste_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ajustes_tiempo_razas_id_ajuste_seq OWNED BY public.ajustes_tiempo_razas.id_ajuste;


--
-- Name: aplicacion_pagos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.aplicacion_pagos (
    id_aplicacion bigint NOT NULL,
    id_pago bigint NOT NULL,
    id_cargo bigint NOT NULL,
    monto_aplicado numeric(10,2)
);


--
-- Name: aplicacion_pagos_id_aplicacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.aplicacion_pagos_id_aplicacion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: aplicacion_pagos_id_aplicacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.aplicacion_pagos_id_aplicacion_seq OWNED BY public.aplicacion_pagos.id_aplicacion;


--
-- Name: atencion_esteticas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.atencion_esteticas (
    id_atencion bigint NOT NULL,
    modalidad character varying(50),
    estado_pelaje character varying(50),
    caracteristicas_observadas text,
    observaciones_cierre text
);


--
-- Name: atencion_servicios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.atencion_servicios (
    id_atencion_servicio bigint NOT NULL,
    id_atencion bigint NOT NULL,
    id_servicio bigint NOT NULL,
    cantidad integer,
    precio_unitario numeric(10,2),
    descuento numeric(10,2),
    id_sesion_suscripcion bigint,
    motivo_cortesia character varying(255),
    CONSTRAINT cobertura_no_cortesia CHECK (((id_sesion_suscripcion IS NULL) OR (motivo_cortesia IS NULL)))
);


--
-- Name: atencion_servicios_id_atencion_servicio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.atencion_servicios_id_atencion_servicio_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: atencion_servicios_id_atencion_servicio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.atencion_servicios_id_atencion_servicio_seq OWNED BY public.atencion_servicios.id_atencion_servicio;


--
-- Name: atencion_tratamiento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.atencion_tratamiento (
    id_atencion bigint NOT NULL,
    id_tratamiento bigint NOT NULL,
    tipo_relacion character varying(20)
);


--
-- Name: atencion_veterinarias; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.atencion_veterinarias (
    id_atencion bigint NOT NULL,
    motivo_consulta text,
    tipo character varying(50),
    anamnesis text,
    sintomas text,
    examen_fisico text,
    conclusion text,
    fecha_reconsulta timestamp(0) without time zone,
    observaciones_clinicas text
);


--
-- Name: atenciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.atenciones (
    id_atencion bigint NOT NULL,
    id_paciente bigint NOT NULL,
    id_cita bigint,
    fecha_hora_inicio timestamp(0) without time zone,
    fecha_hora_fin timestamp(0) without time zone,
    estado character varying(20),
    observaciones text,
    recomendaciones text,
    total_final numeric(10,2),
    es_urgencia boolean DEFAULT false NOT NULL,
    motivo_urgencia character varying(255),
    id_promocion bigint,
    motivo_gratuidad character varying(255),
    costo_domicilio numeric(10,2)
);


--
-- Name: atenciones_id_atencion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.atenciones_id_atencion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: atenciones_id_atencion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.atenciones_id_atencion_seq OWNED BY public.atenciones.id_atencion;


--
-- Name: auditoria_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.auditoria_logs (
    id bigint NOT NULL,
    id_usuario bigint,
    accion character varying(60) NOT NULL,
    modulo character varying(40) NOT NULL,
    entidad_tipo character varying(255),
    entidad_id character varying(50),
    ip_address character varying(45),
    user_agent text,
    detalles json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    resultado character varying(30) DEFAULT 'EXITO'::character varying NOT NULL,
    descripcion character varying(500)
);


--
-- Name: auditoria_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.auditoria_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: auditoria_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.auditoria_logs_id_seq OWNED BY public.auditoria_logs.id;


--
-- Name: bloqueo_agendas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bloqueo_agendas (
    id_bloqueo bigint NOT NULL,
    id_profesional bigint NOT NULL,
    fecha_hora_inicio timestamp(0) without time zone,
    fecha_hora_fin timestamp(0) without time zone,
    motivo character varying(255)
);


--
-- Name: bloqueo_agendas_id_bloqueo_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bloqueo_agendas_id_bloqueo_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bloqueo_agendas_id_bloqueo_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bloqueo_agendas_id_bloqueo_seq OWNED BY public.bloqueo_agendas.id_bloqueo;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cargos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cargos (
    id_cargo bigint NOT NULL,
    id_cuenta bigint NOT NULL,
    id_tratamiento bigint,
    fecha_hora timestamp(0) without time zone,
    concepto character varying(255),
    monto numeric(10,2),
    descuento numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    estado character varying(20),
    observaciones text
);


--
-- Name: cargos_id_cargo_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cargos_id_cargo_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cargos_id_cargo_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cargos_id_cargo_seq OWNED BY public.cargos.id_cargo;


--
-- Name: cierre_cajas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cierre_cajas (
    id_cierre bigint NOT NULL,
    id_usuario bigint NOT NULL,
    fecha_hora_apertura timestamp(0) without time zone,
    fecha_hora_cierre timestamp(0) without time zone,
    total_registrado numeric(10,2),
    observaciones text,
    periodo_desde timestamp(0) without time zone,
    periodo_hasta timestamp(0) without time zone,
    total_ingresos numeric(12,2),
    total_egresos numeric(12,2),
    efectivo_esperado numeric(12,2),
    efectivo_contado numeric(12,2),
    huella character varying(64)
);


--
-- Name: cierre_cajas_id_cierre_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cierre_cajas_id_cierre_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cierre_cajas_id_cierre_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cierre_cajas_id_cierre_seq OWNED BY public.cierre_cajas.id_cierre;


--
-- Name: cierre_metodos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cierre_metodos (
    id bigint NOT NULL,
    id_cierre bigint NOT NULL,
    id_metodo_pago bigint,
    metodo character varying(100) NOT NULL,
    total numeric(12,2) NOT NULL
);


--
-- Name: cierre_metodos_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cierre_metodos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cierre_metodos_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cierre_metodos_id_seq OWNED BY public.cierre_metodos.id;


--
-- Name: cirugias; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cirugias (
    id_procedimiento bigint NOT NULL,
    tipo_cirugia character varying(50),
    diagnostico_preoperatorio text,
    complicaciones text,
    indicaciones_postoperatorias text,
    resultado character varying(50),
    estado character varying(30) DEFAULT 'PROGRAMADA'::character varying NOT NULL,
    riesgo_asa character varying(20),
    tipo_anestesia character varying(60),
    ayuno_solidos_horas smallint,
    ayuno_liquidos_horas smallint,
    fecha_programada timestamp(0) without time zone,
    id_cirujano bigint,
    id_anestesista bigint,
    autorizacion_firmada boolean DEFAULT false NOT NULL,
    firma_propietario_nombre character varying(150),
    firma_propietario_documento character varying(50),
    observaciones_prequirurgicas text,
    medicamentos_administrados text
);


--
-- Name: citas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.citas (
    id_cita bigint NOT NULL,
    id_paciente bigint NOT NULL,
    id_profesional bigint,
    fecha_hora_inicio timestamp(0) without time zone,
    fecha_hora_fin timestamp(0) without time zone,
    estado character varying(20),
    motivo_cancelacion character varying(255),
    origen character varying(50)
);


--
-- Name: citas_id_cita_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.citas_id_cita_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: citas_id_cita_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.citas_id_cita_seq OWNED BY public.citas.id_cita;


--
-- Name: compras; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.compras (
    id_compra bigint NOT NULL,
    id_proveedor bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    estado character varying(20),
    total numeric(10,2),
    observaciones text
);


--
-- Name: compras_id_compra_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.compras_id_compra_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: compras_id_compra_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.compras_id_compra_seq OWNED BY public.compras.id_compra;


--
-- Name: configuraciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.configuraciones (
    id bigint NOT NULL,
    clave character varying(100) NOT NULL,
    valor text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: configuraciones_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.configuraciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: configuraciones_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.configuraciones_id_seq OWNED BY public.configuraciones.id;


--
-- Name: contratos_suscripcion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.contratos_suscripcion (
    id_contrato bigint NOT NULL,
    id_suscripcion bigint NOT NULL,
    fecha_emision timestamp(0) without time zone NOT NULL,
    fecha_aceptacion timestamp(0) without time zone,
    id_persona_acepta bigint,
    condiciones jsonb NOT NULL,
    archivo_pdf character varying(255),
    archivo_firmado character varying(255)
);


--
-- Name: contratos_suscripcion_id_contrato_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.contratos_suscripcion_id_contrato_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: contratos_suscripcion_id_contrato_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.contratos_suscripcion_id_contrato_seq OWNED BY public.contratos_suscripcion.id_contrato;


--
-- Name: control_caja; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.control_caja (
    id integer NOT NULL
);


--
-- Name: controles_cirugia; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.controles_cirugia (
    id_control bigint NOT NULL,
    id_cirugia bigint NOT NULL,
    id_profesional bigint,
    fecha_control timestamp(0) without time zone NOT NULL,
    estado_herida character varying(50),
    temperatura numeric(5,2),
    peso numeric(10,2),
    evolucion text NOT NULL,
    indicaciones text,
    proximo_control date,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    observaciones text,
    medicamentos_administrados text
);


--
-- Name: controles_cirugia_id_control_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.controles_cirugia_id_control_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: controles_cirugia_id_control_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.controles_cirugia_id_control_seq OWNED BY public.controles_cirugia.id_control;


--
-- Name: cuentas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cuentas (
    id_cuenta bigint NOT NULL,
    id_propietario bigint NOT NULL,
    fecha_apertura date,
    estado character varying(20)
);


--
-- Name: cuentas_id_cuenta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cuentas_id_cuenta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cuentas_id_cuenta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cuentas_id_cuenta_seq OWNED BY public.cuentas.id_cuenta;


--
-- Name: desparasitaciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.desparasitaciones (
    id_procedimiento bigint NOT NULL,
    id_uso bigint NOT NULL,
    tipo character varying(50),
    proxima_dosis date
);


--
-- Name: detalle_citas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_citas (
    id_detalle_cita bigint NOT NULL,
    id_cita bigint NOT NULL,
    id_servicio bigint NOT NULL,
    costo_estimado numeric(10,2),
    tiempo_estimado_minutos integer
);


--
-- Name: detalle_citas_id_detalle_cita_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_citas_id_detalle_cita_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_citas_id_detalle_cita_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_citas_id_detalle_cita_seq OWNED BY public.detalle_citas.id_detalle_cita;


--
-- Name: detalle_compras; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_compras (
    id_detalle_compra bigint NOT NULL,
    id_compra bigint NOT NULL,
    id_producto bigint NOT NULL,
    cantidad numeric(10,2),
    precio_unitario numeric(10,2)
);


--
-- Name: detalle_compras_id_detalle_compra_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_compras_id_detalle_compra_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_compras_id_detalle_compra_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_compras_id_detalle_compra_seq OWNED BY public.detalle_compras.id_detalle_compra;


--
-- Name: detalle_pagos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_pagos (
    id_detalle_pago bigint NOT NULL,
    id_pago bigint NOT NULL,
    id_metodo_pago bigint NOT NULL,
    monto numeric(10,2),
    referencia character varying(100)
);


--
-- Name: detalle_pagos_id_detalle_pago_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_pagos_id_detalle_pago_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_pagos_id_detalle_pago_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_pagos_id_detalle_pago_seq OWNED BY public.detalle_pagos.id_detalle_pago;


--
-- Name: detalle_paquetes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_paquetes (
    id_detalle_paquete bigint NOT NULL,
    id_paquete bigint NOT NULL,
    id_servicio bigint NOT NULL,
    cantidad_incluida integer
);


--
-- Name: detalle_paquetes_id_detalle_paquete_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_paquetes_id_detalle_paquete_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_paquetes_id_detalle_paquete_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_paquetes_id_detalle_paquete_seq OWNED BY public.detalle_paquetes.id_detalle_paquete;


--
-- Name: detalle_recetas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_recetas (
    id_detalle_receta bigint NOT NULL,
    id_receta bigint NOT NULL,
    id_producto bigint NOT NULL,
    dosis numeric(10,2),
    unidad_dosis character varying(20),
    frecuencia character varying(50),
    duracion character varying(50),
    via_administracion character varying(50),
    indicaciones text
);


--
-- Name: detalle_recetas_id_detalle_receta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_recetas_id_detalle_receta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_recetas_id_detalle_receta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_recetas_id_detalle_receta_seq OWNED BY public.detalle_recetas.id_detalle_receta;


--
-- Name: detalle_ventas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detalle_ventas (
    id_detalle_venta bigint NOT NULL,
    id_venta bigint NOT NULL,
    id_producto bigint NOT NULL,
    cantidad numeric(10,2),
    precio_unitario numeric(10,2),
    descuento numeric(10,2) DEFAULT '0'::numeric NOT NULL
);


--
-- Name: detalle_ventas_id_detalle_venta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.detalle_ventas_id_detalle_venta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: detalle_ventas_id_detalle_venta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.detalle_ventas_id_detalle_venta_seq OWNED BY public.detalle_ventas.id_detalle_venta;


--
-- Name: devolucion_pagos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.devolucion_pagos (
    id_devolucion bigint NOT NULL,
    id_pago bigint NOT NULL,
    id_usuario bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    monto numeric(10,2),
    motivo text,
    estado character varying(20)
);


--
-- Name: devolucion_pagos_id_devolucion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.devolucion_pagos_id_devolucion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: devolucion_pagos_id_devolucion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.devolucion_pagos_id_devolucion_seq OWNED BY public.devolucion_pagos.id_devolucion;


--
-- Name: diagnosticos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.diagnosticos (
    id_diagnostico bigint NOT NULL,
    id_atencion bigint NOT NULL,
    nombre character varying(100),
    descripcion text,
    tipo character varying(50),
    observaciones text
);


--
-- Name: diagnosticos_id_diagnostico_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.diagnosticos_id_diagnostico_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: diagnosticos_id_diagnostico_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.diagnosticos_id_diagnostico_seq OWNED BY public.diagnosticos.id_diagnostico;


--
-- Name: egresos_caja; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.egresos_caja (
    id_egreso bigint NOT NULL,
    id_cierre bigint,
    id_usuario bigint NOT NULL,
    monto numeric(10,2) NOT NULL,
    concepto character varying(255) NOT NULL,
    categoria character varying(50) DEFAULT 'GENERAL'::character varying NOT NULL,
    comprobante character varying(100),
    fecha_hora timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: egresos_caja_id_egreso_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.egresos_caja_id_egreso_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: egresos_caja_id_egreso_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.egresos_caja_id_egreso_seq OWNED BY public.egresos_caja.id_egreso;


--
-- Name: especies; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.especies (
    id_especie bigint NOT NULL,
    nombre character varying(50) NOT NULL
);


--
-- Name: especies_id_especie_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.especies_id_especie_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: especies_id_especie_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.especies_id_especie_seq OWNED BY public.especies.id_especie;


--
-- Name: estudio_laboratorios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.estudio_laboratorios (
    id_procedimiento bigint NOT NULL,
    tipo_estudio character varying(50),
    fecha_resultado timestamp(0) without time zone,
    resultado text,
    interpretacion text,
    archivo_adjunto character varying(255),
    nombre_archivo_original character varying(255)
);


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: ficha_medicas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ficha_medicas (
    id_ficha bigint NOT NULL,
    id_paciente bigint NOT NULL,
    fecha_apertura date,
    antecedentes text,
    alergias text,
    enfermedades_previas text,
    cirugias_previas text,
    medicamentos_habituales text,
    observaciones text
);


--
-- Name: ficha_medicas_id_ficha_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ficha_medicas_id_ficha_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ficha_medicas_id_ficha_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ficha_medicas_id_ficha_seq OWNED BY public.ficha_medicas.id_ficha;


--
-- Name: horario_profesionales; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.horario_profesionales (
    id_horario bigint NOT NULL,
    id_profesional bigint NOT NULL,
    dia_semana integer,
    hora_inicio time(0) without time zone,
    hora_fin time(0) without time zone,
    estado character varying(20)
);


--
-- Name: horario_profesionales_id_horario_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.horario_profesionales_id_horario_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: horario_profesionales_id_horario_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.horario_profesionales_id_horario_seq OWNED BY public.horario_profesionales.id_horario;


--
-- Name: internaciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.internaciones (
    id_internacion bigint NOT NULL,
    id_atencion_ingreso bigint NOT NULL,
    fecha_hora_ingreso timestamp(0) without time zone,
    fecha_hora_alta timestamp(0) without time zone,
    motivo text,
    estado character varying(20),
    observaciones text,
    jaula_numero character varying(50)
);


--
-- Name: internaciones_id_internacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.internaciones_id_internacion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: internaciones_id_internacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.internaciones_id_internacion_seq OWNED BY public.internaciones.id_internacion;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: lotes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lotes (
    id_lote bigint NOT NULL,
    id_producto bigint NOT NULL,
    id_detalle_compra bigint,
    numero_lote character varying(50),
    fecha_vencimiento date,
    estado character varying(20),
    numero_normalizado character varying(50)
);


--
-- Name: lotes_id_lote_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lotes_id_lote_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lotes_id_lote_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lotes_id_lote_seq OWNED BY public.lotes.id_lote;


--
-- Name: medicamentos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.medicamentos (
    id_producto bigint NOT NULL,
    principio_activo character varying(100),
    presentacion character varying(50),
    concentracion numeric(10,2),
    unidad_concentracion character varying(20)
);


--
-- Name: metodos_pago; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.metodos_pago (
    id_metodo_pago bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    estado character varying(20)
);


--
-- Name: metodos_pago_id_metodo_pago_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.metodos_pago_id_metodo_pago_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: metodos_pago_id_metodo_pago_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.metodos_pago_id_metodo_pago_seq OWNED BY public.metodos_pago.id_metodo_pago;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: movimiento_inventarios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.movimiento_inventarios (
    id_movimiento bigint NOT NULL,
    id_producto bigint NOT NULL,
    id_lote bigint,
    id_usuario bigint NOT NULL,
    id_detalle_compra bigint,
    id_uso bigint,
    id_detalle_venta bigint,
    fecha_hora timestamp(0) without time zone,
    tipo_movimiento character varying(20),
    cantidad numeric(10,2),
    motivo character varying(50),
    justificacion text,
    id_movimiento_origen bigint,
    id_operacion bigint
);


--
-- Name: movimiento_inventarios_id_movimiento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.movimiento_inventarios_id_movimiento_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: movimiento_inventarios_id_movimiento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.movimiento_inventarios_id_movimiento_seq OWNED BY public.movimiento_inventarios.id_movimiento;


--
-- Name: observaciones_registros; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.observaciones_registros (
    id_observacion bigint NOT NULL,
    id_paciente bigint NOT NULL,
    id_atencion bigint,
    id_procedimiento bigint,
    id_usuario bigint,
    tipo character varying(20) DEFAULT 'CLINICA'::character varying NOT NULL,
    categoria character varying(50),
    observacion text NOT NULL,
    fecha_hora timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: observaciones_registros_id_observacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.observaciones_registros_id_observacion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: observaciones_registros_id_observacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.observaciones_registros_id_observacion_seq OWNED BY public.observaciones_registros.id_observacion;


--
-- Name: operaciones_anticipo; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operaciones_anticipo (
    clave uuid NOT NULL,
    huella character varying(64) NOT NULL
);


--
-- Name: operaciones_inventario; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.operaciones_inventario (
    id_operacion bigint NOT NULL,
    clave uuid NOT NULL,
    id_usuario bigint NOT NULL,
    tipo character varying(30) NOT NULL,
    huella character varying(64) NOT NULL,
    resultado text,
    fecha_hora timestamp(0) without time zone NOT NULL
);


--
-- Name: operaciones_inventario_id_operacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.operaciones_inventario_id_operacion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: operaciones_inventario_id_operacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.operaciones_inventario_id_operacion_seq OWNED BY public.operaciones_inventario.id_operacion;


--
-- Name: pacientes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pacientes (
    id_paciente bigint NOT NULL,
    id_raza bigint NOT NULL,
    id_propietario bigint,
    nombre character varying(100) NOT NULL,
    sexo character varying(10),
    fecha_nacimiento date,
    tamanio character varying(20),
    condicion_reproductiva character varying(50),
    color character varying(50),
    microchip character varying(50),
    fecha_implantacion date,
    estado character varying(20),
    caract_particulares text,
    tipo_pelaje character varying(50),
    comportamiento_normal text,
    recomendaciones text,
    autorizacion_redes boolean DEFAULT false NOT NULL,
    foto character varying(255)
);


--
-- Name: pacientes_id_paciente_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pacientes_id_paciente_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pacientes_id_paciente_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pacientes_id_paciente_seq OWNED BY public.pacientes.id_paciente;


--
-- Name: pago_atencions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pago_atencions (
    id_pago_atencion bigint NOT NULL,
    id_pago bigint NOT NULL,
    id_atencion bigint NOT NULL,
    monto_aplicado numeric(10,2),
    descuento_aplicado numeric(10,2),
    motivo_descuento character varying(255)
);


--
-- Name: pago_atencions_id_pago_atencion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pago_atencions_id_pago_atencion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pago_atencions_id_pago_atencion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pago_atencions_id_pago_atencion_seq OWNED BY public.pago_atencions.id_pago_atencion;


--
-- Name: pago_ventas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pago_ventas (
    id_pago_venta bigint NOT NULL,
    id_pago bigint NOT NULL,
    id_venta bigint NOT NULL,
    monto_aplicado numeric(10,2)
);


--
-- Name: pago_ventas_id_pago_venta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pago_ventas_id_pago_venta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pago_ventas_id_pago_venta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pago_ventas_id_pago_venta_seq OWNED BY public.pago_ventas.id_pago_venta;


--
-- Name: pagos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pagos (
    id_pago bigint NOT NULL,
    id_cuenta bigint,
    id_cierre bigint,
    fecha_hora timestamp(0) without time zone,
    estado character varying(20),
    observaciones text,
    clave_operacion character varying(64),
    operacion_huella character varying(64),
    concepto character varying(255),
    es_anticipo boolean DEFAULT false NOT NULL,
    id_persona_pagador bigint
);


--
-- Name: pagos_id_pago_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pagos_id_pago_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pagos_id_pago_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pagos_id_pago_seq OWNED BY public.pagos.id_pago;


--
-- Name: pagos_paypal; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pagos_paypal (
    id uuid NOT NULL,
    token_acceso character varying(64) NOT NULL,
    id_usuario bigint NOT NULL,
    id_atencion bigint,
    id_pago bigint,
    monto_bob numeric(10,2) NOT NULL,
    monto_usd numeric(10,2) NOT NULL,
    tipo_cambio numeric(14,6) NOT NULL,
    estado character varying(20) DEFAULT 'CREADO'::character varying NOT NULL,
    proveedor_order_id character varying(64),
    proveedor_capture_id character varying(64),
    approval_url text,
    observaciones text,
    detalle_revision text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: paquetes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.paquetes (
    id_paquete bigint NOT NULL,
    nombre character varying(100),
    descripcion text,
    precio numeric(10,2),
    estado character varying(20),
    es_promocion boolean DEFAULT false NOT NULL,
    vigente_desde date,
    vigente_hasta date,
    id_especie_promocion bigint,
    descuento_porcentaje numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tipo_paquete character varying(20),
    frecuencia_dias smallint,
    CONSTRAINT paquete_banios_descuento CHECK (((tipo_paquete IS NULL) OR ((descuento_porcentaje IS NOT NULL) AND (descuento_porcentaje >= (0)::numeric) AND (descuento_porcentaje < (100)::numeric)))),
    CONSTRAINT paquete_banios_modalidad CHECK (((tipo_paquete IS NULL) OR ((NOT es_promocion) AND ((((tipo_paquete)::text = 'BANIOS_SEMANAL'::text) AND (frecuencia_dias = 7)) OR (((tipo_paquete)::text = 'BANIOS_QUINCENAL'::text) AND (frecuencia_dias = 14))))))
);


--
-- Name: paquetes_id_paquete_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.paquetes_id_paquete_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: paquetes_id_paquete_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.paquetes_id_paquete_seq OWNED BY public.paquetes.id_paquete;


--
-- Name: participacion_atencions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.participacion_atencions (
    id_participacion bigint NOT NULL,
    id_atencion bigint NOT NULL,
    id_profesional bigint NOT NULL,
    rol_atencion character varying(50),
    observaciones text
);


--
-- Name: participacion_atencions_id_participacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.participacion_atencions_id_participacion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: participacion_atencions_id_participacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.participacion_atencions_id_participacion_seq OWNED BY public.participacion_atencions.id_participacion;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: permisos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permisos (
    id_permiso bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    descripcion character varying(255),
    modulo character varying(50) DEFAULT 'GENERAL'::character varying NOT NULL,
    codigo character varying(60)
);


--
-- Name: permisos_id_permiso_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.permisos_id_permiso_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: permisos_id_permiso_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.permisos_id_permiso_seq OWNED BY public.permisos.id_permiso;


--
-- Name: personas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personas (
    id_persona bigint NOT NULL,
    documento character varying(50) NOT NULL,
    nombre character varying(100) NOT NULL,
    apellido1 character varying(100) NOT NULL,
    apellido2 character varying(100),
    telefono character varying(20),
    email character varying(100),
    direccion character varying(255)
);


--
-- Name: personas_id_persona_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personas_id_persona_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personas_id_persona_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personas_id_persona_seq OWNED BY public.personas.id_persona;


--
-- Name: procedimientos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.procedimientos (
    id_procedimiento bigint NOT NULL,
    id_atencion bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    descripcion text,
    observaciones text
);


--
-- Name: procedimientos_id_procedimiento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.procedimientos_id_procedimiento_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: procedimientos_id_procedimiento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.procedimientos_id_procedimiento_seq OWNED BY public.procedimientos.id_procedimiento;


--
-- Name: productos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.productos (
    id_producto bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    tipo character varying(50),
    categoria character varying(50),
    marca character varying(50),
    unidad_medida character varying(20),
    descripcion text,
    precio_venta numeric(10,2),
    stock_minimo numeric(10,2),
    control_lotes boolean DEFAULT false NOT NULL,
    estado character varying(20),
    codigo_barra character varying(100),
    uso_catalogo character varying(10),
    precio_compra numeric(10,2)
);


--
-- Name: productos_id_producto_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.productos_id_producto_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: productos_id_producto_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.productos_id_producto_seq OWNED BY public.productos.id_producto;


--
-- Name: profesional_servicio; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.profesional_servicio (
    id_profesional bigint NOT NULL,
    id_servicio bigint NOT NULL,
    estado character varying(20)
);


--
-- Name: profesionales; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.profesionales (
    id_persona bigint NOT NULL,
    especialidad character varying(100),
    registro_profesional character varying(50),
    estado character varying(20)
);


--
-- Name: propietarios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.propietarios (
    id_persona bigint NOT NULL
);


--
-- Name: proveedores; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.proveedores (
    id_proveedor bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    nit character varying(50),
    telefono character varying(20),
    email character varying(100),
    direccion character varying(255),
    estado character varying(20),
    tipo_productos character varying(255),
    nit_normalizado character varying(50)
);


--
-- Name: proveedores_id_proveedor_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.proveedores_id_proveedor_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: proveedores_id_proveedor_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.proveedores_id_proveedor_seq OWNED BY public.proveedores.id_proveedor;


--
-- Name: razas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.razas (
    id_raza bigint NOT NULL,
    id_especie bigint NOT NULL,
    nombre character varying(50) NOT NULL
);


--
-- Name: razas_id_raza_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.razas_id_raza_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: razas_id_raza_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.razas_id_raza_seq OWNED BY public.razas.id_raza;


--
-- Name: recetas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recetas (
    id_receta bigint NOT NULL,
    id_atencion bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    indicaciones_generales text
);


--
-- Name: recetas_id_receta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recetas_id_receta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recetas_id_receta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recetas_id_receta_seq OWNED BY public.recetas.id_receta;


--
-- Name: recordatorios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recordatorios (
    id_recordatorio bigint NOT NULL,
    id_paciente bigint NOT NULL,
    id_servicio bigint,
    id_atencion_origen bigint,
    id_cita bigint,
    tipo character varying(50),
    fecha_hora_programada timestamp(0) without time zone,
    fecha_hora_envio timestamp(0) without time zone,
    medio_envio character varying(50),
    mensaje text,
    estado character varying(20),
    id_profesional bigint
);


--
-- Name: recordatorios_id_recordatorio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recordatorios_id_recordatorio_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recordatorios_id_recordatorio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recordatorios_id_recordatorio_seq OWNED BY public.recordatorios.id_recordatorio;


--
-- Name: registro_accesos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.registro_accesos (
    id_acceso bigint NOT NULL,
    id_usuario bigint,
    nombre_usuario character varying(50) NOT NULL,
    rol character varying(50),
    fecha_ingreso date NOT NULL,
    hora_ingreso time(0) without time zone NOT NULL,
    fecha_hora_cierre timestamp(0) without time zone,
    estado character varying(20) DEFAULT 'ACTIVA'::character varying NOT NULL,
    ip_address character varying(45),
    user_agent text,
    session_id character varying(120),
    last_activity_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: registro_accesos_id_acceso_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.registro_accesos_id_acceso_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: registro_accesos_id_acceso_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.registro_accesos_id_acceso_seq OWNED BY public.registro_accesos.id_acceso;


--
-- Name: registro_signos_vitales; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.registro_signos_vitales (
    id_registro_signos bigint NOT NULL,
    id_atencion bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    peso numeric(10,2),
    temperatura numeric(5,2),
    frecuencia_cardiaca integer,
    frecuencia_respiratoria integer
);


--
-- Name: registro_signos_vitales_id_registro_signos_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.registro_signos_vitales_id_registro_signos_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: registro_signos_vitales_id_registro_signos_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.registro_signos_vitales_id_registro_signos_seq OWNED BY public.registro_signos_vitales.id_registro_signos;


--
-- Name: rol_permiso; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rol_permiso (
    id_rol bigint NOT NULL,
    id_permiso bigint NOT NULL
);


--
-- Name: roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.roles (
    id_rol bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    descripcion character varying(255),
    estado character varying(20) DEFAULT 'ACTIVO'::character varying NOT NULL,
    permisos_configurados boolean DEFAULT false NOT NULL
);


--
-- Name: roles_id_rol_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.roles_id_rol_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: roles_id_rol_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.roles_id_rol_seq OWNED BY public.roles.id_rol;


--
-- Name: seguimiento_internaciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.seguimiento_internaciones (
    id_seguimiento bigint NOT NULL,
    id_internacion bigint NOT NULL,
    id_profesional bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    cuidados text,
    observaciones text,
    temperatura numeric(4,1),
    frecuencia_cardiaca integer,
    frecuencia_respiratoria integer,
    peso numeric(5,2),
    estado_animo character varying(50),
    alimentacion character varying(50),
    hidratacion character varying(50),
    deposiciones character varying(50),
    orina character varying(50)
);


--
-- Name: seguimiento_internaciones_id_seguimiento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.seguimiento_internaciones_id_seguimiento_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: seguimiento_internaciones_id_seguimiento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.seguimiento_internaciones_id_seguimiento_seq OWNED BY public.seguimiento_internaciones.id_seguimiento;


--
-- Name: servicio_domicilios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.servicio_domicilios (
    id_servicio_domicilio bigint NOT NULL,
    id_cita bigint NOT NULL,
    direccion character varying(255),
    referencia character varying(255),
    distancia_estimada numeric(10,2),
    costo_domicilio numeric(10,2),
    estado character varying(20),
    id_vehiculo bigint,
    notas_solicitud text,
    conformidad text
);


--
-- Name: servicio_domicilios_id_servicio_domicilio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.servicio_domicilios_id_servicio_domicilio_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: servicio_domicilios_id_servicio_domicilio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.servicio_domicilios_id_servicio_domicilio_seq OWNED BY public.servicio_domicilios.id_servicio_domicilio;


--
-- Name: servicios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.servicios (
    id_servicio bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    categoria character varying(50),
    descripcion text,
    observaciones text,
    precio_base numeric(10,2),
    disponible_domicilio boolean DEFAULT false NOT NULL,
    estado character varying(20),
    es_banio boolean DEFAULT false NOT NULL
);


--
-- Name: servicios_id_servicio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.servicios_id_servicio_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: servicios_id_servicio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.servicios_id_servicio_seq OWNED BY public.servicios.id_servicio;


--
-- Name: sesiones_suscripcion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sesiones_suscripcion (
    id_sesion bigint NOT NULL,
    id_suscripcion bigint NOT NULL,
    id_servicio bigint NOT NULL,
    id_cita bigint,
    id_atencion bigint,
    numero_sesion smallint NOT NULL,
    fecha_programada_original timestamp(0) without time zone NOT NULL,
    fecha_limite date NOT NULL,
    estado character varying(30) DEFAULT 'PROGRAMADA'::character varying NOT NULL,
    responsabilidad character varying(15),
    motivo text,
    fecha_solicitud_reprogramacion timestamp(0) without time zone,
    id_profesional_propuesto bigint NOT NULL,
    CONSTRAINT sesion_suscripcion_estado CHECK ((((estado)::text = ANY ((ARRAY['PROGRAMADA'::character varying, 'EN_ATENCION'::character varying, 'REALIZADA'::character varying, 'PERDIDA'::character varying, 'PENDIENTE_REPROGRAMACION'::character varying])::text[])) AND ((responsabilidad IS NULL) OR ((responsabilidad)::text = ANY ((ARRAY['PROPIETARIO'::character varying, 'VETERINARIA'::character varying])::text[])))))
);


--
-- Name: sesiones_suscripcion_id_sesion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.sesiones_suscripcion_id_sesion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: sesiones_suscripcion_id_sesion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.sesiones_suscripcion_id_sesion_seq OWNED BY public.sesiones_suscripcion.id_sesion;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: suscripciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.suscripciones (
    id_suscripcion bigint NOT NULL,
    id_paciente bigint NOT NULL,
    id_paquete bigint NOT NULL,
    fecha_inicio date,
    fecha_fin date,
    estado character varying(20),
    arquitectura_imp01 boolean DEFAULT false NOT NULL,
    id_propietario bigint,
    fecha_contratacion timestamp(0) without time zone,
    fecha_pago timestamp(0) without time zone,
    inicio_programado timestamp(0) without time zone,
    fecha_finalizacion timestamp(0) without time zone,
    precio_banio numeric(10,2),
    descuento_porcentaje numeric(5,2),
    precio_final numeric(10,2),
    precio_manual boolean,
    renovacion_automatica boolean DEFAULT false NOT NULL,
    tipo_renovacion character varying(12),
    hora_habitual time(0) without time zone,
    dia_habitual smallint,
    id_suscripcion_anterior bigint,
    id_cargo bigint,
    periodo_efectivo tsrange GENERATED ALWAYS AS (
CASE
    WHEN (arquitectura_imp01 AND (fecha_pago IS NOT NULL)) THEN tsrange(inicio_programado, LEAST(COALESCE(fecha_finalizacion, ((fecha_fin)::timestamp without time zone + '1 day'::interval)), ((fecha_fin)::timestamp without time zone + '1 day'::interval)), '[)'::text)
    ELSE NULL::tsrange
END) STORED,
    fecha_propuesta timestamp(0) without time zone,
    fecha_descarte timestamp(0) without time zone,
    id_usuario_descarte bigint,
    motivo_descarte text,
    propuesta_huella character varying(64),
    referencia_demostracion character varying(80),
    id_pago bigint,
    CONSTRAINT suscripcion_imp01_datos CHECK (((NOT arquitectura_imp01) OR ((id_propietario IS NOT NULL) AND (fecha_propuesta IS NOT NULL) AND (inicio_programado IS NOT NULL) AND (fecha_inicio IS NOT NULL) AND (fecha_fin >= fecha_inicio) AND (precio_banio IS NOT NULL) AND (precio_manual IS NOT NULL) AND (precio_final IS NOT NULL) AND (precio_final > (0)::numeric) AND (descuento_porcentaje IS NOT NULL) AND (descuento_porcentaje >= (0)::numeric) AND (descuento_porcentaje < (100)::numeric) AND (((fecha_pago IS NULL) AND (fecha_contratacion IS NULL) AND (id_pago IS NULL) AND ((estado)::text = ANY ((ARRAY['PENDIENTE_PAGO'::character varying, 'DESCARTADA'::character varying])::text[]))) OR ((fecha_pago IS NOT NULL) AND (fecha_contratacion IS NOT NULL) AND (id_pago IS NOT NULL) AND (id_cargo IS NOT NULL) AND ((estado)::text = ANY ((ARRAY['PROGRAMADA'::character varying, 'ACTIVA'::character varying, 'COMPLETADA'::character varying, 'VENCIDA'::character varying, 'RECUPERACION'::character varying])::text[])))) AND (((estado)::text <> 'DESCARTADA'::text) OR ((fecha_descarte IS NOT NULL) AND (id_usuario_descarte IS NOT NULL) AND (length(TRIM(BOTH FROM motivo_descarte)) > 0))))))
);


--
-- Name: suscripciones_id_suscripcion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.suscripciones_id_suscripcion_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: suscripciones_id_suscripcion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.suscripciones_id_suscripcion_seq OWNED BY public.suscripciones.id_suscripcion;


--
-- Name: tarifas_servicio_especie; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tarifas_servicio_especie (
    id_servicio bigint NOT NULL,
    id_especie bigint NOT NULL,
    precio numeric(10,2) NOT NULL
);


--
-- Name: tiempos_estimados; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tiempos_estimados (
    id_tiempo_estimado bigint NOT NULL,
    id_servicio bigint NOT NULL,
    id_especie bigint NOT NULL,
    peso_min numeric(10,2),
    peso_max numeric(10,2),
    duracion_minutos integer
);


--
-- Name: tiempos_estimados_id_tiempo_estimado_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tiempos_estimados_id_tiempo_estimado_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tiempos_estimados_id_tiempo_estimado_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tiempos_estimados_id_tiempo_estimado_seq OWNED BY public.tiempos_estimados.id_tiempo_estimado;


--
-- Name: tratamientos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tratamientos (
    id_tratamiento bigint NOT NULL,
    id_paciente bigint NOT NULL,
    descripcion text,
    indicaciones text,
    fecha_inicio date,
    fecha_fin date,
    estado character varying(20),
    observaciones text,
    medicamento character varying(255),
    dosis character varying(255),
    frecuencia character varying(255),
    via_administracion character varying(255),
    duracion_dias integer
);


--
-- Name: tratamientos_id_tratamiento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tratamientos_id_tratamiento_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tratamientos_id_tratamiento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tratamientos_id_tratamiento_seq OWNED BY public.tratamientos.id_tratamiento;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: uso_producto_atencions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.uso_producto_atencions (
    id_uso bigint NOT NULL,
    id_atencion bigint NOT NULL,
    id_producto bigint NOT NULL,
    id_lote bigint,
    cantidad numeric(10,2),
    observaciones text
);


--
-- Name: uso_producto_atencions_id_uso_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.uso_producto_atencions_id_uso_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: uso_producto_atencions_id_uso_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.uso_producto_atencions_id_uso_seq OWNED BY public.uso_producto_atencions.id_uso;


--
-- Name: usuario_rol; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.usuario_rol (
    id_usuario bigint NOT NULL,
    id_rol bigint NOT NULL
);


--
-- Name: usuarios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.usuarios (
    id_usuario bigint NOT NULL,
    id_persona bigint NOT NULL,
    nombre_usuario character varying(50) NOT NULL,
    password_hash character varying(255) NOT NULL,
    estado character varying(20),
    ultimo_acceso timestamp(0) without time zone,
    email_verified_at timestamp(0) without time zone,
    email_verification_token character varying(64),
    email_verification_expires_at timestamp(0) without time zone,
    two_factor_secret text,
    two_factor_confirmed_at timestamp(0) without time zone,
    two_factor_recovery_codes text
);


--
-- Name: usuarios_id_usuario_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.usuarios_id_usuario_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: usuarios_id_usuario_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.usuarios_id_usuario_seq OWNED BY public.usuarios.id_usuario;


--
-- Name: vacunaciones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vacunaciones (
    id_procedimiento bigint NOT NULL,
    id_uso bigint NOT NULL,
    proxima_dosis date,
    sitio_aplicacion character varying(100)
);


--
-- Name: vehiculos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehiculos (
    id_vehiculo bigint NOT NULL,
    placa character varying(30) NOT NULL,
    modelo character varying(100) NOT NULL,
    estado character varying(20) DEFAULT 'DISPONIBLE'::character varying NOT NULL
);


--
-- Name: vehiculos_id_vehiculo_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehiculos_id_vehiculo_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehiculos_id_vehiculo_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehiculos_id_vehiculo_seq OWNED BY public.vehiculos.id_vehiculo;


--
-- Name: ventas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ventas (
    id_venta bigint NOT NULL,
    id_propietario bigint,
    id_usuario bigint NOT NULL,
    fecha_hora timestamp(0) without time zone,
    estado character varying(20),
    total numeric(10,2),
    observaciones text
);


--
-- Name: ventas_id_venta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ventas_id_venta_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ventas_id_venta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ventas_id_venta_seq OWNED BY public.ventas.id_venta;


--
-- Name: ajustes_tiempo_razas id_ajuste; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ajustes_tiempo_razas ALTER COLUMN id_ajuste SET DEFAULT nextval('public.ajustes_tiempo_razas_id_ajuste_seq'::regclass);


--
-- Name: aplicacion_pagos id_aplicacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.aplicacion_pagos ALTER COLUMN id_aplicacion SET DEFAULT nextval('public.aplicacion_pagos_id_aplicacion_seq'::regclass);


--
-- Name: atencion_servicios id_atencion_servicio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios ALTER COLUMN id_atencion_servicio SET DEFAULT nextval('public.atencion_servicios_id_atencion_servicio_seq'::regclass);


--
-- Name: atenciones id_atencion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atenciones ALTER COLUMN id_atencion SET DEFAULT nextval('public.atenciones_id_atencion_seq'::regclass);


--
-- Name: auditoria_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditoria_logs ALTER COLUMN id SET DEFAULT nextval('public.auditoria_logs_id_seq'::regclass);


--
-- Name: bloqueo_agendas id_bloqueo; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bloqueo_agendas ALTER COLUMN id_bloqueo SET DEFAULT nextval('public.bloqueo_agendas_id_bloqueo_seq'::regclass);


--
-- Name: cargos id_cargo; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cargos ALTER COLUMN id_cargo SET DEFAULT nextval('public.cargos_id_cargo_seq'::regclass);


--
-- Name: cierre_cajas id_cierre; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_cajas ALTER COLUMN id_cierre SET DEFAULT nextval('public.cierre_cajas_id_cierre_seq'::regclass);


--
-- Name: cierre_metodos id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_metodos ALTER COLUMN id SET DEFAULT nextval('public.cierre_metodos_id_seq'::regclass);


--
-- Name: citas id_cita; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.citas ALTER COLUMN id_cita SET DEFAULT nextval('public.citas_id_cita_seq'::regclass);


--
-- Name: compras id_compra; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.compras ALTER COLUMN id_compra SET DEFAULT nextval('public.compras_id_compra_seq'::regclass);


--
-- Name: configuraciones id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuraciones ALTER COLUMN id SET DEFAULT nextval('public.configuraciones_id_seq'::regclass);


--
-- Name: contratos_suscripcion id_contrato; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contratos_suscripcion ALTER COLUMN id_contrato SET DEFAULT nextval('public.contratos_suscripcion_id_contrato_seq'::regclass);


--
-- Name: controles_cirugia id_control; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.controles_cirugia ALTER COLUMN id_control SET DEFAULT nextval('public.controles_cirugia_id_control_seq'::regclass);


--
-- Name: cuentas id_cuenta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cuentas ALTER COLUMN id_cuenta SET DEFAULT nextval('public.cuentas_id_cuenta_seq'::regclass);


--
-- Name: detalle_citas id_detalle_cita; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_citas ALTER COLUMN id_detalle_cita SET DEFAULT nextval('public.detalle_citas_id_detalle_cita_seq'::regclass);


--
-- Name: detalle_compras id_detalle_compra; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_compras ALTER COLUMN id_detalle_compra SET DEFAULT nextval('public.detalle_compras_id_detalle_compra_seq'::regclass);


--
-- Name: detalle_pagos id_detalle_pago; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_pagos ALTER COLUMN id_detalle_pago SET DEFAULT nextval('public.detalle_pagos_id_detalle_pago_seq'::regclass);


--
-- Name: detalle_paquetes id_detalle_paquete; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_paquetes ALTER COLUMN id_detalle_paquete SET DEFAULT nextval('public.detalle_paquetes_id_detalle_paquete_seq'::regclass);


--
-- Name: detalle_recetas id_detalle_receta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_recetas ALTER COLUMN id_detalle_receta SET DEFAULT nextval('public.detalle_recetas_id_detalle_receta_seq'::regclass);


--
-- Name: detalle_ventas id_detalle_venta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_ventas ALTER COLUMN id_detalle_venta SET DEFAULT nextval('public.detalle_ventas_id_detalle_venta_seq'::regclass);


--
-- Name: devolucion_pagos id_devolucion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devolucion_pagos ALTER COLUMN id_devolucion SET DEFAULT nextval('public.devolucion_pagos_id_devolucion_seq'::regclass);


--
-- Name: diagnosticos id_diagnostico; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.diagnosticos ALTER COLUMN id_diagnostico SET DEFAULT nextval('public.diagnosticos_id_diagnostico_seq'::regclass);


--
-- Name: egresos_caja id_egreso; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.egresos_caja ALTER COLUMN id_egreso SET DEFAULT nextval('public.egresos_caja_id_egreso_seq'::regclass);


--
-- Name: especies id_especie; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.especies ALTER COLUMN id_especie SET DEFAULT nextval('public.especies_id_especie_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: ficha_medicas id_ficha; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ficha_medicas ALTER COLUMN id_ficha SET DEFAULT nextval('public.ficha_medicas_id_ficha_seq'::regclass);


--
-- Name: horario_profesionales id_horario; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horario_profesionales ALTER COLUMN id_horario SET DEFAULT nextval('public.horario_profesionales_id_horario_seq'::regclass);


--
-- Name: internaciones id_internacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.internaciones ALTER COLUMN id_internacion SET DEFAULT nextval('public.internaciones_id_internacion_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: lotes id_lote; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lotes ALTER COLUMN id_lote SET DEFAULT nextval('public.lotes_id_lote_seq'::regclass);


--
-- Name: metodos_pago id_metodo_pago; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.metodos_pago ALTER COLUMN id_metodo_pago SET DEFAULT nextval('public.metodos_pago_id_metodo_pago_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: movimiento_inventarios id_movimiento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios ALTER COLUMN id_movimiento SET DEFAULT nextval('public.movimiento_inventarios_id_movimiento_seq'::regclass);


--
-- Name: observaciones_registros id_observacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros ALTER COLUMN id_observacion SET DEFAULT nextval('public.observaciones_registros_id_observacion_seq'::regclass);


--
-- Name: operaciones_inventario id_operacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operaciones_inventario ALTER COLUMN id_operacion SET DEFAULT nextval('public.operaciones_inventario_id_operacion_seq'::regclass);


--
-- Name: pacientes id_paciente; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pacientes ALTER COLUMN id_paciente SET DEFAULT nextval('public.pacientes_id_paciente_seq'::regclass);


--
-- Name: pago_atencions id_pago_atencion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_atencions ALTER COLUMN id_pago_atencion SET DEFAULT nextval('public.pago_atencions_id_pago_atencion_seq'::regclass);


--
-- Name: pago_ventas id_pago_venta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_ventas ALTER COLUMN id_pago_venta SET DEFAULT nextval('public.pago_ventas_id_pago_venta_seq'::regclass);


--
-- Name: pagos id_pago; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos ALTER COLUMN id_pago SET DEFAULT nextval('public.pagos_id_pago_seq'::regclass);


--
-- Name: paquetes id_paquete; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.paquetes ALTER COLUMN id_paquete SET DEFAULT nextval('public.paquetes_id_paquete_seq'::regclass);


--
-- Name: participacion_atencions id_participacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.participacion_atencions ALTER COLUMN id_participacion SET DEFAULT nextval('public.participacion_atencions_id_participacion_seq'::regclass);


--
-- Name: permisos id_permiso; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permisos ALTER COLUMN id_permiso SET DEFAULT nextval('public.permisos_id_permiso_seq'::regclass);


--
-- Name: personas id_persona; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personas ALTER COLUMN id_persona SET DEFAULT nextval('public.personas_id_persona_seq'::regclass);


--
-- Name: procedimientos id_procedimiento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.procedimientos ALTER COLUMN id_procedimiento SET DEFAULT nextval('public.procedimientos_id_procedimiento_seq'::regclass);


--
-- Name: productos id_producto; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.productos ALTER COLUMN id_producto SET DEFAULT nextval('public.productos_id_producto_seq'::regclass);


--
-- Name: proveedores id_proveedor; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proveedores ALTER COLUMN id_proveedor SET DEFAULT nextval('public.proveedores_id_proveedor_seq'::regclass);


--
-- Name: razas id_raza; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.razas ALTER COLUMN id_raza SET DEFAULT nextval('public.razas_id_raza_seq'::regclass);


--
-- Name: recetas id_receta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recetas ALTER COLUMN id_receta SET DEFAULT nextval('public.recetas_id_receta_seq'::regclass);


--
-- Name: recordatorios id_recordatorio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios ALTER COLUMN id_recordatorio SET DEFAULT nextval('public.recordatorios_id_recordatorio_seq'::regclass);


--
-- Name: registro_accesos id_acceso; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_accesos ALTER COLUMN id_acceso SET DEFAULT nextval('public.registro_accesos_id_acceso_seq'::regclass);


--
-- Name: registro_signos_vitales id_registro_signos; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_signos_vitales ALTER COLUMN id_registro_signos SET DEFAULT nextval('public.registro_signos_vitales_id_registro_signos_seq'::regclass);


--
-- Name: roles id_rol; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles ALTER COLUMN id_rol SET DEFAULT nextval('public.roles_id_rol_seq'::regclass);


--
-- Name: seguimiento_internaciones id_seguimiento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.seguimiento_internaciones ALTER COLUMN id_seguimiento SET DEFAULT nextval('public.seguimiento_internaciones_id_seguimiento_seq'::regclass);


--
-- Name: servicio_domicilios id_servicio_domicilio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicio_domicilios ALTER COLUMN id_servicio_domicilio SET DEFAULT nextval('public.servicio_domicilios_id_servicio_domicilio_seq'::regclass);


--
-- Name: servicios id_servicio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicios ALTER COLUMN id_servicio SET DEFAULT nextval('public.servicios_id_servicio_seq'::regclass);


--
-- Name: sesiones_suscripcion id_sesion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion ALTER COLUMN id_sesion SET DEFAULT nextval('public.sesiones_suscripcion_id_sesion_seq'::regclass);


--
-- Name: suscripciones id_suscripcion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones ALTER COLUMN id_suscripcion SET DEFAULT nextval('public.suscripciones_id_suscripcion_seq'::regclass);


--
-- Name: tiempos_estimados id_tiempo_estimado; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tiempos_estimados ALTER COLUMN id_tiempo_estimado SET DEFAULT nextval('public.tiempos_estimados_id_tiempo_estimado_seq'::regclass);


--
-- Name: tratamientos id_tratamiento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamientos ALTER COLUMN id_tratamiento SET DEFAULT nextval('public.tratamientos_id_tratamiento_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: uso_producto_atencions id_uso; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.uso_producto_atencions ALTER COLUMN id_uso SET DEFAULT nextval('public.uso_producto_atencions_id_uso_seq'::regclass);


--
-- Name: usuarios id_usuario; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios ALTER COLUMN id_usuario SET DEFAULT nextval('public.usuarios_id_usuario_seq'::regclass);


--
-- Name: vehiculos id_vehiculo; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehiculos ALTER COLUMN id_vehiculo SET DEFAULT nextval('public.vehiculos_id_vehiculo_seq'::regclass);


--
-- Name: ventas id_venta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ventas ALTER COLUMN id_venta SET DEFAULT nextval('public.ventas_id_venta_seq'::regclass);


--
-- Name: administracion_medicamentos administracion_medicamentos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administracion_medicamentos
    ADD CONSTRAINT administracion_medicamentos_pkey PRIMARY KEY (id_uso);


--
-- Name: ajustes_tiempo_razas ajustes_tiempo_razas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ajustes_tiempo_razas
    ADD CONSTRAINT ajustes_tiempo_razas_pkey PRIMARY KEY (id_ajuste);


--
-- Name: aplicacion_pagos aplicacion_pagos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.aplicacion_pagos
    ADD CONSTRAINT aplicacion_pagos_pkey PRIMARY KEY (id_aplicacion);


--
-- Name: atencion_esteticas atencion_esteticas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_esteticas
    ADD CONSTRAINT atencion_esteticas_pkey PRIMARY KEY (id_atencion);


--
-- Name: atencion_servicios atencion_servicios_id_sesion_suscripcion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios
    ADD CONSTRAINT atencion_servicios_id_sesion_suscripcion_unique UNIQUE (id_sesion_suscripcion);


--
-- Name: atencion_servicios atencion_servicios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios
    ADD CONSTRAINT atencion_servicios_pkey PRIMARY KEY (id_atencion_servicio);


--
-- Name: atencion_tratamiento atencion_tratamiento_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_tratamiento
    ADD CONSTRAINT atencion_tratamiento_pkey PRIMARY KEY (id_atencion, id_tratamiento);


--
-- Name: atencion_veterinarias atencion_veterinarias_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_veterinarias
    ADD CONSTRAINT atencion_veterinarias_pkey PRIMARY KEY (id_atencion);


--
-- Name: atenciones atenciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atenciones
    ADD CONSTRAINT atenciones_pkey PRIMARY KEY (id_atencion);


--
-- Name: auditoria_logs auditoria_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditoria_logs
    ADD CONSTRAINT auditoria_logs_pkey PRIMARY KEY (id);


--
-- Name: bloqueo_agendas bloqueo_agendas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bloqueo_agendas
    ADD CONSTRAINT bloqueo_agendas_pkey PRIMARY KEY (id_bloqueo);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: cargos cargos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cargos
    ADD CONSTRAINT cargos_pkey PRIMARY KEY (id_cargo);


--
-- Name: cierre_cajas cierre_cajas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_cajas
    ADD CONSTRAINT cierre_cajas_pkey PRIMARY KEY (id_cierre);


--
-- Name: cierre_metodos cierre_metodos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_metodos
    ADD CONSTRAINT cierre_metodos_pkey PRIMARY KEY (id);


--
-- Name: cirugias cirugias_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cirugias
    ADD CONSTRAINT cirugias_pkey PRIMARY KEY (id_procedimiento);


--
-- Name: citas citas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.citas
    ADD CONSTRAINT citas_pkey PRIMARY KEY (id_cita);


--
-- Name: compras compras_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.compras
    ADD CONSTRAINT compras_pkey PRIMARY KEY (id_compra);


--
-- Name: configuraciones configuraciones_clave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuraciones
    ADD CONSTRAINT configuraciones_clave_unique UNIQUE (clave);


--
-- Name: configuraciones configuraciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuraciones
    ADD CONSTRAINT configuraciones_pkey PRIMARY KEY (id);


--
-- Name: contratos_suscripcion contratos_suscripcion_id_suscripcion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contratos_suscripcion
    ADD CONSTRAINT contratos_suscripcion_id_suscripcion_unique UNIQUE (id_suscripcion);


--
-- Name: contratos_suscripcion contratos_suscripcion_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contratos_suscripcion
    ADD CONSTRAINT contratos_suscripcion_pkey PRIMARY KEY (id_contrato);


--
-- Name: control_caja control_caja_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.control_caja
    ADD CONSTRAINT control_caja_pkey PRIMARY KEY (id);


--
-- Name: controles_cirugia controles_cirugia_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.controles_cirugia
    ADD CONSTRAINT controles_cirugia_pkey PRIMARY KEY (id_control);


--
-- Name: cuentas cuentas_id_propietario_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cuentas
    ADD CONSTRAINT cuentas_id_propietario_unique UNIQUE (id_propietario);


--
-- Name: cuentas cuentas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cuentas
    ADD CONSTRAINT cuentas_pkey PRIMARY KEY (id_cuenta);


--
-- Name: desparasitaciones desparasitaciones_id_uso_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.desparasitaciones
    ADD CONSTRAINT desparasitaciones_id_uso_unique UNIQUE (id_uso);


--
-- Name: desparasitaciones desparasitaciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.desparasitaciones
    ADD CONSTRAINT desparasitaciones_pkey PRIMARY KEY (id_procedimiento);


--
-- Name: detalle_citas detalle_citas_id_cita_id_servicio_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_citas
    ADD CONSTRAINT detalle_citas_id_cita_id_servicio_unique UNIQUE (id_cita, id_servicio);


--
-- Name: detalle_citas detalle_citas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_citas
    ADD CONSTRAINT detalle_citas_pkey PRIMARY KEY (id_detalle_cita);


--
-- Name: detalle_compras detalle_compras_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_compras
    ADD CONSTRAINT detalle_compras_pkey PRIMARY KEY (id_detalle_compra);


--
-- Name: detalle_pagos detalle_pagos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_pagos
    ADD CONSTRAINT detalle_pagos_pkey PRIMARY KEY (id_detalle_pago);


--
-- Name: detalle_paquetes detalle_paquetes_id_paquete_id_servicio_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_paquetes
    ADD CONSTRAINT detalle_paquetes_id_paquete_id_servicio_unique UNIQUE (id_paquete, id_servicio);


--
-- Name: detalle_paquetes detalle_paquetes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_paquetes
    ADD CONSTRAINT detalle_paquetes_pkey PRIMARY KEY (id_detalle_paquete);


--
-- Name: detalle_recetas detalle_recetas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_recetas
    ADD CONSTRAINT detalle_recetas_pkey PRIMARY KEY (id_detalle_receta);


--
-- Name: detalle_ventas detalle_ventas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_ventas
    ADD CONSTRAINT detalle_ventas_pkey PRIMARY KEY (id_detalle_venta);


--
-- Name: devolucion_pagos devolucion_pagos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devolucion_pagos
    ADD CONSTRAINT devolucion_pagos_pkey PRIMARY KEY (id_devolucion);


--
-- Name: diagnosticos diagnosticos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.diagnosticos
    ADD CONSTRAINT diagnosticos_pkey PRIMARY KEY (id_diagnostico);


--
-- Name: egresos_caja egresos_caja_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.egresos_caja
    ADD CONSTRAINT egresos_caja_pkey PRIMARY KEY (id_egreso);


--
-- Name: especies especies_nombre_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.especies
    ADD CONSTRAINT especies_nombre_unique UNIQUE (nombre);


--
-- Name: especies especies_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.especies
    ADD CONSTRAINT especies_pkey PRIMARY KEY (id_especie);


--
-- Name: estudio_laboratorios estudio_laboratorios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_laboratorios
    ADD CONSTRAINT estudio_laboratorios_pkey PRIMARY KEY (id_procedimiento);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: ficha_medicas ficha_medicas_id_paciente_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ficha_medicas
    ADD CONSTRAINT ficha_medicas_id_paciente_unique UNIQUE (id_paciente);


--
-- Name: ficha_medicas ficha_medicas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ficha_medicas
    ADD CONSTRAINT ficha_medicas_pkey PRIMARY KEY (id_ficha);


--
-- Name: horario_profesionales horario_profesionales_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horario_profesionales
    ADD CONSTRAINT horario_profesionales_pkey PRIMARY KEY (id_horario);


--
-- Name: internaciones internaciones_id_atencion_ingreso_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.internaciones
    ADD CONSTRAINT internaciones_id_atencion_ingreso_unique UNIQUE (id_atencion_ingreso);


--
-- Name: internaciones internaciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.internaciones
    ADD CONSTRAINT internaciones_pkey PRIMARY KEY (id_internacion);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: lotes lotes_id_producto_numero_normalizado_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lotes
    ADD CONSTRAINT lotes_id_producto_numero_normalizado_unique UNIQUE (id_producto, numero_normalizado);


--
-- Name: lotes lotes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lotes
    ADD CONSTRAINT lotes_pkey PRIMARY KEY (id_lote);


--
-- Name: medicamentos medicamentos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.medicamentos
    ADD CONSTRAINT medicamentos_pkey PRIMARY KEY (id_producto);


--
-- Name: metodos_pago metodos_pago_nombre_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.metodos_pago
    ADD CONSTRAINT metodos_pago_nombre_unique UNIQUE (nombre);


--
-- Name: metodos_pago metodos_pago_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.metodos_pago
    ADD CONSTRAINT metodos_pago_pkey PRIMARY KEY (id_metodo_pago);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: movimiento_inventarios movimiento_inventarios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_pkey PRIMARY KEY (id_movimiento);


--
-- Name: observaciones_registros observaciones_registros_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros
    ADD CONSTRAINT observaciones_registros_pkey PRIMARY KEY (id_observacion);


--
-- Name: operaciones_anticipo operaciones_anticipo_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operaciones_anticipo
    ADD CONSTRAINT operaciones_anticipo_pkey PRIMARY KEY (clave);


--
-- Name: operaciones_inventario operaciones_inventario_clave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operaciones_inventario
    ADD CONSTRAINT operaciones_inventario_clave_unique UNIQUE (clave);


--
-- Name: operaciones_inventario operaciones_inventario_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operaciones_inventario
    ADD CONSTRAINT operaciones_inventario_pkey PRIMARY KEY (id_operacion);


--
-- Name: pacientes pacientes_microchip_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pacientes
    ADD CONSTRAINT pacientes_microchip_unique UNIQUE (microchip);


--
-- Name: pacientes pacientes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pacientes
    ADD CONSTRAINT pacientes_pkey PRIMARY KEY (id_paciente);


--
-- Name: pago_atencions pago_atencions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_atencions
    ADD CONSTRAINT pago_atencions_pkey PRIMARY KEY (id_pago_atencion);


--
-- Name: pago_ventas pago_ventas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_ventas
    ADD CONSTRAINT pago_ventas_pkey PRIMARY KEY (id_pago_venta);


--
-- Name: pagos pagos_clave_operacion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos
    ADD CONSTRAINT pagos_clave_operacion_unique UNIQUE (clave_operacion);


--
-- Name: pagos_paypal pagos_paypal_id_pago_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_id_pago_unique UNIQUE (id_pago);


--
-- Name: pagos_paypal pagos_paypal_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_pkey PRIMARY KEY (id);


--
-- Name: pagos_paypal pagos_paypal_proveedor_capture_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_proveedor_capture_id_unique UNIQUE (proveedor_capture_id);


--
-- Name: pagos_paypal pagos_paypal_proveedor_order_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_proveedor_order_id_unique UNIQUE (proveedor_order_id);


--
-- Name: pagos pagos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos
    ADD CONSTRAINT pagos_pkey PRIMARY KEY (id_pago);


--
-- Name: paquetes paquetes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.paquetes
    ADD CONSTRAINT paquetes_pkey PRIMARY KEY (id_paquete);


--
-- Name: participacion_atencions participacion_atencions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.participacion_atencions
    ADD CONSTRAINT participacion_atencions_pkey PRIMARY KEY (id_participacion);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: permisos permisos_nombre_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permisos
    ADD CONSTRAINT permisos_nombre_unique UNIQUE (nombre);


--
-- Name: permisos permisos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permisos
    ADD CONSTRAINT permisos_pkey PRIMARY KEY (id_permiso);


--
-- Name: personas personas_documento_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personas
    ADD CONSTRAINT personas_documento_unique UNIQUE (documento);


--
-- Name: personas personas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personas
    ADD CONSTRAINT personas_pkey PRIMARY KEY (id_persona);


--
-- Name: procedimientos procedimientos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.procedimientos
    ADD CONSTRAINT procedimientos_pkey PRIMARY KEY (id_procedimiento);


--
-- Name: productos productos_codigo_barra_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.productos
    ADD CONSTRAINT productos_codigo_barra_unique UNIQUE (codigo_barra);


--
-- Name: productos productos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.productos
    ADD CONSTRAINT productos_pkey PRIMARY KEY (id_producto);


--
-- Name: profesional_servicio profesional_servicio_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesional_servicio
    ADD CONSTRAINT profesional_servicio_pkey PRIMARY KEY (id_profesional, id_servicio);


--
-- Name: profesionales profesionales_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesionales
    ADD CONSTRAINT profesionales_pkey PRIMARY KEY (id_persona);


--
-- Name: profesionales profesionales_registro_profesional_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesionales
    ADD CONSTRAINT profesionales_registro_profesional_unique UNIQUE (registro_profesional);


--
-- Name: propietarios propietarios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.propietarios
    ADD CONSTRAINT propietarios_pkey PRIMARY KEY (id_persona);


--
-- Name: proveedores proveedores_nit_normalizado_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proveedores
    ADD CONSTRAINT proveedores_nit_normalizado_unique UNIQUE (nit_normalizado);


--
-- Name: proveedores proveedores_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proveedores
    ADD CONSTRAINT proveedores_pkey PRIMARY KEY (id_proveedor);


--
-- Name: razas razas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.razas
    ADD CONSTRAINT razas_pkey PRIMARY KEY (id_raza);


--
-- Name: recetas recetas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recetas
    ADD CONSTRAINT recetas_pkey PRIMARY KEY (id_receta);


--
-- Name: recordatorios recordatorios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_pkey PRIMARY KEY (id_recordatorio);


--
-- Name: registro_accesos registro_accesos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_accesos
    ADD CONSTRAINT registro_accesos_pkey PRIMARY KEY (id_acceso);


--
-- Name: registro_signos_vitales registro_signos_vitales_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_signos_vitales
    ADD CONSTRAINT registro_signos_vitales_pkey PRIMARY KEY (id_registro_signos);


--
-- Name: rol_permiso rol_permiso_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_pkey PRIMARY KEY (id_rol, id_permiso);


--
-- Name: roles roles_nombre_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_nombre_unique UNIQUE (nombre);


--
-- Name: roles roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id_rol);


--
-- Name: seguimiento_internaciones seguimiento_internaciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.seguimiento_internaciones
    ADD CONSTRAINT seguimiento_internaciones_pkey PRIMARY KEY (id_seguimiento);


--
-- Name: servicio_domicilios servicio_domicilios_id_cita_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicio_domicilios
    ADD CONSTRAINT servicio_domicilios_id_cita_unique UNIQUE (id_cita);


--
-- Name: servicio_domicilios servicio_domicilios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicio_domicilios
    ADD CONSTRAINT servicio_domicilios_pkey PRIMARY KEY (id_servicio_domicilio);


--
-- Name: servicios servicios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicios
    ADD CONSTRAINT servicios_pkey PRIMARY KEY (id_servicio);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_atencion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_atencion_unique UNIQUE (id_atencion);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_cita_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_cita_unique UNIQUE (id_cita);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_suscripcion_numero_sesion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_suscripcion_numero_sesion_unique UNIQUE (id_suscripcion, numero_sesion);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_pkey PRIMARY KEY (id_sesion);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: suscripciones suscripciones_id_cargo_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_cargo_unique UNIQUE (id_cargo);


--
-- Name: suscripciones suscripciones_id_pago_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_pago_unique UNIQUE (id_pago);


--
-- Name: suscripciones suscripciones_periodos_no_superpuestos; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_periodos_no_superpuestos EXCLUDE USING gist (int8range(id_paciente, id_paciente, '[]'::text) WITH &&, periodo_efectivo WITH &&) WHERE ((arquitectura_imp01 AND (fecha_pago IS NOT NULL)));


--
-- Name: suscripciones suscripciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_pkey PRIMARY KEY (id_suscripcion);


--
-- Name: suscripciones suscripciones_referencia_demostracion_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_referencia_demostracion_unique UNIQUE (referencia_demostracion);


--
-- Name: tarifas_servicio_especie tarifas_servicio_especie_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tarifas_servicio_especie
    ADD CONSTRAINT tarifas_servicio_especie_pkey PRIMARY KEY (id_servicio, id_especie);


--
-- Name: tiempos_estimados tiempos_estimados_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tiempos_estimados
    ADD CONSTRAINT tiempos_estimados_pkey PRIMARY KEY (id_tiempo_estimado);


--
-- Name: tratamientos tratamientos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamientos
    ADD CONSTRAINT tratamientos_pkey PRIMARY KEY (id_tratamiento);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: uso_producto_atencions uso_producto_atencions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.uso_producto_atencions
    ADD CONSTRAINT uso_producto_atencions_pkey PRIMARY KEY (id_uso);


--
-- Name: usuario_rol usuario_rol_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario_rol
    ADD CONSTRAINT usuario_rol_pkey PRIMARY KEY (id_usuario, id_rol);


--
-- Name: usuarios usuarios_id_persona_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_id_persona_unique UNIQUE (id_persona);


--
-- Name: usuarios usuarios_nombre_usuario_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_nombre_usuario_unique UNIQUE (nombre_usuario);


--
-- Name: usuarios usuarios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pkey PRIMARY KEY (id_usuario);


--
-- Name: vacunaciones vacunaciones_id_uso_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vacunaciones
    ADD CONSTRAINT vacunaciones_id_uso_unique UNIQUE (id_uso);


--
-- Name: vacunaciones vacunaciones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vacunaciones
    ADD CONSTRAINT vacunaciones_pkey PRIMARY KEY (id_procedimiento);


--
-- Name: vehiculos vehiculos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_pkey PRIMARY KEY (id_vehiculo);


--
-- Name: vehiculos vehiculos_placa_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_placa_unique UNIQUE (placa);


--
-- Name: ventas ventas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ventas
    ADD CONSTRAINT ventas_pkey PRIMARY KEY (id_venta);


--
-- Name: auditoria_logs_accion_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_accion_index ON public.auditoria_logs USING btree (accion);


--
-- Name: auditoria_logs_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_created_at_index ON public.auditoria_logs USING btree (created_at);


--
-- Name: auditoria_logs_entidad_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_entidad_id_index ON public.auditoria_logs USING btree (entidad_id);


--
-- Name: auditoria_logs_entidad_tipo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_entidad_tipo_index ON public.auditoria_logs USING btree (entidad_tipo);


--
-- Name: auditoria_logs_modulo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_modulo_index ON public.auditoria_logs USING btree (modulo);


--
-- Name: auditoria_logs_resultado_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditoria_logs_resultado_index ON public.auditoria_logs USING btree (resultado);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: cierre_cajas_periodo_desde_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cierre_cajas_periodo_desde_index ON public.cierre_cajas USING btree (periodo_desde);


--
-- Name: cierre_cajas_periodo_hasta_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cierre_cajas_periodo_hasta_index ON public.cierre_cajas USING btree (periodo_hasta);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: movimiento_inventarios_id_movimiento_origen_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX movimiento_inventarios_id_movimiento_origen_index ON public.movimiento_inventarios USING btree (id_movimiento_origen);


--
-- Name: movimientos_producto_lote_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX movimientos_producto_lote_idx ON public.movimiento_inventarios USING btree (id_producto, id_lote);


--
-- Name: observaciones_registros_fecha_hora_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX observaciones_registros_fecha_hora_index ON public.observaciones_registros USING btree (fecha_hora);


--
-- Name: observaciones_registros_tipo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX observaciones_registros_tipo_index ON public.observaciones_registros USING btree (tipo);


--
-- Name: pagos_paypal_id_atencion_estado_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pagos_paypal_id_atencion_estado_index ON public.pagos_paypal USING btree (id_atencion, estado);


--
-- Name: permisos_codigo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX permisos_codigo_index ON public.permisos USING btree (codigo);


--
-- Name: permisos_modulo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX permisos_modulo_index ON public.permisos USING btree (modulo);


--
-- Name: productos_uso_catalogo_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX productos_uso_catalogo_index ON public.productos USING btree (uso_catalogo);


--
-- Name: registro_accesos_last_activity_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX registro_accesos_last_activity_at_index ON public.registro_accesos USING btree (last_activity_at);


--
-- Name: registro_accesos_session_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX registro_accesos_session_id_index ON public.registro_accesos USING btree (session_id);


--
-- Name: roles_estado_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX roles_estado_index ON public.roles USING btree (estado);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: suscripciones_propuesta_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX suscripciones_propuesta_unique ON public.suscripciones USING btree (id_paciente, propuesta_huella) WHERE (arquitectura_imp01 AND ((estado)::text = 'PENDIENTE_PAGO'::text));


--
-- Name: suscripciones_renovacion_vigente_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX suscripciones_renovacion_vigente_unique ON public.suscripciones USING btree (id_suscripcion_anterior) WHERE ((estado)::text <> 'DESCARTADA'::text);


--
-- Name: cargos cargo_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER cargo_imp01 BEFORE UPDATE ON public.cargos FOR EACH ROW EXECUTE FUNCTION public.proteger_cobertura_cobro_imp01();


--
-- Name: atencion_servicios cobertura_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER cobertura_imp01 BEFORE DELETE OR UPDATE ON public.atencion_servicios FOR EACH ROW EXECUTE FUNCTION public.proteger_cobertura_cobro_imp01();


--
-- Name: contratos_suscripcion condiciones_contrato_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER condiciones_contrato_imp01 BEFORE UPDATE ON public.contratos_suscripcion FOR EACH ROW EXECUTE FUNCTION public.proteger_condiciones_imp01();


--
-- Name: sesiones_suscripcion condiciones_sesion_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER condiciones_sesion_imp01 BEFORE UPDATE ON public.sesiones_suscripcion FOR EACH ROW EXECUTE FUNCTION public.proteger_condiciones_imp01();


--
-- Name: suscripciones condiciones_suscripcion_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER condiciones_suscripcion_imp01 BEFORE UPDATE ON public.suscripciones FOR EACH ROW EXECUTE FUNCTION public.proteger_condiciones_imp01();


--
-- Name: cuentas cuenta_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER cuenta_imp01 BEFORE UPDATE ON public.cuentas FOR EACH ROW EXECUTE FUNCTION public.proteger_cobertura_cobro_imp01();


--
-- Name: detalle_pagos medios_completos_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER medios_completos_imp01 BEFORE INSERT OR DELETE OR UPDATE ON public.detalle_pagos FOR EACH ROW EXECUTE FUNCTION public.proteger_pago_completo_imp01();


--
-- Name: aplicacion_pagos pago_completo_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER pago_completo_imp01 BEFORE INSERT OR DELETE OR UPDATE ON public.aplicacion_pagos FOR EACH ROW EXECUTE FUNCTION public.proteger_pago_completo_imp01();


--
-- Name: pagos recibo_completo_imp01; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER recibo_completo_imp01 BEFORE DELETE OR UPDATE ON public.pagos FOR EACH ROW EXECUTE FUNCTION public.proteger_pago_completo_imp01();


--
-- Name: administracion_medicamentos administracion_medicamentos_id_uso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administracion_medicamentos
    ADD CONSTRAINT administracion_medicamentos_id_uso_foreign FOREIGN KEY (id_uso) REFERENCES public.uso_producto_atencions(id_uso);


--
-- Name: ajustes_tiempo_razas ajustes_tiempo_razas_id_raza_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ajustes_tiempo_razas
    ADD CONSTRAINT ajustes_tiempo_razas_id_raza_foreign FOREIGN KEY (id_raza) REFERENCES public.razas(id_raza);


--
-- Name: ajustes_tiempo_razas ajustes_tiempo_razas_id_tiempo_estimado_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ajustes_tiempo_razas
    ADD CONSTRAINT ajustes_tiempo_razas_id_tiempo_estimado_foreign FOREIGN KEY (id_tiempo_estimado) REFERENCES public.tiempos_estimados(id_tiempo_estimado);


--
-- Name: aplicacion_pagos aplicacion_pagos_id_cargo_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.aplicacion_pagos
    ADD CONSTRAINT aplicacion_pagos_id_cargo_foreign FOREIGN KEY (id_cargo) REFERENCES public.cargos(id_cargo);


--
-- Name: aplicacion_pagos aplicacion_pagos_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.aplicacion_pagos
    ADD CONSTRAINT aplicacion_pagos_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: atencion_esteticas atencion_esteticas_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_esteticas
    ADD CONSTRAINT atencion_esteticas_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: atencion_servicios atencion_servicios_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios
    ADD CONSTRAINT atencion_servicios_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: atencion_servicios atencion_servicios_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios
    ADD CONSTRAINT atencion_servicios_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: atencion_servicios atencion_servicios_id_sesion_suscripcion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_servicios
    ADD CONSTRAINT atencion_servicios_id_sesion_suscripcion_foreign FOREIGN KEY (id_sesion_suscripcion) REFERENCES public.sesiones_suscripcion(id_sesion);


--
-- Name: atencion_tratamiento atencion_tratamiento_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_tratamiento
    ADD CONSTRAINT atencion_tratamiento_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: atencion_tratamiento atencion_tratamiento_id_tratamiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_tratamiento
    ADD CONSTRAINT atencion_tratamiento_id_tratamiento_foreign FOREIGN KEY (id_tratamiento) REFERENCES public.tratamientos(id_tratamiento);


--
-- Name: atencion_veterinarias atencion_veterinarias_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atencion_veterinarias
    ADD CONSTRAINT atencion_veterinarias_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: atenciones atenciones_id_cita_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atenciones
    ADD CONSTRAINT atenciones_id_cita_foreign FOREIGN KEY (id_cita) REFERENCES public.citas(id_cita);


--
-- Name: atenciones atenciones_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atenciones
    ADD CONSTRAINT atenciones_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: atenciones atenciones_id_promocion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.atenciones
    ADD CONSTRAINT atenciones_id_promocion_foreign FOREIGN KEY (id_promocion) REFERENCES public.paquetes(id_paquete);


--
-- Name: auditoria_logs auditoria_logs_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditoria_logs
    ADD CONSTRAINT auditoria_logs_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario) ON DELETE SET NULL;


--
-- Name: bloqueo_agendas bloqueo_agendas_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bloqueo_agendas
    ADD CONSTRAINT bloqueo_agendas_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: cargos cargos_id_cuenta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cargos
    ADD CONSTRAINT cargos_id_cuenta_foreign FOREIGN KEY (id_cuenta) REFERENCES public.cuentas(id_cuenta);


--
-- Name: cargos cargos_id_tratamiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cargos
    ADD CONSTRAINT cargos_id_tratamiento_foreign FOREIGN KEY (id_tratamiento) REFERENCES public.tratamientos(id_tratamiento);


--
-- Name: cierre_cajas cierre_cajas_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_cajas
    ADD CONSTRAINT cierre_cajas_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: cierre_metodos cierre_metodos_id_cierre_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cierre_metodos
    ADD CONSTRAINT cierre_metodos_id_cierre_foreign FOREIGN KEY (id_cierre) REFERENCES public.cierre_cajas(id_cierre);


--
-- Name: cirugias cirugias_id_anestesista_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cirugias
    ADD CONSTRAINT cirugias_id_anestesista_foreign FOREIGN KEY (id_anestesista) REFERENCES public.profesionales(id_persona) ON DELETE SET NULL;


--
-- Name: cirugias cirugias_id_cirujano_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cirugias
    ADD CONSTRAINT cirugias_id_cirujano_foreign FOREIGN KEY (id_cirujano) REFERENCES public.profesionales(id_persona) ON DELETE SET NULL;


--
-- Name: cirugias cirugias_id_procedimiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cirugias
    ADD CONSTRAINT cirugias_id_procedimiento_foreign FOREIGN KEY (id_procedimiento) REFERENCES public.procedimientos(id_procedimiento);


--
-- Name: citas citas_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.citas
    ADD CONSTRAINT citas_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: citas citas_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.citas
    ADD CONSTRAINT citas_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: compras compras_id_proveedor_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.compras
    ADD CONSTRAINT compras_id_proveedor_foreign FOREIGN KEY (id_proveedor) REFERENCES public.proveedores(id_proveedor);


--
-- Name: contratos_suscripcion contratos_suscripcion_id_persona_acepta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contratos_suscripcion
    ADD CONSTRAINT contratos_suscripcion_id_persona_acepta_foreign FOREIGN KEY (id_persona_acepta) REFERENCES public.personas(id_persona);


--
-- Name: contratos_suscripcion contratos_suscripcion_id_suscripcion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contratos_suscripcion
    ADD CONSTRAINT contratos_suscripcion_id_suscripcion_foreign FOREIGN KEY (id_suscripcion) REFERENCES public.suscripciones(id_suscripcion);


--
-- Name: controles_cirugia controles_cirugia_id_cirugia_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.controles_cirugia
    ADD CONSTRAINT controles_cirugia_id_cirugia_foreign FOREIGN KEY (id_cirugia) REFERENCES public.cirugias(id_procedimiento) ON DELETE CASCADE;


--
-- Name: controles_cirugia controles_cirugia_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.controles_cirugia
    ADD CONSTRAINT controles_cirugia_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona) ON DELETE SET NULL;


--
-- Name: cuentas cuentas_id_propietario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cuentas
    ADD CONSTRAINT cuentas_id_propietario_foreign FOREIGN KEY (id_propietario) REFERENCES public.propietarios(id_persona);


--
-- Name: desparasitaciones desparasitaciones_id_procedimiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.desparasitaciones
    ADD CONSTRAINT desparasitaciones_id_procedimiento_foreign FOREIGN KEY (id_procedimiento) REFERENCES public.procedimientos(id_procedimiento);


--
-- Name: desparasitaciones desparasitaciones_id_uso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.desparasitaciones
    ADD CONSTRAINT desparasitaciones_id_uso_foreign FOREIGN KEY (id_uso) REFERENCES public.administracion_medicamentos(id_uso);


--
-- Name: detalle_citas detalle_citas_id_cita_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_citas
    ADD CONSTRAINT detalle_citas_id_cita_foreign FOREIGN KEY (id_cita) REFERENCES public.citas(id_cita);


--
-- Name: detalle_citas detalle_citas_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_citas
    ADD CONSTRAINT detalle_citas_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: detalle_compras detalle_compras_id_compra_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_compras
    ADD CONSTRAINT detalle_compras_id_compra_foreign FOREIGN KEY (id_compra) REFERENCES public.compras(id_compra);


--
-- Name: detalle_compras detalle_compras_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_compras
    ADD CONSTRAINT detalle_compras_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: detalle_pagos detalle_pagos_id_metodo_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_pagos
    ADD CONSTRAINT detalle_pagos_id_metodo_pago_foreign FOREIGN KEY (id_metodo_pago) REFERENCES public.metodos_pago(id_metodo_pago);


--
-- Name: detalle_pagos detalle_pagos_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_pagos
    ADD CONSTRAINT detalle_pagos_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: detalle_paquetes detalle_paquetes_id_paquete_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_paquetes
    ADD CONSTRAINT detalle_paquetes_id_paquete_foreign FOREIGN KEY (id_paquete) REFERENCES public.paquetes(id_paquete);


--
-- Name: detalle_paquetes detalle_paquetes_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_paquetes
    ADD CONSTRAINT detalle_paquetes_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: detalle_recetas detalle_recetas_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_recetas
    ADD CONSTRAINT detalle_recetas_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.medicamentos(id_producto);


--
-- Name: detalle_recetas detalle_recetas_id_receta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_recetas
    ADD CONSTRAINT detalle_recetas_id_receta_foreign FOREIGN KEY (id_receta) REFERENCES public.recetas(id_receta);


--
-- Name: detalle_ventas detalle_ventas_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_ventas
    ADD CONSTRAINT detalle_ventas_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: detalle_ventas detalle_ventas_id_venta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detalle_ventas
    ADD CONSTRAINT detalle_ventas_id_venta_foreign FOREIGN KEY (id_venta) REFERENCES public.ventas(id_venta);


--
-- Name: devolucion_pagos devolucion_pagos_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devolucion_pagos
    ADD CONSTRAINT devolucion_pagos_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: devolucion_pagos devolucion_pagos_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devolucion_pagos
    ADD CONSTRAINT devolucion_pagos_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: diagnosticos diagnosticos_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.diagnosticos
    ADD CONSTRAINT diagnosticos_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: egresos_caja egresos_caja_id_cierre_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.egresos_caja
    ADD CONSTRAINT egresos_caja_id_cierre_foreign FOREIGN KEY (id_cierre) REFERENCES public.cierre_cajas(id_cierre) ON DELETE SET NULL;


--
-- Name: egresos_caja egresos_caja_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.egresos_caja
    ADD CONSTRAINT egresos_caja_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: estudio_laboratorios estudio_laboratorios_id_procedimiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_laboratorios
    ADD CONSTRAINT estudio_laboratorios_id_procedimiento_foreign FOREIGN KEY (id_procedimiento) REFERENCES public.procedimientos(id_procedimiento);


--
-- Name: ficha_medicas ficha_medicas_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ficha_medicas
    ADD CONSTRAINT ficha_medicas_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: horario_profesionales horario_profesionales_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horario_profesionales
    ADD CONSTRAINT horario_profesionales_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: internaciones internaciones_id_atencion_ingreso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.internaciones
    ADD CONSTRAINT internaciones_id_atencion_ingreso_foreign FOREIGN KEY (id_atencion_ingreso) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: lotes lotes_id_detalle_compra_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lotes
    ADD CONSTRAINT lotes_id_detalle_compra_foreign FOREIGN KEY (id_detalle_compra) REFERENCES public.detalle_compras(id_detalle_compra);


--
-- Name: lotes lotes_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lotes
    ADD CONSTRAINT lotes_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: medicamentos medicamentos_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.medicamentos
    ADD CONSTRAINT medicamentos_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_detalle_compra_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_detalle_compra_foreign FOREIGN KEY (id_detalle_compra) REFERENCES public.detalle_compras(id_detalle_compra);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_detalle_venta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_detalle_venta_foreign FOREIGN KEY (id_detalle_venta) REFERENCES public.detalle_ventas(id_detalle_venta);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_lote_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_lote_foreign FOREIGN KEY (id_lote) REFERENCES public.lotes(id_lote);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_operacion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_operacion_foreign FOREIGN KEY (id_operacion) REFERENCES public.operaciones_inventario(id_operacion);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_uso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_uso_foreign FOREIGN KEY (id_uso) REFERENCES public.uso_producto_atencions(id_uso);


--
-- Name: movimiento_inventarios movimiento_inventarios_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.movimiento_inventarios
    ADD CONSTRAINT movimiento_inventarios_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: observaciones_registros observaciones_registros_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros
    ADD CONSTRAINT observaciones_registros_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion) ON DELETE SET NULL;


--
-- Name: observaciones_registros observaciones_registros_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros
    ADD CONSTRAINT observaciones_registros_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente) ON DELETE CASCADE;


--
-- Name: observaciones_registros observaciones_registros_id_procedimiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros
    ADD CONSTRAINT observaciones_registros_id_procedimiento_foreign FOREIGN KEY (id_procedimiento) REFERENCES public.procedimientos(id_procedimiento) ON DELETE SET NULL;


--
-- Name: observaciones_registros observaciones_registros_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.observaciones_registros
    ADD CONSTRAINT observaciones_registros_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario) ON DELETE SET NULL;


--
-- Name: operaciones_inventario operaciones_inventario_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.operaciones_inventario
    ADD CONSTRAINT operaciones_inventario_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: pacientes pacientes_id_propietario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pacientes
    ADD CONSTRAINT pacientes_id_propietario_foreign FOREIGN KEY (id_propietario) REFERENCES public.propietarios(id_persona);


--
-- Name: pacientes pacientes_id_raza_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pacientes
    ADD CONSTRAINT pacientes_id_raza_foreign FOREIGN KEY (id_raza) REFERENCES public.razas(id_raza);


--
-- Name: pago_atencions pago_atencions_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_atencions
    ADD CONSTRAINT pago_atencions_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: pago_atencions pago_atencions_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_atencions
    ADD CONSTRAINT pago_atencions_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: pago_ventas pago_ventas_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_ventas
    ADD CONSTRAINT pago_ventas_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: pago_ventas pago_ventas_id_venta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago_ventas
    ADD CONSTRAINT pago_ventas_id_venta_foreign FOREIGN KEY (id_venta) REFERENCES public.ventas(id_venta);


--
-- Name: pagos pagos_id_cierre_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos
    ADD CONSTRAINT pagos_id_cierre_foreign FOREIGN KEY (id_cierre) REFERENCES public.cierre_cajas(id_cierre);


--
-- Name: pagos pagos_id_cuenta_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos
    ADD CONSTRAINT pagos_id_cuenta_foreign FOREIGN KEY (id_cuenta) REFERENCES public.cuentas(id_cuenta);


--
-- Name: pagos pagos_id_persona_pagador_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos
    ADD CONSTRAINT pagos_id_persona_pagador_foreign FOREIGN KEY (id_persona_pagador) REFERENCES public.personas(id_persona);


--
-- Name: pagos_paypal pagos_paypal_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: pagos_paypal pagos_paypal_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: pagos_paypal pagos_paypal_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pagos_paypal
    ADD CONSTRAINT pagos_paypal_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- Name: paquetes paquetes_id_especie_promocion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.paquetes
    ADD CONSTRAINT paquetes_id_especie_promocion_foreign FOREIGN KEY (id_especie_promocion) REFERENCES public.especies(id_especie);


--
-- Name: participacion_atencions participacion_atencions_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.participacion_atencions
    ADD CONSTRAINT participacion_atencions_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: participacion_atencions participacion_atencions_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.participacion_atencions
    ADD CONSTRAINT participacion_atencions_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: procedimientos procedimientos_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.procedimientos
    ADD CONSTRAINT procedimientos_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: profesional_servicio profesional_servicio_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesional_servicio
    ADD CONSTRAINT profesional_servicio_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: profesional_servicio profesional_servicio_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesional_servicio
    ADD CONSTRAINT profesional_servicio_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: profesionales profesionales_id_persona_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profesionales
    ADD CONSTRAINT profesionales_id_persona_foreign FOREIGN KEY (id_persona) REFERENCES public.personas(id_persona);


--
-- Name: propietarios propietarios_id_persona_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.propietarios
    ADD CONSTRAINT propietarios_id_persona_foreign FOREIGN KEY (id_persona) REFERENCES public.personas(id_persona);


--
-- Name: razas razas_id_especie_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.razas
    ADD CONSTRAINT razas_id_especie_foreign FOREIGN KEY (id_especie) REFERENCES public.especies(id_especie);


--
-- Name: recetas recetas_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recetas
    ADD CONSTRAINT recetas_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: recordatorios recordatorios_id_atencion_origen_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_id_atencion_origen_foreign FOREIGN KEY (id_atencion_origen) REFERENCES public.atenciones(id_atencion);


--
-- Name: recordatorios recordatorios_id_cita_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_id_cita_foreign FOREIGN KEY (id_cita) REFERENCES public.citas(id_cita);


--
-- Name: recordatorios recordatorios_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: recordatorios recordatorios_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona) ON DELETE SET NULL;


--
-- Name: recordatorios recordatorios_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recordatorios
    ADD CONSTRAINT recordatorios_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: registro_accesos registro_accesos_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_accesos
    ADD CONSTRAINT registro_accesos_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario) ON DELETE SET NULL;


--
-- Name: registro_signos_vitales registro_signos_vitales_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.registro_signos_vitales
    ADD CONSTRAINT registro_signos_vitales_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atencion_veterinarias(id_atencion);


--
-- Name: rol_permiso rol_permiso_id_permiso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_id_permiso_foreign FOREIGN KEY (id_permiso) REFERENCES public.permisos(id_permiso);


--
-- Name: rol_permiso rol_permiso_id_rol_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_id_rol_foreign FOREIGN KEY (id_rol) REFERENCES public.roles(id_rol);


--
-- Name: seguimiento_internaciones seguimiento_internaciones_id_internacion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.seguimiento_internaciones
    ADD CONSTRAINT seguimiento_internaciones_id_internacion_foreign FOREIGN KEY (id_internacion) REFERENCES public.internaciones(id_internacion);


--
-- Name: seguimiento_internaciones seguimiento_internaciones_id_profesional_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.seguimiento_internaciones
    ADD CONSTRAINT seguimiento_internaciones_id_profesional_foreign FOREIGN KEY (id_profesional) REFERENCES public.profesionales(id_persona);


--
-- Name: servicio_domicilios servicio_domicilios_id_cita_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicio_domicilios
    ADD CONSTRAINT servicio_domicilios_id_cita_foreign FOREIGN KEY (id_cita) REFERENCES public.citas(id_cita);


--
-- Name: servicio_domicilios servicio_domicilios_id_vehiculo_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.servicio_domicilios
    ADD CONSTRAINT servicio_domicilios_id_vehiculo_foreign FOREIGN KEY (id_vehiculo) REFERENCES public.vehiculos(id_vehiculo);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_cita_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_cita_foreign FOREIGN KEY (id_cita) REFERENCES public.citas(id_cita);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_profesional_propuesto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_profesional_propuesto_foreign FOREIGN KEY (id_profesional_propuesto) REFERENCES public.profesionales(id_persona);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: sesiones_suscripcion sesiones_suscripcion_id_suscripcion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sesiones_suscripcion
    ADD CONSTRAINT sesiones_suscripcion_id_suscripcion_foreign FOREIGN KEY (id_suscripcion) REFERENCES public.suscripciones(id_suscripcion);


--
-- Name: suscripciones suscripciones_id_cargo_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_cargo_foreign FOREIGN KEY (id_cargo) REFERENCES public.cargos(id_cargo);


--
-- Name: suscripciones suscripciones_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: suscripciones suscripciones_id_pago_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_pago_foreign FOREIGN KEY (id_pago) REFERENCES public.pagos(id_pago);


--
-- Name: suscripciones suscripciones_id_paquete_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_paquete_foreign FOREIGN KEY (id_paquete) REFERENCES public.paquetes(id_paquete);


--
-- Name: suscripciones suscripciones_id_propietario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_propietario_foreign FOREIGN KEY (id_propietario) REFERENCES public.propietarios(id_persona);


--
-- Name: suscripciones suscripciones_id_suscripcion_anterior_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_suscripcion_anterior_foreign FOREIGN KEY (id_suscripcion_anterior) REFERENCES public.suscripciones(id_suscripcion);


--
-- Name: suscripciones suscripciones_id_usuario_descarte_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.suscripciones
    ADD CONSTRAINT suscripciones_id_usuario_descarte_foreign FOREIGN KEY (id_usuario_descarte) REFERENCES public.usuarios(id_usuario);


--
-- Name: tarifas_servicio_especie tarifas_servicio_especie_id_especie_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tarifas_servicio_especie
    ADD CONSTRAINT tarifas_servicio_especie_id_especie_foreign FOREIGN KEY (id_especie) REFERENCES public.especies(id_especie);


--
-- Name: tarifas_servicio_especie tarifas_servicio_especie_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tarifas_servicio_especie
    ADD CONSTRAINT tarifas_servicio_especie_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: tiempos_estimados tiempos_estimados_id_especie_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tiempos_estimados
    ADD CONSTRAINT tiempos_estimados_id_especie_foreign FOREIGN KEY (id_especie) REFERENCES public.especies(id_especie);


--
-- Name: tiempos_estimados tiempos_estimados_id_servicio_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tiempos_estimados
    ADD CONSTRAINT tiempos_estimados_id_servicio_foreign FOREIGN KEY (id_servicio) REFERENCES public.servicios(id_servicio);


--
-- Name: tratamientos tratamientos_id_paciente_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamientos
    ADD CONSTRAINT tratamientos_id_paciente_foreign FOREIGN KEY (id_paciente) REFERENCES public.pacientes(id_paciente);


--
-- Name: uso_producto_atencions uso_producto_atencions_id_atencion_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.uso_producto_atencions
    ADD CONSTRAINT uso_producto_atencions_id_atencion_foreign FOREIGN KEY (id_atencion) REFERENCES public.atenciones(id_atencion);


--
-- Name: uso_producto_atencions uso_producto_atencions_id_producto_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.uso_producto_atencions
    ADD CONSTRAINT uso_producto_atencions_id_producto_foreign FOREIGN KEY (id_producto) REFERENCES public.productos(id_producto);


--
-- Name: usuario_rol usuario_rol_id_rol_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario_rol
    ADD CONSTRAINT usuario_rol_id_rol_foreign FOREIGN KEY (id_rol) REFERENCES public.roles(id_rol) ON DELETE CASCADE;


--
-- Name: usuario_rol usuario_rol_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario_rol
    ADD CONSTRAINT usuario_rol_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario) ON DELETE CASCADE;


--
-- Name: usuarios usuarios_id_persona_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_id_persona_foreign FOREIGN KEY (id_persona) REFERENCES public.personas(id_persona);


--
-- Name: vacunaciones vacunaciones_id_procedimiento_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vacunaciones
    ADD CONSTRAINT vacunaciones_id_procedimiento_foreign FOREIGN KEY (id_procedimiento) REFERENCES public.procedimientos(id_procedimiento);


--
-- Name: vacunaciones vacunaciones_id_uso_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vacunaciones
    ADD CONSTRAINT vacunaciones_id_uso_foreign FOREIGN KEY (id_uso) REFERENCES public.administracion_medicamentos(id_uso);


--
-- Name: ventas ventas_id_propietario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ventas
    ADD CONSTRAINT ventas_id_propietario_foreign FOREIGN KEY (id_propietario) REFERENCES public.propietarios(id_persona);


--
-- Name: ventas ventas_id_usuario_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ventas
    ADD CONSTRAINT ventas_id_usuario_foreign FOREIGN KEY (id_usuario) REFERENCES public.usuarios(id_usuario);


--
-- PostgreSQL database dump complete
--

\unrestrict IDDv8UJm6zdm1cyAqpkioGjoPePaR7LrQ20bl1RhunbXqM4q9rYDvxGIVH7i6yA

