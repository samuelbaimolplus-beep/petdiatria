import { navigate } from './navigation';

export const normalizar = texto => String(texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[_\[\]]/g, ' ').replace(/\s+/g, ' ').trim();
const visible = elemento => elemento.getClientRects().length && !elemento.disabled && elemento.getAttribute('aria-disabled') !== 'true';
const nombre = campo => campo.labels?.[0]?.textContent?.trim() || campo.getAttribute('aria-label') || campo.placeholder || campo.name;
export const camposVisibles = () => [...document.querySelectorAll('main input[name], main select[name], main textarea[name]')]
    .filter(campo => visible(campo) && !campo.readOnly && !['hidden', 'password', 'file', 'submit', 'button'].includes(campo.type));
const formularios = () => [...new Set(camposVisibles().filter(c => c.form && c.form.method.toLowerCase() !== 'get').map(c => c.form))];
const controles = () => [...document.querySelectorAll('main button, main a[href]')].filter(visible);
const etiqueta = elemento => normalizar(elemento.textContent || elemento.getAttribute('aria-label'));
const raiz = texto => normalizar(texto).replace(/s\b/g, '');

export function escribirCampo(campo, texto) {
    if (campo.tagName === 'SELECT') {
        const opciones = [...campo.options].filter(o => !o.disabled && (normalizar(o.text) === normalizar(texto) || normalizar(o.value) === normalizar(texto)));
        if (opciones.length !== 1) throw new Error('Indica una opción exacta: '+[...campo.options].filter(o => o.value).map(o => o.text).join(', '));
        campo.value = opciones[0].value;
    } else if (['checkbox', 'radio'].includes(campo.type)) {
        if (!/^(si|no|marcar|desmarcar|verdadero|falso)$/.test(normalizar(texto))) throw new Error('Di sí o no para esta casilla.');
        campo.checked = /^(si|marcar|verdadero)$/.test(normalizar(texto));
    } else campo.value = texto;
    campo.dispatchEvent(new Event('input', { bubbles: true }));
    campo.dispatchEvent(new Event('change', { bubbles: true }));
    campo.focus();
}

export function prepararGuardado(asistente) {
    const lista = formularios();
    const enfocado = asistente.campoActual?.isConnected ? asistente.campoActual : document.activeElement;
    const actual = lista.includes(enfocado?.form) ? enfocado.form : lista.length === 1 ? lista[0] : null;
    if (!actual) throw new Error('Abre un único formulario o enfoca un campo del formulario que quieres guardar.');
    if (!actual.reportValidity()) throw new Error('Completa los campos requeridos antes de guardar.');
    // Deleting and state transitions always use their own existing screen confirmation.
    if (/delete/i.test(actual.querySelector('[name="_method"]')?.value || '') || /\/(?:cancelar|anular|cambiar-estado|toggle-estado|alta|venta|cobro|cierre)(?:\/|$)/.test(new URL(actual.action, location.origin).pathname)) {
        throw new Error('Revisa y confirma esta operación con el botón de la pantalla.');
    }
    asistente.formularioPendiente = actual;
    asistente.informar('Revisa los datos y confirma el guardado en pantalla.');
}

export function abrirControl(texto) {
    const solicitado = normalizar(texto).replace(/^nuev /, '');
    const objetivo = { internacion: 'ingreso a hospital', vehiculo: 'unidad', propietario: 'cliente' }[solicitado] || solicitado;
    const coincidencias = controles().filter(c => c.type !== 'submit' && !c.closest('form') &&
        /^(nuevo|nueva|crear|registrar|agregar|anadir|agendar|programar|ingresar|abrir|bloquear)\b/.test(etiqueta(c)) &&
        (!objetivo || raiz(etiqueta(c)).includes(raiz(objetivo)) || (objetivo === 'bloqueo' && etiqueta(c).startsWith('bloquear'))));
    if (!coincidencias.length) {
        const existentes = formularios().filter(form => [...form.querySelectorAll('h2, h3, button')].some(c =>
            /^(nuevo|nueva|crear|registrar|agregar|anadir)/.test(etiqueta(c)) && raiz(etiqueta(c)).includes(raiz(objetivo))));
        if (existentes.length === 1) { camposVisibles().find(c => c.form === existentes[0])?.focus(); return; }
    }
    if (coincidencias.length !== 1) throw new Error('Indica un formulario de esta pantalla: '+controles().filter(c => /^(nuevo|nueva|crear|agregar|registrar|programar)\b/.test(etiqueta(c))).map(c => c.textContent.trim()).join(', '));
    coincidencias[0].click();
}

export async function filtrarPantalla(texto, rango, obligatorio = false) {
    const n = normalizar(texto);
    const filtros = camposVisibles().filter(c => c.form?.method.toLowerCase() === 'get');
    const url = new URL(location.href);
    let aplicados = 0;
    if (rango) {
        const desde = filtros.find(c => ['fecha_desde', 'desde', 'fecha_inicio'].includes(c.name));
        const hasta = filtros.find(c => ['fecha_hasta', 'hasta', 'fecha_fin'].includes(c.name));
        const fecha = filtros.find(c => c.name === 'fecha');
        if (desde && hasta) { url.searchParams.set(desde.name, rango[0]); url.searchParams.set(hasta.name, rango[1]); aplicados++; }
        else if (fecha && rango[0] === rango[1]) { url.searchParams.set('fecha', rango[0]); aplicados++; }
        else if (obligatorio) throw new Error('Esta pantalla no ofrece ese rango de fechas. Usa un reporte con fechas.');
    }
    for (const campo of filtros.filter(c => c.tagName === 'SELECT')) {
        const opciones = [...campo.options].filter(o => o.value && (raiz(n).includes(raiz(o.text)) || raiz(n).includes(raiz(o.value.replace(/_/g, ' ')))));
        if (opciones.length === 1) { url.searchParams.set(campo.name, opciones[0].value); aplicados++; }
    }
    if (/proximos? a vencer|por vencer/.test(n) && filtros.some(c => c.name === 'vencimiento')) { url.searchParams.set('vencimiento', 'POR_VENCER'); aplicados++; }
    if (/quitar filtros|limpia filtros|todos los estados/.test(n)) {
        filtros.forEach(c => url.searchParams.delete(c.name)); aplicados++;
    }
    if (!aplicados) {
        if (obligatorio) throw new Error('Ese filtro no está disponible aquí. Di «qué puedo decir aquí» para conocer los filtros de esta pantalla.');
        return false;
    }
    url.searchParams.delete('page');
    return navigate(url.pathname + url.search);
}

export async function comandoPantalla(asistente, texto) {
    const n = normalizar(texto).replace(/[.!?¿¡]+$/g, '');
    if (/^(ayuda|que puedo decir(?: aqui)?|comandos|que puedes hacer)$/.test(n)) {
        const campos = camposVisibles();
        const filtros = campos.filter(c => c.form?.method.toLowerCase() === 'get');
        const botones = controles().filter(c => /^(nuevo|nueva|crear|agregar|registrar|programar)\b/.test(etiqueta(c)));
        asistente.informar('Puedes preguntar «dime qué citas tengo hoy» o «dime la última cita del paciente 6274», abrir cualquier módulo autorizado por su nombre, buscar una ficha, decir «atrás» o «descárgame todos los reportes» (PDF por defecto). '+
            (botones.length ? 'Formularios: '+botones.map(c => c.textContent.trim()).join(', ')+'. ' : '')+
            (filtros.length ? 'Filtros: '+filtros.map(c => nombre(c)+(c.options ? ' ('+[...c.options].filter(o => o.value).map(o => o.text).join(', ')+')' : '')).join('; ')+'. ' : '')+
            (formularios().length ? 'Di «siguiente campo», «en [campo] escribe [texto]», «revisa qué falta» o «guarda el formulario». Campos: '+campos.filter(c => c.form?.method !== 'get').map(nombre).join(', ')+'.' : ''));
        return true;
    }
    if (/^(atras|vuelve|volver|regresa|retrocede|pagina anterior)$/.test(n)) { history.back(); asistente.informar('Volviendo a la página anterior.'); return true; }
    if (/^(siguiente campo|campo siguiente|anterior campo|campo anterior)$/.test(n)) {
        const campos = camposVisibles();
        if (!campos.length) throw new Error('No hay campos editables visibles.');
        const indice = campos.indexOf(asistente.campoActual?.isConnected ? asistente.campoActual : document.activeElement);
        const siguiente = n.includes('anterior') ? (indice <= 0 ? campos.length - 1 : indice - 1) : (indice + 1) % campos.length;
        campos[siguiente].focus(); asistente.informar(nombre(campos[siguiente])); return true;
    }
    const dictado = texto.match(/^(?:en (.+?) (?:escribe|pon|dicta)|(?:escribe|dicta) en (.+?))\s+(.+)$/iu);
    if (dictado) {
        const buscado = normalizar(dictado[1] || dictado[2]);
        let campos = camposVisibles().filter(c => normalizar(c.name) === buscado || normalizar(nombre(c).replace(/\*/g, '')) === buscado);
        if (campos.length > 1 && asistente.campoActual?.isConnected) campos = campos.filter(c => c.form === asistente.campoActual.form);
        if (campos.length !== 1) throw new Error('No encuentro un campo único con ese nombre. Enfoca el campo o di «qué puedo decir aquí».');
        escribirCampo(campos[0], dictado[3]); asistente.informar('Campo completado. Revisa el texto antes de guardar.'); return true;
    }
    if (/^(revisa que falta|validar|valida el formulario|revisar formulario)$/.test(n)) {
        const faltantes = camposVisibles().filter(c => !c.checkValidity());
        faltantes[0]?.focus();
        asistente.informar(faltantes.length ? 'Revisa: '+faltantes.map(nombre).join(', ')+'.' : 'Los campos visibles cumplen la validación del navegador. El servidor comprobará los datos al guardar.'); return true;
    }
    if (/^(sus vacunas|su historial|su ficha)$/.test(n)) {
        const patron = n === 'sus vacunas' ? /carnet|vacunas|vacunacion/ : n === 'su historial' ? /historial clinico|historia clinica/ : /ficha de mascota/;
        const enlace = controles().filter(c => (c.tagName === 'A' || c.type === 'button') && patron.test(etiqueta(c)));
        if (enlace.length !== 1) throw new Error('Abre primero la ficha de una mascota con ese acceso disponible.');
        enlace[0].click(); asistente.informar('Abriendo el acceso de esta mascota.'); return true;
    }
    // Open-ended filters with a correction belong to the full-phrase interpreter.
    if (/\b(perdon|perdona|perdone|mejor|quise decir|quiero decir|en realidad|no era|rectifico|corrijo|correccion|sino|en vez de|olvida|olvidalo|pero|espera|esperate|digo|o sea)\b|\bno\b|\.{2,}|…/.test(n)) return false;
    if (!document.querySelector('#disenador-reportes') && /^(solo |filtra |filtrar |quitar filtros|limpia filtros|todos los estados)/.test(n)) {
        await filtrarPantalla(texto, null, true); asistente.informar('Filtros aplicados.'); return true;
    }
    return false;
}
