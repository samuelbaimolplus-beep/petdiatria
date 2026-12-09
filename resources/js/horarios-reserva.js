const camposDeDisponibilidad = [
    'id_paciente', 'id_profesional', 'fecha', 'id_servicio[]',
    'servicios[]', 'es_domicilio', 'id_vehiculo',
];

export default function horariosReserva(requiereUnidad = false) {
    return {
        horarios: [],
        hora: '',
        cargandoHorarios: false,
        mensajeHorarios: '',
        consultaHorarios: null,
        horaInicial: '',
        criteriosProfesionales: { paciente: '', servicios: [], contexto: requiereUnidad ? 'servicio_domicilio' : 'citas', domicilio: requiereUnidad },

        actualizarCriteriosProfesionales() {
            const datos = new FormData(this.$el);
            this.criteriosProfesionales = {
                paciente: datos.get('id_paciente') || '',
                servicios: [...datos.getAll('id_servicio[]'), ...datos.getAll('servicios[]')],
                contexto: requiereUnidad ? 'servicio_domicilio' : 'citas',
                domicilio: requiereUnidad || datos.get('es_domicilio') === '1',
            };
        },

        init() {
            this.$nextTick(() => {
                this.horaInicial = this.$el.dataset.horaInicial || '';
                this.actualizarCriteriosProfesionales();
                this.cargarHorarios();
            });
        },

        alCambiarDatos(evento) {
            if (camposDeDisponibilidad.includes(evento.target.name)) {
                if (evento.isTrusted) this.horaInicial = '';
                const horaAnterior = this.hora;
                this.actualizarCriteriosProfesionales();
                this.$nextTick(() => this.cargarHorarios(horaAnterior));
            }
        },

        async cargarHorarios(horaAnterior) {
            this.consultaHorarios?.abort();
            this.horarios = [];
            this.hora = '';
            this.cargandoHorarios = false;

            const campos = this.$el.elements;
            const datos = new FormData(this.$el);
            const servicios = [...datos.getAll('id_servicio[]'), ...datos.getAll('servicios[]')];
            const paciente = datos.get('id_paciente');
            const profesional = datos.get('id_profesional');
            const fecha = datos.get('fecha');
            const aDomicilio = requiereUnidad || campos.namedItem('es_domicilio')?.checked;
            const unidad = aDomicilio ? campos.namedItem('id_vehiculo').value : null;

            if (!paciente || !profesional || !fecha || !servicios.length) {
                this.mensajeHorarios = 'Selecciona la mascota, el servicio, el profesional y la fecha.';
                return;
            }
            if (aDomicilio && !unidad) {
                this.mensajeHorarios = 'Selecciona la unidad móvil para consultar los horarios.';
                return;
            }

            horaAnterior ||= this.horaInicial;
            this.horaInicial = '';
            const consulta = new AbortController();
            this.consultaHorarios = consulta;
            this.cargandoHorarios = true;
            this.mensajeHorarios = 'Consultando horarios…';
            const parametros = new URLSearchParams({
                id_paciente: paciente,
                id_profesional: profesional,
                fecha,
            });
            for (const servicio of servicios) {
                parametros.append('servicios[]', servicio);
            }
            if (unidad) {
                parametros.set('id_vehiculo', unidad);
            }

            try {
                const respuesta = await fetch(`${this.$el.dataset.disponibilidadUrl}?${parametros}`, {
                    headers: { Accept: 'application/json' },
                    signal: consulta.signal,
                });
                const datosHorarios = await respuesta.json();
                if (consulta.signal.aborted) {
                    return;
                }
                if (!respuesta.ok) {
                    this.mensajeHorarios = respuesta.status === 422
                        ? datosHorarios.message
                        : 'No se pudo consultar la disponibilidad. Intenta de nuevo.';
                    return;
                }

                this.horarios = datosHorarios.slots;
                this.mensajeHorarios = datosHorarios.mensaje || '';
                await this.$nextTick();
                if (!consulta.signal.aborted && this.horarios.some(horario => horario.hora === horaAnterior)) {
                    this.hora = horaAnterior;
                }
            } catch {
                if (!consulta.signal.aborted) {
                    this.mensajeHorarios = 'No se pudo consultar la disponibilidad. Intenta de nuevo.';
                }
            } finally {
                if (!consulta.signal.aborted) {
                    this.cargandoHorarios = false;
                }
            }
        },
    };
}
