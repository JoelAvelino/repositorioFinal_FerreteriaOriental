import { afterEach, describe, expect, it, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const app = readFileSync(new URL('../../assets/js/app.js', import.meta.url), 'utf8');
let dom;

afterEach(() => {
    dom?.window.close();
});

describe('confirmaciones de formularios de usuarios y permisos', () => {
    const formularios = [
        ['cambio de rol', '¿Cambiar el rol de esta cuenta?'],
        ['desactivación', '¿Desactivar esta cuenta?'],
        ['activación', '¿Activar esta cuenta?'],
        ['guardar excepción', '¿Guardar esta excepción individual de permisos?'],
        ['retirar excepción', '¿Eliminar la excepción y restaurar la herencia del rol?'],
    ];

    it.each(formularios)('%s: cancelar impide el envío', (_nombre, mensaje) => {
        dom = new JSDOM('<form><button data-submit-button>Guardar</button></form>', { runScripts: 'outside-only' });
        const { document, Event } = dom.window;
        const form = document.querySelector('form');
        form.dataset.confirmAction = mensaje;
        dom.window.confirm = vi.fn(() => false);
        dom.window.eval(app);

        const event = new Event('submit', { bubbles: true, cancelable: true });
        form.dispatchEvent(event);

        expect(dom.window.confirm).toHaveBeenCalledExactlyOnceWith(mensaje);
        expect(event.defaultPrevented).toBe(true);
        expect(form.querySelector('button').disabled).toBe(false);
    });

    it.each(formularios)('%s: confirmar permite el envío', (_nombre, mensaje) => {
        dom = new JSDOM('<form><button data-submit-button>Guardar</button></form>', { runScripts: 'outside-only' });
        const { document, Event } = dom.window;
        const form = document.querySelector('form');
        form.dataset.confirmAction = mensaje;
        dom.window.confirm = vi.fn(() => true);
        dom.window.eval(app);

        const event = new Event('submit', { bubbles: true, cancelable: true });
        form.dispatchEvent(event);

        expect(dom.window.confirm).toHaveBeenCalledExactlyOnceWith(mensaje);
        expect(event.defaultPrevented).toBe(false);
        expect(form.querySelector('button').disabled).toBe(true);
        expect(form.getAttribute('aria-busy')).toBe('true');
    });

    it('respeta una cancelación previa sin mostrar confirmación', () => {
        dom = new JSDOM('<form data-confirm-action="Confirmar"></form>', { runScripts: 'outside-only' });
        const { document, Event } = dom.window;
        const form = document.querySelector('form');
        form.addEventListener('submit', (event) => event.preventDefault());
        dom.window.confirm = vi.fn();
        dom.window.eval(app);

        const event = new Event('submit', { bubbles: true, cancelable: true });
        form.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(dom.window.confirm).not.toHaveBeenCalled();
    });
});
