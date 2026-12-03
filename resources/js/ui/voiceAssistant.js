import { navigate } from './navigation';
import { comandoPantalla, filtrarPantalla, abrirControl, prepararGuardado } from './voiceScreen';

export default function voiceAssistant(rutas, audioAlternativo) {
    let sesionLocal;
    let limiteLocal;
    let grabacion;
    let limiteGrabacion;
    let flujo;
    let lecturaId = 0;
    return {
        abierto: false, transcripcion: '', estado: '', fase: 'inactivo', error: '', idioma: 'es-BO',
        lectura: true, hablando: false, paginaCitas: null, resultados: [], fuente: '', formularioPendiente: null, campoActual: null,
        get ocupado() { return ['escuchando', 'procesando', 'ejecutando'].includes(this.fase); },
        get puedeGrabar() { return Boolean(audioAlternativo && navigator.mediaDevices?.getUserMedia && window.MediaRecorder); },
        async enviar(url, datos) {
            const cabeceras = { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content };
            if (!(datos instanceof FormData)) cabeceras['Content-Type'] = 'application/json';
            const respuesta = await fetch(url, { method: 'POST', headers: cabeceras, body: datos instanceof FormData ? datos : JSON.stringify(datos) });
            const cuerpo = await respuesta.json().catch(() => ({}));
            if (respuesta.status === 429) throw new Error('Has enviado muchos comandos seguidos. Espera un minuto y vuelve a intentarlo.');
            if (!respuesta.ok) throw new Error(Object.values(cuerpo.errors || {}).flat()[0] || cuerpo.message || 'No se pudo procesar la instrucción.');
            return cuerpo;
        },
        detenerLectura() {
            lecturaId++;
            window.speechSynthesis?.cancel();
            this.hablando = false;
        },
        informar(mensaje, fragmentos = [mensaje]) {
            this.estado = mensaje;
            this.detenerLectura();
            if (this.lectura && this.abierto && 'speechSynthesis' in window) {
                const id = lecturaId;
                const partes = fragmentos.flatMap(texto => texto.match(/[\s\S]{1,180}(?:\s|$)|[\s\S]{1,180}/g) || []);
                this.hablando = partes.length > 0;
                partes.forEach((parte, indice) => {
                    const locucion = new SpeechSynthesisUtterance(parte);
                    locucion.lang = this.idioma;
                    locucion.onend = locucion.onerror = () => { if (id === lecturaId && indice === partes.length - 1) this.hablando = false; };
                    speechSynthesis.speak(locucion);
                });
            }
        },
        cerrar() {
            this.abierto = false;
            this.detenerLectura();
            this.cancelarEscucha();
        },
        cancelarEscucha() {
            if (sesionLocal) {
                clearTimeout(limiteLocal);
                sesionLocal.control.abort();
                sesionLocal.captura?.cancelar();
                sesionLocal.contexto.close().catch(() => {});
                sesionLocal = null;
                this.fase = 'inactivo';
                this.estado = '';
            } else if (grabacion?.state === 'recording') {
                grabacion.onstop = null;
                clearTimeout(limiteGrabacion);
                grabacion.stop();
                flujo?.getTracks().forEach(pista => pista.stop());
                this.fase = 'inactivo';
                this.estado = '';
            }
        },
        async escucharLocal() {
            const Audio = window.AudioContext || window.webkitAudioContext;
            if (!navigator.mediaDevices?.getUserMedia || !Audio || !window.AudioWorkletNode) {
                this.fase = 'error';
                this.error = 'El micrófono necesita HTTPS y un navegador compatible.';
                return;
            }
            this.fase = 'procesando';
            this.estado = 'Preparando el reconocimiento en español…';
            let contexto;
            try {
                contexto = new Audio({ sampleRate: 16000 });
                const sesion = { contexto, control: new AbortController() };
                sesionLocal = sesion;
                await contexto.resume();
                const { abrirCapturaLocal } = await import('./voz-local');
                sesion.control.signal.throwIfAborted();
                sesion.captura = await abrirCapturaLocal(contexto, rutas.modelo, sesion.control.signal, () => this.finalizarEscuchaLocal());
                if (sesionLocal !== sesion) {
                    sesion.captura.cancelar();
                    return;
                }
                this.fase = 'escuchando';
                this.estado = 'Escuchando…';
                limiteLocal = setTimeout(() => this.finalizarEscuchaLocal(), 12000);
            } catch (error) {
                if (sesionLocal?.contexto !== contexto && contexto) return;
                sesionLocal = null;
                contexto?.close().catch(() => {});
                this.fase = 'error';
                this.estado = '';
                this.error = {
                    NotAllowedError: 'El navegador bloqueó el permiso del micrófono.',
                    NotFoundError: 'No se encontró un micrófono disponible.',
                    NotReadableError: 'No se pudo abrir el micrófono. Puede estar en uso por otra aplicación.',
                }[error.name] || error.message || 'No se pudo iniciar la escucha.';
            }
        },
        async finalizarEscuchaLocal() {
            const sesion = sesionLocal;
            if (!sesion?.captura || this.fase !== 'escuchando') return;
            clearTimeout(limiteLocal);
            this.fase = 'procesando';
            this.estado = 'Transcribiendo…';
            try {
                const texto = await sesion.captura.finalizar();
                if (sesionLocal !== sesion) return;
                if (!texto) throw new Error('No se detectó un comando. Pulsa Escuchar y vuelve a hablar.');
                this.transcripcion = texto;
                sesionLocal = null;
                await this.ejecutar(texto);
            } catch (error) {
                if (sesionLocal !== sesion) return;
                this.error = error.message;
                this.estado = '';
                this.fase = 'error';
            } finally {
                if (sesionLocal === sesion) sesionLocal = null;
                if (sesion.contexto.state !== 'closed') sesion.contexto.close().catch(() => {});
            }
        },
        confirmarGuardado() {
            const formulario = this.formularioPendiente;
            this.formularioPendiente = null;
            if (!formulario?.isConnected || !formulario.getClientRects().length || !formulario.reportValidity()) return;
            formulario.requestSubmit();
            this.informar('Guardado solicitado. Revisa la confirmación del formulario.');
        },
        async escuchar(forzarGrabacion = false) {
            if (this.ocupado) return;
            this.detenerLectura();
            this.error = '';
            this.estado = '';
            this.transcripcion = '';
            if (!forzarGrabacion) return this.escucharLocal();
            if (!this.puedeGrabar) {
                this.fase = 'inactivo';
                this.estado = 'El reconocimiento de voz no está disponible aquí.';
                return;
            }
            this.fase = 'escuchando';
            try {
                flujo = await navigator.mediaDevices.getUserMedia({ audio: true });
                grabacion = new MediaRecorder(flujo);
                const partes = [];
                grabacion.ondataavailable = e => partes.push(e.data);
                grabacion.onstop = async () => {
                    clearTimeout(limiteGrabacion);
                    flujo.getTracks().forEach(pista => pista.stop());
                    this.fase = 'procesando';
                    this.estado = 'Transcribiendo…';
                    try {
                        const audio = new FormData();
                        const tipo = grabacion.mimeType.split(';')[0];
                        const extension = tipo.includes('mp4') ? 'mp4' : tipo.includes('ogg') ? 'ogg' : 'webm';
                        audio.append('audio', new Blob(partes, { type: tipo }), `comando.${extension}`);
                        const respuesta = await this.enviar(rutas.transcribir, audio);
                        const texto = respuesta.texto?.trim();
                        if (!texto) throw new Error('No se detectó un comando. Vuelve a intentarlo.');
                        if (!this.abierto) { this.fase = 'inactivo'; return; }
                        this.transcripcion = texto;
                        await this.ejecutar(texto);
                    } catch (error) {
                        this.estado = '';
                        this.error = error.message;
                        this.fase = 'error';
                    }
                };
                grabacion.onerror = () => {
                    clearTimeout(limiteGrabacion);
                    flujo.getTracks().forEach(pista => pista.stop());
                    this.estado = '';
                    this.error = 'Se interrumpió la grabación. Vuelve a intentarlo.';
                    this.fase = 'error';
                };
                grabacion.start();
                limiteGrabacion = setTimeout(() => {
                    if (grabacion?.state === 'recording') grabacion.stop();
                }, 12000);
                this.estado = 'Grabando hasta 12 segundos…';
            } catch {
                flujo?.getTracks().forEach(pista => pista.stop());
                this.estado = '';
                this.fase = 'error';
                this.error = 'No se pudo abrir el micrófono. Revisa el permiso del navegador.';
            }
        },
        async ejecutar(texto) {
            this.fase = 'procesando';
            this.error = '';
            this.formularioPendiente = null;
            this.estado = 'Interpretando…';
            try {
                const seleccion = texto.match(/^abre (?:el )?(?:resultado )?(uno|dos|tres|cuatro|cinco|primero|segundo|tercero|cuarto|quinto)(?: resultado)?$/i);
                if (seleccion && this.resultados.length) {
                    const indice = ['uno', 'dos', 'tres', 'cuatro', 'cinco', 'primero', 'segundo', 'tercero', 'cuarto', 'quinto'].indexOf(seleccion[1].toLowerCase()) % 5;
                    const resultado = this.resultados[indice];
                    if (!resultado) throw new Error('No hay un resultado con ese número.');
                    if (await navigate(resultado.url)) this.informar('Ficha abierta.');
                    this.resultados = [];
                    return;
                }
                if (await comandoPantalla(this, texto)) return;
                this.resultados = [];
                const comando = await this.enviar(rutas.comando, { texto: texto.trim(), fuente: document.querySelector('#disenador-reportes') ? this.fuente : '', pantalla: location.pathname, pagina_citas: this.paginaCitas });
                this.fase = 'ejecutando';
                if (comando.accion === 'responder') {
                    this.paginaCitas = comando.siguiente_pagina_citas;
                    this.informar(comando.texto, comando.fragmentos);
                } else if (comando.accion === 'aclarar') {
                    this.informar(comando.texto);
                } else if (comando.accion === 'filtrar_pantalla') {
                    await filtrarPantalla(comando.texto || '', comando.rango, true);
                    this.informar('Filtros aplicados.');
                } else if (['navegar', 'formulario'].includes(comando.accion)) {
                    if (await navigate(comando.url)) {
                        await this.$nextTick();
                        if (comando.accion === 'navegar' && (comando.rango || comando.texto)) await filtrarPantalla(comando.texto || '', comando.rango, Boolean(comando.rango));
                        this.informar('Vista abierta.');
                    }
                } else if (comando.accion === 'abrir_control') {
                    if (location.pathname !== comando.url && !await navigate(comando.url)) return;
                    await this.$nextTick();
                    abrirControl(comando.texto);
                    this.informar('Formulario abierto.');
                } else if (comando.accion === 'buscar') {
                    const url = new URL(rutas.buscar, location.origin);
                    url.searchParams.set('q', comando.texto ?? '');
                    url.searchParams.set('ampliado', '1');
                    const respuesta = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (!respuesta.ok) throw new Error('No se pudo buscar el registro.');
                    const datos = await respuesta.json();
                    const mascotas = datos.mascotas.map(item => ({ ...item, url: comando.destino === 'historial' ? item.historial_url : comando.destino === 'vacunas' ? item.vacunas_url : item.url })).filter(item => item.url);
                    this.resultados = (comando.destino ? mascotas : [...mascotas, ...datos.clientes, ...datos.profesionales, ...datos.productos])
                        .slice(0, 5).map(item => ({ nombre: item.nombre, url: item.url }));
                    if (this.resultados.length === 1) {
                        if (await navigate(this.resultados[0].url)) this.informar('Ficha abierta.');
                        this.resultados = [];
                    } else {
                        this.informar(this.resultados.length
                            ? `${this.resultados.length} coincidencias. Pulsa Escuchar y di, por ejemplo, «abre el segundo resultado».`
                            : 'Sin coincidencias.');
                    }
                } else if (comando.accion === 'dictar') {
                    const campo = [...document.querySelectorAll('main [name]')].find(elemento =>
                        elemento.name === comando.campo && elemento.getClientRects().length && !elemento.disabled);
                    if (!campo || !comando.texto) throw new Error('Abre el formulario y deja visible el campo para dictar.');
                    campo.value = comando.texto;
                    campo.dispatchEvent(new Event('input', { bubbles: true }));
                    campo.focus();
                    this.informar('Campo completado. Revisa el texto antes de guardar.');
                } else if (comando.accion === 'guardar_formulario') {
                    prepararGuardado(this);
                } else {
                    if (!document.querySelector('#disenador-reportes') && !await navigate(comando.url)) return;
                    await this.$nextTick();
                    this.estado = 'Aplicando instrucción al reporte…';
                    await new Promise(resolve => {
                        const limite = setTimeout(() => {
                            this.error = 'El reporte no respondió a tiempo. Revisa los resultados antes de repetir.';
                            this.estado = '';
                            resolve();
                        }, comando.fuentes?.length ? 300000 : 30000);
                        document.querySelector('#disenador-reportes').dispatchEvent(new CustomEvent('petdiatria:report-command', {
                            detail: {
                                ...comando, informar: mensaje => this.informar(mensaje),
                                rechazar: mensaje => { this.error = mensaje; this.estado = ''; },
                                terminar: () => { clearTimeout(limite); resolve(); },
                            },
                        }));
                    });
                }
            } catch (error) {
                this.error = error.message;
                this.estado = '';
            } finally {
                this.fase = this.error ? 'error' : 'inactivo';
            }
        },
    };
}
