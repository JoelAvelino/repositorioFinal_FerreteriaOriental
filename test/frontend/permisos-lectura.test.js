import { afterEach, describe, expect, test, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const script = readFileSync(new URL('../../assets/js/permissions.js', import.meta.url), 'utf8');
let dom;

function preparar() {
    const acciones = ['consultar', 'agregar', 'modificar', 'eliminar'];
    const filas = acciones.map((accion) => `
        <tr data-permission-action="${accion}">
            <td><input type="checkbox" data-permission-checkbox disabled></td>
            <td data-permission-origin></td>
        </tr>`).join('');
    const datos = {
        usuarios: {
            consultar: { heredado: true, excepcion: null, efectivo: true },
            agregar: { heredado: false, excepcion: null, efectivo: false },
            modificar: { heredado: true, excepcion: 'denegar', efectivo: false },
            eliminar: { heredado: false, excepcion: null, efectivo: false },
        },
        roles_permisos: {
            consultar: { heredado: false, excepcion: null, efectivo: false },
            agregar: { heredado: false, excepcion: null, efectivo: false },
            modificar: { heredado: false, excepcion: 'permitir', efectivo: true },
            eliminar: { heredado: false, excepcion: null, efectivo: false },
        },
    };
    dom = new JSDOM(`
        <form data-permission-user-form>
            <input data-selected-module>
            <select id="permission-user"><option value="1">Usuario ficticio</option></select>
        </form>
        <form data-permission-module-form><select id="permission-module">
            <option value="usuarios">Usuarios</option>
            <option value="roles_permisos">Permisos</option>
        </select></form>
        <div data-permission-table><table><tbody>${filas}</tbody></table></div>`,
    { runScripts: 'outside-only' });
    const { document } = dom.window;
    document.querySelector('[data-permission-table]').dataset.permissionRows = JSON.stringify(datos);
    dom.window.confirm = vi.fn();
    dom.window.eval(script);
    return document;
}

afterEach(() => dom?.window.close());

describe('permisos de solo lectura', () => {
    test('muestra los permisos efectivos sin habilitar casillas ni formularios de excepción', () => {
        const document = preparar();
        const consultar = document.querySelector('[data-permission-action="consultar"]');
        const modificar = document.querySelector('[data-permission-action="modificar"]');

        expect(consultar.querySelector('[data-permission-checkbox]').checked).toBe(true);
        expect(modificar.querySelector('[data-permission-checkbox]').checked).toBe(false);
        expect(modificar.querySelector('[data-permission-origin]').textContent).toBe('Heredado: permitir; excepción: denegar');
        expect([...document.querySelectorAll('[data-permission-checkbox]')].every((casilla) => casilla.disabled)).toBe(true);
        expect(document.querySelector('[data-permission-save], [data-permission-restore]')).toBeNull();
    });

    test('al cambiar de módulo actualiza los datos y conserva las casillas deshabilitadas', () => {
        const document = preparar();
        const selector = document.querySelector('#permission-module');
        selector.value = 'roles_permisos';

        selector.dispatchEvent(new dom.window.Event('change', { bubbles: true }));

        const consultar = document.querySelector('[data-permission-action="consultar"]');
        const modificar = document.querySelector('[data-permission-action="modificar"]');
        expect(consultar.querySelector('[data-permission-checkbox]').checked).toBe(false);
        expect(modificar.querySelector('[data-permission-checkbox]').checked).toBe(true);
        expect(modificar.querySelector('[data-permission-origin]').textContent).toBe('Heredado: denegar; excepción: permitir');
        expect([...document.querySelectorAll('[data-permission-checkbox]')].every((casilla) => casilla.disabled)).toBe(true);
        expect(document.querySelector('[data-selected-module]').value).toBe('roles_permisos');
        expect(dom.window.confirm).not.toHaveBeenCalled();
    });
});
