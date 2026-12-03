export default function reportesDinamicos(catalogo, rutas, usuario) {
    const vacio = () => ({ fuente: '', columnas: [], agrupar: [], metrica: '', medida: '', orden: '', direccion: 'asc', filtros: [], comparar: false });
    const clave = `petdiatria-reportes-${usuario}`;
    let consulta;
    let grafico;
    let siguienteFiltro = 0;
    let revisarExportaciones;
    let consultaProgramada;

    return {
        catalogo, configuracion: vacio(), resultado: null, aplicado: null, resumenAnterior: null,
        busqueda: '', guardados: [], recientes: [], favoritos: [], trabajos: [], nombreGuardado: '',
        estado: '', error: '', tipoGrafico: '', formato: '', descargando: false, opciones: {},

        init() {
            try {
                const datos = JSON.parse(localStorage.getItem(clave) || '{}');
                this.guardados = datos.guardados || [];
                this.recientes = (datos.recientes || []).filter(fuente => catalogo[fuente]);
                this.favoritos = (datos.favoritos || []).filter(fuente => catalogo[fuente]);
                this.trabajos = datos.trabajos || [];
            } catch { /* Se puede consultar sin almacenamiento local. */ }
            this.revisarTrabajos();
            revisarExportaciones = setInterval(() => this.revisarTrabajos(), 4000);
        },
        destroy() {
            consulta?.abort();
            grafico?.destroy();
            clearInterval(revisarExportaciones);
            clearTimeout(consultaProgramada);
        },
        get fuentes() {
            const texto = this.busqueda.toLocaleLowerCase('es');
            return Object.entries(catalogo).filter(([, fuente]) =>
                `${fuente.nombre} ${fuente.categoria}`.toLocaleLowerCase('es').includes(texto));
        },
        get campos() {
            return Object.entries(catalogo[this.configuracion.fuente]?.campos || {});
        },
        get camposNumericos() {
            return this.campos.filter(([, campo]) => campo[1] === 'numero');
        },
        get columnasOrdenables() {
            const columnas = this.configuracion.metrica ? this.configuracion.agrupar : this.configuracion.columnas;
            return this.campos.filter(([id]) => columnas.includes(id));
        },
        elegirFuente(fuente) {
            if (!catalogo[fuente]) return;
            consulta?.abort();
            clearTimeout(consultaProgramada);
            this.configuracion = { ...vacio(), fuente, columnas: Object.keys(catalogo[fuente].campos).slice(0, 5) };
            this.error = '';
            this.estado = '';
            this.resultado = null;
            this.aplicado = null;
            this.resumenAnterior = null;
            this.dibujar();
            document.dispatchEvent(new CustomEvent('petdiatria:report-source', { detail: fuente }));
        },
        agregarFiltro() {
            if (this.configuracion.filtros.length >= 30 || !this.campos.length) return;
            this.configuracion.filtros.push({ id: ++siguienteFiltro, campo: this.campos[0][0], operador: 'eq', valor: '' });
        },
        alternarFavorito() {
            const fuente = this.configuracion.fuente;
            if (!catalogo[fuente]) return;
            this.favoritos = this.favoritos.includes(fuente)
                ? this.favoritos.filter(item => item !== fuente)
                : [...this.favoritos, fuente];
            this.persistir();
        },
        async cargarOpciones(filtro) {
            if (this.configuracion.fuente !== 'pacientes' || !['especies.nombre', 'razas.nombre'].includes(filtro.campo)
                || !['eq', 'ne'].includes(filtro.operador)) return;
            const parametros = new URLSearchParams({ campo: filtro.campo });
            const especie = this.configuracion.filtros.find(item => item.campo === 'especies.nombre' && item.operador === 'eq')?.valor;
            if (especie && filtro.campo === 'razas.nombre') parametros.set('especie', especie);
            const respuesta = await fetch(`${rutas.opciones}?${parametros}`, { headers: { Accept: 'application/json' } }).catch(() => null);
            if (respuesta?.ok) this.opciones[filtro.id] = await respuesta.json();
        },
        programarConsulta() {
            clearTimeout(consultaProgramada);
            if (!this.resultado || this.configuracion.filtros.some(item => item.operador !== 'empty' && !item.valor?.trim())
                || (this.configuracion.metrica && this.configuracion.metrica !== 'count' && !this.configuracion.medida)) return;
            consultaProgramada = setTimeout(() => this.consultar(), 350);
        },
        async enviar(url, datos, opciones = {}) {
            const respuesta = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify(datos),
                ...opciones,
            });
            if (!respuesta.ok) {
                const error = await respuesta.json().catch(() => ({}));
                throw new Error(Object.values(error.errors || {}).flat()[0] || error.message || 'No se pudo completar la operación.');
            }
            return respuesta;
        },
        async consultar(pagina = 1, desdeResultado = false, configAlternativa = null) {
            clearTimeout(consultaProgramada);
            if (!desdeResultado && !configAlternativa) this.resumenAnterior = null;
            const configuracion = configAlternativa || (desdeResultado ? this.aplicado : JSON.parse(JSON.stringify(this.configuracion)));
            if (!configuracion?.fuente) return;
            consulta?.abort();
            consulta = new AbortController();
            const signal = consulta.signal;
            this.estado = 'Consultando…';
            this.error = '';
            try {
                const respuesta = await this.enviar(rutas.consulta, { ...configuracion, page: pagina }, { signal });
                const resultado = await respuesta.json();
                if (signal.aborted) return;
                this.resultado = resultado;
                this.aplicado = configuracion;
                this.recientes = [configuracion.fuente, ...this.recientes.filter(id => id !== configuracion.fuente)].slice(0, 5);
                this.persistir();
                this.$nextTick(() => this.dibujar());
                return true;
            } catch (error) {
                if (!signal.aborted) this.error = error.message;
            } finally {
                if (!signal.aborted) this.estado = '';
            }
        },
        async verRegistros(fila) {
            const resumen = this.aplicado;
            if (!resumen?.metrica || !resumen.agrupar.length) return;
            const detalle = JSON.parse(JSON.stringify(resumen));
            if (resumen.comparar && fila[0] === 'Anterior') {
                const filtro = detalle.filtros.find(item => item.operador === 'between' && catalogo[resumen.fuente].campos[item.campo]?.[1] === 'fecha');
                if (!filtro) return;
                const [desde, hasta] = filtro.valor.split(',').map(fecha => Date.parse(fecha.trim()));
                const dia = 86400000;
                const fecha = instante => new Date(instante).toISOString().slice(0, 10);
                filtro.valor = `${fecha(desde - (hasta - desde) - dia)},${fecha(desde - dia)}`;
                if (resumen.comparacion === 'mes_anterior') {
                    const actual = new Date(desde);
                    filtro.valor = `${fecha(Date.UTC(actual.getUTCFullYear(), actual.getUTCMonth() - 1, 1))},${fecha(Date.UTC(actual.getUTCFullYear(), actual.getUTCMonth(), 0))}`;
                }
            }
            for (const [indice, campo] of resumen.agrupar.entries()) {
                const valor = fila[indice + (resumen.comparar ? 1 : 0)];
                if (valor && catalogo[resumen.fuente].campos[campo]?.[1] === 'fecha' && ['semana', 'mes'].includes(resumen.periodo)) {
                    const inicio = new Date(valor + 'T00:00:00Z');
                    const fin = new Date(inicio);
                    if (resumen.periodo === 'semana') fin.setUTCDate(fin.getUTCDate() + 6);
                    else { fin.setUTCMonth(fin.getUTCMonth() + 1, 0); }
                    detalle.filtros.push({ campo, operador: 'between', valor: `${valor},${fin.toISOString().slice(0, 10)}` });
                } else detalle.filtros.push({ campo, operador: valor === null || valor === '' ? 'empty' : 'eq', valor: String(valor ?? '') });
            }
            detalle.metrica = '';
            detalle.agrupar = [];
            detalle.medida = '';
            detalle.comparar = false;
            detalle.columnas = [...new Set([...resumen.agrupar, ...resumen.columnas])];
            if (await this.consultar(1, false, detalle)) this.resumenAnterior = resumen;
        },
        async volverResumen() {
            if (await this.consultar(1, false, this.resumenAnterior)) this.resumenAnterior = null;
        },
        async descargar(formato = this.formato) {
            if (!this.aplicado || !formato || this.descargando) return;
            this.descargando = true;
            this.error = '';
            try {
                const convertirJpg = formato === 'jpg' && !rutas.jpgServidor;
                const respuesta = await this.enviar(rutas.descarga, { ...this.aplicado, formato: convertirJpg ? 'png' : formato });
                if (respuesta.status === 202) {
                    const trabajo = await respuesta.json();
                    this.trabajos = [{ ...trabajo, estadoUrl: trabajo.url, url: null }, ...this.trabajos].slice(0, 6);
                    this.persistir();
                    this.$store.toast.success('Exportación en cola. El archivo aparecerá en Descargas en segundo plano.');
                    return 'pendiente';
                }
                let archivo = await respuesta.blob();
                if (convertirJpg) {
                    const imagen = await createImageBitmap(archivo);
                    const lienzo = document.createElement('canvas');
                    lienzo.width = imagen.width;
                    lienzo.height = imagen.height;
                    lienzo.getContext('2d').drawImage(imagen, 0, 0);
                    imagen.close();
                    archivo = await new Promise(resolve => lienzo.toBlob(resolve, 'image/jpeg', 0.92));
                    if (archivo?.type !== 'image/jpeg') throw new Error('Este navegador no pudo guardar la imagen en JPG.');
                }
                const descarga = URL.createObjectURL(archivo);
                const enlace = document.createElement('a');
                enlace.href = descarga;
                enlace.download = respuesta.headers.get('Content-Disposition')?.match(/filename="?([^";]+)/i)?.[1] || `reporte.${formato}`;
                if (convertirJpg) enlace.download = enlace.download.replace(/\.png$/i, '.jpg');
                enlace.click();
                setTimeout(() => URL.revokeObjectURL(descarga), 1000);
                this.$store.toast.success('Reporte descargado.');
                return true;
            } catch (error) {
                this.error = error.message;
            } finally {
                this.descargando = false;
            }
        },
        async revisarTrabajos() {
            for (const trabajo of this.trabajos) {
                if (trabajo.estado !== 'pendiente') continue;
                try {
                    const respuesta = await fetch(trabajo.estadoUrl, { headers: { Accept: 'application/json' } });
                    if (respuesta.status === 404) {
                        trabajo.estado = 'expirado';
                    } else if (respuesta.ok) {
                        Object.assign(trabajo, await respuesta.json());
                        if (trabajo.estado === 'listo') this.$store.toast.success('Reporte listo para descargar.');
                    }
                    if (trabajo.estado !== 'pendiente') this.persistir();
                } catch { /* Se consulta el estado de nuevo si vuelve la conexión. */ }
            }
        },
        guardar() {
            const nombre = this.nombreGuardado.trim();
            if (!nombre || !this.configuracion.fuente) return;
            this.guardados = [{ nombre, configuracion: JSON.parse(JSON.stringify(this.configuracion)) }, ...this.guardados.filter(item => item.nombre !== nombre)].slice(0, 20);
            this.nombreGuardado = '';
            const guardado = this.persistir();
            if (guardado) this.$store.toast.success('Configuración guardada en este navegador.');
            return guardado;
        },
        cargar(item) {
            if (!catalogo[item.configuracion.fuente]) return;
            this.elegirFuente(item.configuracion.fuente);
            this.configuracion = JSON.parse(JSON.stringify(item.configuracion));
            this.configuracion.filtros.forEach(filtro => { filtro.id = ++siguienteFiltro; });
            this.consultar();
        },
        persistir() {
            try {
                localStorage.setItem(clave, JSON.stringify({ guardados: this.guardados, recientes: this.recientes, favoritos: this.favoritos, trabajos: this.trabajos }));
                return true;
            } catch {
                return false;
            }
        },
        dibujar() {
            grafico?.destroy();
            grafico = null;
            if (!this.tipoGrafico || !this.aplicado?.metrica || !this.resultado?.filas.length || !window.Chart || !this.$refs.grafico) return;
            const area = this.tipoGrafico === 'area';
            grafico = new window.Chart(this.$refs.grafico, {
                type: area ? 'line' : this.tipoGrafico,
                data: {
                    labels: this.resultado.filas.map(fila => fila.slice(0, -1).join(' · ') || 'Total'),
                    datasets: [{
                        label: this.resultado.columnas.at(-1),
                        data: this.resultado.filas.map(fila => Number(fila.at(-1))),
                        backgroundColor: ['#4f46e5', '#059669', '#0284c7', '#d97706', '#db2777'],
                        borderColor: '#4f46e5',
                        fill: area,
                    }],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        },
        async recibirComando(comando) {
            try {
                if (comando.accion === 'exportar' && comando.fuentes?.length) {
                    const fallidos = [];
                    let generados = 0;
                    let pendientes = 0;
                    comando.informar(`Preparando ${comando.fuentes.length} reportes autorizados en ${comando.formatos.join(', ').toUpperCase()}. PDF es el formato predeterminado para facilitar la lectura.`);
                    for (const fuente of comando.fuentes) {
                        if (!catalogo[fuente]) { fallidos.push(fuente); continue; }
                        this.elegirFuente(fuente);
                        // The export endpoint validates and queries the configuration itself.
                        // Avoid a redundant preview per source, also keeping the batch below request limits.
                        this.aplicado = JSON.parse(JSON.stringify(this.configuracion));
                        for (const formato of comando.formatos) {
                            const resultado = await this.descargar(formato);
                            if (!resultado) fallidos.push(`${catalogo[fuente].nombre} (${formato})`);
                            else if (resultado === 'pendiente') pendientes++;
                            else generados++;
                        }
                    }
                    comando.informar(`${generados} archivos generados; ${pendientes} en segundo plano. El navegador puede pedir permiso para varias descargas.`);
                    if (fallidos.length) throw new Error('No se completaron: '+fallidos.join(', ')+'. Revisa las descargas antes de repetir.');
                    return;
                }
                if (comando.fuente && this.configuracion.fuente !== comando.fuente) this.elegirFuente(comando.fuente);
                if (!this.configuracion.fuente) throw new Error('Indica qué reporte quieres utilizar.');
                const configuracion = this.configuracion;
                if (comando.accion === 'guardar_configuracion') {
                    if (!comando.texto) throw new Error('Indica un nombre para la configuración.');
                    this.nombreGuardado = comando.texto;
                    if (!this.guardar()) throw new Error('El navegador no pudo guardar la configuración.');
                    comando.informar('Configuración guardada en este navegador.');
                } else if (comando.accion === 'grafico') {
                    if (!['bar', 'line', 'area', 'pie', 'doughnut'].includes(comando.destino) || !this.aplicado?.metrica) {
                        throw new Error('Genera primero un reporte con un cálculo y elige un tipo de gráfico.');
                    }
                    this.tipoGrafico = comando.destino;
                    this.$nextTick(() => this.dibujar());
                    comando.informar('Visualización actualizada.');
                } else if (comando.accion === 'exportar') {
                    if (!comando.formatos?.length) throw new Error('Indica el formato de descarga.');
                    if (!await this.consultar()) throw new Error(this.error || 'Abre un reporte antes de descargarlo.');
                    let enCola = false;
                    for (const formato of comando.formatos) {
                        const resultado = await this.descargar(formato);
                        if (!resultado) throw new Error(this.error || 'No se pudo descargar el reporte.');
                        enCola ||= resultado === 'pendiente';
                    }
                    comando.informar(enCola ? 'Revisa Descargas en segundo plano para ver los archivos en cola.' : `Se generaron las descargas solicitadas en ${comando.formatos.join(', ').toUpperCase()}. PDF es el formato predeterminado para facilitar la lectura.`);
                } else {
                    if (comando.accion === 'quitar_filtro') {
                        if (!comando.campo) throw new Error('Indica qué filtro quieres quitar.');
                        configuracion.filtros = configuracion.filtros.filter(item => item.campo !== comando.campo);
                    }
                    for (const clave of ['columnas', 'agrupar']) {
                        if (comando[clave]?.length) configuracion[clave] = comando[clave];
                    }
                    for (const clave of ['metrica', 'medida', 'orden', 'direccion', 'periodo', 'comparacion']) {
                        if (comando[clave]) configuracion[clave] = comando[clave];
                    }
                    if (typeof comando.comparar === 'boolean') configuracion.comparar = comando.comparar;
                    for (const filtro of comando.filtros ?? []) {
                        const existente = configuracion.filtros.find(item => item.campo === filtro.campo && item.operador === filtro.operador);
                        if (existente) existente.valor = filtro.valor;
                        else configuracion.filtros.push({ ...filtro, id: ++siguienteFiltro });
                    }
                    if (!await this.consultar()) throw new Error(this.error || 'Revisa los filtros del reporte.');
                    if (comando.texto === 'grafico') { this.tipoGrafico = comando.destino; this.$nextTick(() => this.dibujar()); }
                    comando.informar(`${this.resultado.titulo} · ${this.resultado.total} filas.`);
                }
            } catch (error) {
                comando.rechazar(error.message);
            } finally {
                comando.terminar();
            }
        },
    };
}
