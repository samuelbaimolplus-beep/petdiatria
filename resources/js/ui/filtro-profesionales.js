export default function registrarFiltroProfesionales(Alpine) {
    Alpine.directive('profesionales', (select, { expression }, { evaluateLater, effect, cleanup }) => {
        const evaluar = evaluateLater(expression);
        const estado = document.createElement('p');
        estado.className = 'mt-1 text-xs text-slate-600';
        estado.setAttribute('role', 'status');
        select.insertAdjacentElement('afterend', estado);
        let consulta;
        let claveAnterior;
        let seleccion = select.value;
        let version = 0;
        const mostrarOpciones = (profesionales, mensaje) => {
            select.replaceChildren(new Option(mensaje, ''));
            for (const profesional of profesionales) {
                const etiqueta = `${profesional.nombre}${profesional.especialidad ? ` (${profesional.especialidad})` : ''}`;
                select.add(new Option(etiqueta, String(profesional.id)));
            }
            select.value = profesionales.some(p => String(p.id) === seleccion) ? seleccion : '';
        };
        effect(() => evaluar(criterios => {
            const datos = JSON.parse(JSON.stringify(criterios));
            const clave = JSON.stringify(datos);
            if (clave === claveAnterior) return;
            claveAnterior = clave;
            const actual = ++version;
            consulta?.abort();
            const servicios = [...new Set(datos.servicios ?? [])].filter(Boolean);
            const requiereServicios = select.hasAttribute('data-profesionales-requiere-servicios');
            seleccion = select.value || seleccion;
            if (!datos.paciente || (requiereServicios && !servicios.length)) {
                mostrarOpciones([], !datos.paciente ? 'Selecciona primero la mascota' : 'Selecciona primero los servicios');
                select.disabled = true;
                estado.textContent = '';
                return;
            }
            consulta = new AbortController();
            select.disabled = true;
            estado.textContent = 'Consultando profesionales compatibles…';
            const parametros = new URLSearchParams({ id_paciente: datos.paciente, contexto: datos.contexto });
            if (datos.tipo) parametros.set('tipo', datos.tipo);
            if (datos.domicilio) parametros.set('domicilio', '1');
            if (datos.promocion) parametros.set('id_promocion', datos.promocion);
            for (const id of servicios) parametros.append('servicios[]', id);
            fetch(`${select.dataset.profesionalesUrl}?${parametros}`, {
                headers: { Accept: 'application/json' }, signal: consulta.signal,
            }).then(async respuesta => {
                const resultado = await respuesta.json();
                if (actual !== version) return;
                if (!respuesta.ok) throw new Error('No se pudo consultar el personal compatible.');
                mostrarOpciones(resultado.profesionales, select.dataset.profesionalesPlaceholder || 'Selecciona un profesional');
                select.disabled = !resultado.profesionales.length;
                estado.textContent = resultado.mensaje || `${resultado.profesionales.length} profesionales compatibles.`;
                seleccion = select.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }).catch(error => {
                if (actual !== version || error.name === 'AbortError') return;
                mostrarOpciones([], 'No se pudo cargar la lista');
                estado.textContent = 'No se pudo consultar el personal. Cambia la selección o vuelve a intentarlo.';
            });
        }));
        cleanup(() => {
            version++;
            consulta?.abort();
            estado.remove();
        });
    });
}
