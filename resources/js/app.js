import './bootstrap';

import Alpine from 'alpinejs';
import { configuracionBanios, propuestaSuscripcion } from './precio-suscripcion';
import { createIcons, icons } from 'lucide';
import QRCode from 'qrcode';
import horariosReserva from './horarios-reserva';
import { initNavigation } from './ui/navigation';
import centroNotificaciones from './ui/notificaciones';
import initModalManager from './ui/modalManager';
import reportesDinamicos from './reportes-dinamicos';
import registrarFiltroProfesionales from './ui/filtro-profesionales';
import registrarSelectorBuscable from './ui/selector-buscable';

window.Alpine = Alpine;

// Iconos lineales "lucide" — se renderizan sobre <i data-lucide="name"></i>
// (lucide v0.4+ usa createIcons en vez de lucide.createIcons)
window.renderIcons = () => {
    try {
        createIcons({ icons });
    } catch (e) {
        console.warn('lucide createIcons', e);
    }
};

function renderPageQr(root) {
    root.querySelectorAll('[data-qr-code][data-qr-value]').forEach((container) => {
        const canvas = document.createElement('canvas');
        QRCode.toCanvas(canvas, container.dataset.qrValue, {
            width: 144,
            margin: 1,
            errorCorrectionLevel: 'M',
            color: { dark: '#0f172a', light: '#ffffff' },
        }).then(() => {
            canvas.setAttribute('aria-hidden', 'true');
            canvas.className = 'size-full';
            container.replaceChildren(canvas);
        }).catch(() => {
            container.textContent = 'No se pudo generar el código QR. Usa la clave manual.';
            container.classList.add('text-center', 'text-[10px]', 'text-rose-600');
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    window.renderIcons();
    renderPageQr(document);
});
document.addEventListener('petdiatria:page-mounted', event => renderPageQr(event.detail.container));

document.addEventListener('alpine:init', () => {
    Alpine.data('propuestaSuscripcion', propuestaSuscripcion);
    Alpine.data('configuracionBanios', configuracionBanios);
    registrarFiltroProfesionales(Alpine);
    registrarSelectorBuscable(Alpine);
    Alpine.data('horariosReserva', horariosReserva);
    Alpine.data('centroNotificaciones', centroNotificaciones);
    Alpine.data('reportesDinamicos', reportesDinamicos);

    // Toast global: el store expone window.dispatch
    Alpine.store('toast', {
        items: [],
        show(message, type = 'success', title = null) {
            const id = Date.now() + Math.random();
            this.items.push({ id, type, title, message });
            setTimeout(() => {
                this.items = this.items.filter((t) => t.id !== id);
            }, 4200);
        },
        success(message, title = 'Listo') {
            this.show(message, 'success', title);
        },
        error(message, title = 'Ocurrió un problema') {
            this.show(message, 'error', title);
        },
        remove(id) {
            this.items = this.items.filter((t) => t.id !== id);
        },
    });

    // Fecha legible en español: "vie, 7 ago 2026"
    Alpine.magic('fechaHoy', () => () => {
        const dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
        const meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        const d = new Date();
        return `${dias[d.getDay()]}, ${d.getDate()} ${meses[d.getMonth()]} ${d.getFullYear()}`;
    });

    // Desenmascara errores de validación del backend (422)
    Alpine.magic('errores', () => (errors, field) => (errors?.[field] ?? []).join(' '));
});

Alpine.start();
initNavigation();
initModalManager();
