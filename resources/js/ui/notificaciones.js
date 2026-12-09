export default (urls) => {
    const vistos = new Set();
    let inicializado = false;
    let temporizador;
    let audio;

    return {
        open: false,
        notificaciones: [],
        total: 0,
        loading: false,
        guardando: false,
        error: false,
        sonido: false,

        init() {
            this.fetchNotificaciones();
            temporizador = setInterval(() => this.fetchNotificaciones(), 15000);
        },

        destroy() {
            clearInterval(temporizador);
            if (audio) audio.close().catch(() => {});
        },

        async fetchNotificaciones() {
            if (this.loading || this.guardando || document.hidden) return;

            this.loading = true;
            try {
                const respuesta = await fetch(urls.index, {
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (!respuesta.ok || respuesta.redirected) throw new Error('No se pudo actualizar la campana.');

                const datos = await respuesta.json();
                const avisar = inicializado && datos.notificaciones.some(item => item.sonido && !item.leida && !vistos.has(item.id));
                datos.notificaciones.forEach(item => vistos.add(item.id));
                inicializado = true;
                this.notificaciones = datos.notificaciones;
                this.total = datos.total;
                this.error = false;
                if (avisar) this.reproducir();
                this.$nextTick(() => window.lucide?.createIcons());
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },

        async alternarSonido() {
            if (this.sonido) {
                this.sonido = false;
                return;
            }

            const AudioContext = window.AudioContext ?? window.webkitAudioContext;
            if (!AudioContext) return;
            try {
                audio ??= new AudioContext();
                await audio.resume();
                this.sonido = audio.state === 'running';
            } catch {
                this.sonido = false;
            }
        },

        reproducir() {
            if (!this.sonido || audio?.state !== 'running') return;

            const inicio = audio.currentTime;
            const tono = audio.createOscillator();
            const volumen = audio.createGain();
            tono.frequency.value = 660;
            volumen.gain.setValueAtTime(0.001, inicio);
            volumen.gain.exponentialRampToValueAtTime(0.12, inicio + 0.025);
            volumen.gain.exponentialRampToValueAtTime(0.001, inicio + 0.18);
            tono.connect(volumen).connect(audio.destination);
            tono.start(inicio);
            tono.stop(inicio + 0.19);
        },

        async registrarLectura(url, metodo) {
            const respuesta = await fetch(url, {
                method: metodo,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
            });

            if (!respuesta.ok || respuesta.redirected) throw new Error('No se pudo marcar la notificación.');
        },

        async clickNotificacion(item) {
            if (!item.leida) {
                this.guardando = true;
                try {
                    await this.registrarLectura(urls.leer.replace('__id__', encodeURIComponent(item.id)), 'PATCH');
                    item.leida = true;
                    this.total = this.notificaciones.filter(n => !n.leida).length;
                } catch {
                    this.error = true;
                } finally {
                    this.guardando = false;
                }
            }
            this.open = false;
            window.dispatchEvent(new CustomEvent('petdiatria:navigate', { detail: item.url }));
        },

        async marcarTodas() {
            this.guardando = true;
            try {
                await this.registrarLectura(urls.todas, 'POST');
                this.notificaciones.forEach(item => { item.leida = true; });
                this.total = 0;
            } catch {
                this.error = true;
            } finally {
                this.guardando = false;
            }
        },
    };
};
