let siguienteId = 0;

const normalizar = texto => texto.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
const nodo = (tag, clase, texto = '') => {
    const elemento = document.createElement(tag);
    elemento.className = clase;
    elemento.textContent = texto;
    return elemento;
};

function opcionNativa(opcion) {
    return {
        id: opcion.value, titulo: opcion.dataset.titulo || opcion.text.trim(),
        subtitulo: opcion.dataset.subtitulo, propietario: opcion.dataset.propietario,
        documento: opcion.dataset.documento, especie: opcion.dataset.especie,
    };
}

function selector(select, cleanup) {
    if (select.multiple || select.size > 1) return;
    const remoto = select.dataset.buscarUrl;
    const id = `selector-buscable-${++siguienteId}`;
    const caja = nodo('span', 'selector-buscable');
    caja.hidden = true;
    const control = nodo('span', 'selector-buscable-control');
    const entrada = nodo('input', 'selector-buscable-entrada');
    const limpiar = nodo('button', 'selector-buscable-limpiar', '×');
    const panel = nodo('span', 'selector-buscable-panel');
    const popoverDisponible = typeof panel.showPopover === 'function';
    const estado = nodo('span', 'selector-buscable-estado');
    const lista = nodo('span', 'selector-buscable-lista');
    const mas = nodo('button', 'selector-buscable-mas', 'Cargar más resultados');

    entrada.type = 'text';
    entrada.id = id;
    entrada.autocomplete = 'off';
    entrada.maxLength = 100;
    entrada.setAttribute('role', 'combobox');
    entrada.setAttribute('aria-autocomplete', 'list');
    entrada.setAttribute('aria-expanded', 'false');
    entrada.setAttribute('aria-controls', `${id}-lista`);
    const etiqueta = select.dataset.buscarEtiqueta || select.getAttribute('aria-label')
        || (select.labels?.[0] ?? select.previousElementSibling)?.textContent.trim()
        || 'Buscar una opción';
    entrada.setAttribute('aria-label', etiqueta);
    if (select.getAttribute('aria-describedby')) entrada.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    limpiar.type = mas.type = 'button';
    limpiar.setAttribute('aria-label', `Limpiar: ${etiqueta}`);
    if (popoverDisponible) {
        panel.setAttribute('popover', 'manual');
    } else {
        panel.classList.add('selector-buscable-panel-en-linea');
        panel.hidden = true;
    }
    lista.id = `${id}-lista`;
    lista.setAttribute('role', 'listbox');
    lista.setAttribute('aria-label', etiqueta);
    estado.setAttribute('role', 'status');
    control.append(entrada, limpiar);
    panel.append(estado, lista, mas);
    caja.append(control, panel);
    select.after(caja);

    let abierto = false;
    let consulta = '';
    let resultados = [];
    let activo = -1;
    let hayMas = false;
    let pagina = 1;
    let espera;
    let solicitud;
    let invalidado = false;
    let punteroDentro = false;

    function sincronizar() {
        const opcionesVisibles = [...select.options].filter(o => o.value && !o.disabled && !o.hidden);
        const habilitar = Boolean(remoto || opcionesVisibles.length >= 8);
        caja.hidden = !habilitar;
        select.classList.toggle('selector-buscable-nativo', habilitar);
        if (habilitar) {
            select.tabIndex = -1;
            select.setAttribute('aria-hidden', 'true');
        } else {
            select.removeAttribute('tabindex');
            select.removeAttribute('aria-hidden');
        }
        entrada.disabled = select.matches(':disabled');
        entrada.setAttribute('aria-required', String(select.required));
        entrada.placeholder = select.dataset.buscarInicio || select.querySelector('option[value=""]')?.text.trim() || 'Busca y selecciona';
        limpiar.hidden = select.required || !select.value || !select.querySelector('option[value=""]') || entrada.disabled;
        if (entrada.disabled || !habilitar) cerrar();
        if (!abierto) entrada.value = select.value ? opcionNativa(select.selectedOptions[0]).titulo : '';
        if (select.validity.valid) {
            invalidado = false;
            entrada.removeAttribute('aria-invalid');
        }
    }

    function ubicar() {
        if (!popoverDisponible) return;
        const b = control.getBoundingClientRect();
        const margen = 8;
        const vista = window.visualViewport;
        const fondo = vista ? vista.offsetTop + vista.height : window.innerHeight;
        const arriba = b.top - (vista?.offsetTop || 0) - margen * 2;
        const abajo = fondo - b.bottom - margen * 2;
        const invertir = abajo < 185 && arriba > abajo;
        const disponible = Math.max(60, invertir ? arriba : abajo);
        panel.style.left = `${b.left}px`;
        panel.style.width = `${b.width}px`;
        panel.style.maxHeight = `${Math.min(270, disponible)}px`;
        panel.style.top = invertir ? 'auto' : `${b.bottom + margen}px`;
        panel.style.bottom = invertir ? `${window.innerHeight - b.top + margen}px` : 'auto';
    }

    function activar(indice) {
        activo = indice;
        [...lista.children].forEach((item, i) => item.toggleAttribute('data-activo', i === indice));
        if (indice < 0) {
            entrada.removeAttribute('aria-activedescendant');
        } else {
            const opcion = lista.children[indice];
            entrada.setAttribute('aria-activedescendant', opcion.id);
            opcion.scrollIntoView({ block: 'nearest' });
        }
    }

    function renderizar(mensaje = '') {
        lista.replaceChildren();
        lista.scrollTop = 0;
        activo = -1;
        entrada.removeAttribute('aria-activedescendant');
        mas.hidden = !hayMas;
        estado.textContent = mensaje || (resultados.length ? '' : 'No hay coincidencias.');
        if (invalidado && !mensaje && !resultados.length) estado.textContent = 'Selecciona un resultado para completar el campo.';
        resultados.forEach((resultado, i) => {
            const item = nodo('span', 'selector-buscable-opcion');
            item.id = `${id}-opcion-${i}`;
            item.dataset.indice = i;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(String(resultado.id) === select.value));
            const titulo = nodo('strong', '', resultado.titulo);
            if (remoto || resultado.propietario) titulo.append(nodo('small', 'selector-buscable-codigo', `#${resultado.id}`));
            item.append(titulo);
            if (resultado.subtitulo) item.append(nodo('span', '', resultado.subtitulo));
            if (resultado.propietario) item.append(nodo('span', '', `Propietario: ${resultado.propietario}`));
            if (resultado.documento) item.append(nodo('span', '', `CI: ${resultado.documento}`));
            lista.append(item);
        });
    }

    function buscarLocal() {
        const palabras = normalizar(consulta.trim()).split(/\s+/);
        resultados = [...select.options].filter(o => o.value && !o.disabled && !o.hidden).map(opcionNativa).filter(o => {
            const texto = normalizar([o.titulo, o.subtitulo, o.propietario, o.documento, o.id].filter(Boolean).join(' '));
            return palabras.every(p => texto.includes(p.replace(/^#/, '')));
        });
        renderizar();
    }

    async function buscarRemoto(anexar) {
        const actual = new AbortController();
        solicitud = actual;
        entrada.setAttribute('aria-busy', 'true');
        estado.textContent = 'Buscando…';
        mas.disabled = true;
        try {
            const response = await fetch(remoto, {
                method: 'POST', signal: actual.signal, cache: 'no-store',
                headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ q: consulta, pagina: anexar ? pagina + 1 : 1 }),
            });
            if (!response.ok) throw new Error();
            const datos = await response.json();
            if (actual.signal.aborted || !abierto) return;
            const seleccionableDesde = anexar ? resultados.length : 0;
            resultados = anexar ? resultados.concat(datos.resultados) : datos.resultados;
            pagina = anexar ? pagina + 1 : 1;
            hayMas = datos.mas;
            renderizar();
            if (anexar && resultados.length > seleccionableDesde) {
                entrada.focus({ preventScroll: true });
                activar(seleccionableDesde);
            }
        } catch {
            if (!actual.signal.aborted) estado.textContent = 'No se pudo cargar la lista. Vuelve a intentar la búsqueda.';
        } finally {
            if (solicitud === actual && !actual.signal.aborted) {
                entrada.removeAttribute('aria-busy');
                mas.disabled = false;
            }
        }
    }

    function buscar(demora = 0) {
        if (!remoto) {
            buscarLocal();
            return;
        }
        clearTimeout(espera);
        solicitud?.abort();
        resultados = [];
        hayMas = false;
        renderizar('Buscando…');
        espera = setTimeout(() => buscarRemoto(false), demora);
    }

    function abrir(texto = '') {
        if (abierto || caja.hidden || entrada.disabled) return;
        abierto = true;
        consulta = texto;
        entrada.setAttribute('aria-expanded', 'true');
        if (popoverDisponible) panel.showPopover();
        else panel.hidden = false;
        ubicar();
        window.addEventListener('resize', ubicar);
        window.addEventListener('scroll', ubicar, true);
        window.visualViewport?.addEventListener('resize', ubicar);
        buscar();
    }

    function cerrar() {
        if (!abierto) return;
        abierto = false;
        clearTimeout(espera);
        solicitud?.abort();
        entrada.removeAttribute('aria-busy');
        entrada.removeAttribute('aria-activedescendant');
        entrada.setAttribute('aria-expanded', 'false');
        if (popoverDisponible) {
            if (panel.matches(':popover-open')) panel.hidePopover();
        } else {
            panel.hidden = true;
        }
        window.removeEventListener('resize', ubicar);
        window.removeEventListener('scroll', ubicar, true);
        window.visualViewport?.removeEventListener('resize', ubicar);
        entrada.value = select.value ? opcionNativa(select.selectedOptions[0]).titulo : '';
    }

    function elegir(resultado) {
        if (resultado && remoto && ![...select.options].some(o => o.value === String(resultado.id))) {
            const opcion = new Option(resultado.titulo, resultado.id);
            for (const campo of ['titulo', 'subtitulo', 'propietario', 'documento', 'especie']) {
                opcion.dataset[campo] = resultado[campo] ?? '';
            }
            select.add(opcion);
        }
        select.value = resultado ? String(resultado.id) : '';
        cerrar();
        select.dispatchEvent(new Event('change', { bubbles: true }));
        sincronizar();
    }

    entrada.addEventListener('focus', () => {
        abrir();
        entrada.select();
    });
    entrada.addEventListener('click', () => abrir());
    entrada.addEventListener('input', () => {
        if (!abierto) {
            abrir(entrada.value);
            return;
        }
        consulta = entrada.value;
        buscar(220);
    });
    entrada.addEventListener('keydown', evento => {
        punteroDentro = false;
        if (evento.key === 'Escape' && abierto) {
            evento.preventDefault();
            evento.stopPropagation();
            cerrar();
        }
        if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
            evento.preventDefault();
            abrir();
            if (resultados.length) {
                const paso = evento.key === 'ArrowDown' ? 1 : -1;
                activar(activo < 0 ? (paso > 0 ? 0 : resultados.length - 1) : Math.min(resultados.length - 1, Math.max(0, activo + paso)));
            }
        }
        if (evento.key === 'Enter' && abierto) {
            evento.preventDefault();
            if (activo >= 0) elegir(resultados[activo]);
            else if (resultados.length === 1 && !hayMas) elegir(resultados[0]);
        }
    });
    lista.addEventListener('pointerdown', evento => {
        if (evento.pointerType === 'mouse') evento.preventDefault();
    });
    lista.addEventListener('click', evento => {
        const opcion = evento.target.closest('[data-indice]');
        if (opcion) elegir(resultados[Number(opcion.dataset.indice)]);
    });
    limpiar.addEventListener('click', () => {
        entrada.focus();
        elegir(null);
    });
    mas.addEventListener('click', () => buscarRemoto(true));
    caja.addEventListener('focusout', evento => {
        if (!punteroDentro && evento.relatedTarget && !caja.contains(evento.relatedTarget)) cerrar();
    });
    const fuera = evento => {
        punteroDentro = caja.contains(evento.target);
        if (!punteroDentro) cerrar();
    };
    document.addEventListener('pointerdown', fuera);
    select.addEventListener('change', sincronizar);
    select.addEventListener('invalid', evento => {
        if (caja.hidden) return;
        evento.preventDefault();
        invalidado = true;
        entrada.setAttribute('aria-invalid', 'true');
        entrada.focus();
        estado.textContent = 'Selecciona un resultado para completar el campo.';
    });
    const restaurar = () => queueMicrotask(sincronizar);
    const formulario = select.form;
    formulario?.addEventListener('reset', restaurar);

    const observador = new MutationObserver(() => {
        sincronizar();
        if (abierto && !remoto) buscarLocal();
    });
    observador.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'hidden', 'selected', 'required'] });
    queueMicrotask(sincronizar);
    cleanup(() => {
        cerrar();
        observador.disconnect();
        document.removeEventListener('pointerdown', fuera);
        formulario?.removeEventListener('reset', restaurar);
        caja.remove();
    });

    return sincronizar;
}

export default function registrarSelectorBuscable(Alpine) {
    Alpine.directive('buscable', (select, { expression }, { evaluateLater, effect, cleanup }) => {
        const sincronizar = selector(select, cleanup);
        if (expression && sincronizar) {
            const leerModelo = evaluateLater(expression);
            effect(() => leerModelo(() => queueMicrotask(sincronizar)));
        }
    });
}
