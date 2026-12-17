import { afterEach, describe, expect, it, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const script = readFileSync(new URL('../../assets/js/permissions.js', import.meta.url), 'utf8');
let dom;

function preparar() {
    dom = new JSDOM(`
        <form data-permission-user-form>
            <input data-selected-module value="productos">
            <label for="permission-user">Usuario</label>
            <select id="permission-user">
                <option value="">Selecciona un usuario</option>
                <option value="1" selected>Usuario uno</option>
                <option value="2">Usuario dos</option>
            </select>
        </form>`, { runScripts: 'outside-only' });
    const { document } = dom.window;
    const form = document.querySelector('[data-permission-user-form]');
    form.requestSubmit = vi.fn();
    dom.window.confirm = vi.fn(() => true);
    dom.window.eval(script);

    return { document, form };
}

afterEach(() => dom?.window.close());

describe('selector de usuario en la administración de permisos', () => {
    it('solicita el formulario al cambiar de usuario sin cambios pendientes', () => {
        // Arrange
        const { document, form } = preparar();
        const selector = document.querySelector('#permission-user');

        // Act
        selector.value = '2';
        selector.dispatchEvent(new dom.window.Event('change'));

        // Assert
        expect(selector.value).toBe('2');
        expect(form.requestSubmit).toHaveBeenCalledOnce();
        expect(dom.window.confirm).not.toHaveBeenCalled();
    });

    it('restaura la selección actual si se elige la opción vacía', () => {
        // Arrange
        const { document, form } = preparar();
        const selector = document.querySelector('#permission-user');

        // Act
        selector.value = '';
        selector.dispatchEvent(new dom.window.Event('change'));

        // Assert
        expect(selector.value).toBe('1');
        expect(form.requestSubmit).not.toHaveBeenCalled();
        expect(dom.window.confirm).not.toHaveBeenCalled();
    });
});
