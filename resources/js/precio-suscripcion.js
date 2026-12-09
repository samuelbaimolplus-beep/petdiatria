function centavos(valor) {
    return Math.round(Number(valor) * 100);
}

export function cotizarBanios(tarifa, sesiones, descuento) {
    const unitario = centavos(tarifa);
    const puntos = centavos(descuento);
    const subtotal = unitario * sesiones;
    const total = Math.floor((subtotal * (10000 - puntos) + 5000) / 10000);

    if (!(unitario > 0 && puntos >= 0 && puntos < 10000 && total > 0 && total <= 9999999999)) {
        return null;
    }

    return { unitario, subtotal, total, sesiones, descuento: Number(descuento) };
}

export function propuestaSuscripcion(propietarios, planes, urlAgenda, inicial) {
    return {
        ...inicial,
        get mascotas() { return propietarios[this.propietario]?.mascotas ?? []; },
        get mascota() { return this.mascotas.find(({ id }) => id === this.paciente); },
        get plan() { return planes[this.paquete]; },
        turnos: [],
        consultando: false,
        errorAgenda: '',
        consulta: 0,
        limpiarAgenda() {
            this.consulta++;
            this.consultando = false;
            this.agenda = {};
            this.turnos = [];
            this.errorAgenda = '';
        },
        async consultarAgenda(formulario) {
            if (!this.cotizacion || !this.inicio) return;
            const consulta = ++this.consulta;
            this.consultando = true;
            this.errorAgenda = '';
            try {
                const respuesta = await fetch(urlAgenda, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': formulario.elements._token.value,
                    },
                    body: JSON.stringify({
                        id_propietario: this.propietario, id_paciente: this.paciente,
                        id_paquete: this.paquete, inicio: this.inicio, agenda: this.agenda,
                    }),
                });
                const datos = await respuesta.json();
                if (consulta !== this.consulta) return;
                if (!respuesta.ok) {
                    this.turnos = [];
                    this.errorAgenda = Object.values(datos.errors ?? {}).flat()[0] ?? datos.message;
                    return;
                }
                this.turnos = datos.turnos;
            } catch {
                if (consulta === this.consulta) this.errorAgenda = 'No se pudo consultar la agenda. Intente nuevamente.';
            } finally {
                if (consulta === this.consulta) this.consultando = false;
            }
        },
        elegirTurno(numero, opcion, formulario) {
            if (numero === 1 && opcion.inicio && opcion.inicio.slice(0, 10) !== this.inicio.slice(0, 10)) {
                this.inicio = opcion.inicio;
                this.limpiarAgenda();
            }
            this.agenda = { ...this.agenda, [numero]: { ...this.agenda[numero], ...opcion } };
            this.consultarAgenda(formulario);
        },
        get cotizacion() {
            if (!this.mascota || this.mascota.impedimento || !this.plan) return null;
            const tarifa = this.plan.tarifas[this.mascota.especie] ?? this.plan.tarifas.base;
            return cotizarBanios(tarifa, this.plan.sesiones, this.plan.descuento);
        },
        dinero(importe) { return (importe / 100).toFixed(2); },
    };
}

export function configuracionBanios(filas, modalidad, descuento, servicios, cantidades) {
    return {
        filas, modalidad, descuento,
        get sesiones() { return cantidades[this.modalidad]?.sesiones ?? 0; },
        get referencias() {
            const servicio = servicios[this.filas[0]?.id_servicio];
            return Object.entries(servicio ?? {}).map(([especie, tarifa]) => ({
                especie, precio: cotizarBanios(tarifa, this.sesiones, this.descuento),
            })).filter(fila => fila.precio);
        },
        cambiarModalidad() {
            if (this.modalidad) {
                const id = this.filas[0]?.id_servicio;
                this.filas = [{ id_servicio: servicios[id] ? id : '', cantidad_incluida: this.sesiones }];
            }
        },
    };
}
