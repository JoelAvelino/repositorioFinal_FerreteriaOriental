import { afterEach, describe, expect, it, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const script = readFileSync(new URL('../../assets/js/permissions.js', import.meta.url), 'utf8');
const acciones = ['consultar', 'agregar', 'modificar', 'eliminar'];
let dom;

function preparar(activo = '1', omitirConsultarClientes = false) {
    const datos = {
        productos: {
            consultar: { heredado: true, excepcion: 'denegar', efectivo: false },
            agregar: { heredado: false, excepcion: 'permitir', efectivo: true },
            modificar: { heredado: false, excepcion: null, efectivo: false },
            eliminar: { heredado: true, excepcion: null, efectivo: true },
        },
        clientes: Object.fromEntries(acciones.map((accion) => [
            accion, { heredado: false, excepcion: null, efectivo: false },
        ])),
    };
    if (omitirConsultarClientes) {
        delete datos.clientes.consultar;
    }
    const filas = acciones.map((accion) => `
        <tr data-permission-action="${accion}">
            <td><input type="checkbox" name="permiso_marcado" value="permitir"
                form="guardar-${accion}" data-permission-checkbox></td>
            <td data-permission-origin></td>
            <td>
                <form id="guardar-${accion}" data-permission-save>
                    <input name="modulo" data-permission-module-value>
                    <input name="acciones[]" value="${accion}"><button>Guardar</button>
                </form>
                <form data-permission-restore>
                    <input name="modulo" data-permission-module-value>
                    <input name="accion" value="${accion}"><button>Restaurar</button>
                </form>
            </td>
        </tr>`).join('');
    dom = new JSDOM(`
        <form data-permission-user-form>
            <input data-selected-module>
            <select id="permission-user"><option value="1">Uno</option><option value="2">Dos</option></select>
        </form>
        <form data-permission-module-form><select id="permission-module">
            <option value="productos">Productos</option><option value="clientes">Clientes</option>
        </select></form>
        <div data-permission-table data-permission-active="${activo}"><table><tbody>${filas}</tbody></table></div>`,
    { runScripts: 'outside-only' });
    const { document } = dom.window;
    document.querySelector('[data-permission-table]').dataset.permissionRows = JSON.stringify(datos);
    dom.window.confirm = vi.fn(() => true);
    dom.window.eval(script);
    return document;
}

afterEach(() => dom?.window.close());

describe('administración visual de permisos', () => {
    it('muestra el permiso efectivo, la herencia y las excepciones sin guardar valores heredados', () => {
        const document = preparar();
        const consultar = document.querySelector('[data-permission-action="consultar"]');
        const agregar = document.querySelector('[data-permission-action="agregar"]');
        const eliminar = document.querySelector('[data-permission-action="eliminar"]');
        expect(consultar.querySelector('input[type=checkbox]').checked).toBe(false);
        expect(consultar.querySelector('[data-permission-origin]').textContent).toContain('excepción: denegar');
        expect(agregar.querySelector('input[type=checkbox]').checked).toBe(true);
        expect(agregar.querySelector('[data-permission-restore]').hidden).toBe(false);
        expect(eliminar.querySelector('[data-permission-origin]').textContent).toContain('Heredado: permitir');
        expect(eliminar.querySelector('[data-permission-restore]').hidden).toBe(true);
        expect([...document.querySelectorAll('[data-permission-action]')].every((row) => row.dataset.permissionDirty === 'false')).toBe(true);
    });

    it('actualiza las cuatro acciones y los formularios al cambiar de módulo', () => {
        const document = preparar();
        const selector = document.querySelector('#permission-module');
        selector.value = 'clientes';
        selector.dispatchEvent(new dom.window.Event('change'));
        expect([...document.querySelectorAll('[data-permission-checkbox]')].every((checkbox) => !checkbox.checked)).toBe(true);
        expect([...document.querySelectorAll('[data-permission-module-value]')].every((field) => field.value === 'clientes')).toBe(true);
        expect(document.querySelector('[data-selected-module]').value).toBe('clientes');
        expect([...document.querySelectorAll('[data-permission-restore]')].every((form) => form.hidden)).toBe(true);
    });

    it('envía solo la acción modificada y distingue permitir de denegar', () => {
        const document = preparar();
        const fila = document.querySelector('[data-permission-action="consultar"]');
        const checkbox = fila.querySelector('[data-permission-checkbox]');
        checkbox.checked = true;
        checkbox.dispatchEvent(new dom.window.Event('change'));
        const form = fila.querySelector('[data-permission-save]');
        expect(form.querySelector('button').disabled).toBe(false);
        expect(new dom.window.FormData(form).getAll('acciones[]')).toEqual(['consultar']);
        expect(new dom.window.FormData(form).get('permiso_marcado')).toBe('permitir');
        checkbox.checked = false;
        checkbox.dispatchEvent(new dom.window.Event('change'));
        expect(form.querySelector('button').disabled).toBe(false);
        expect(new dom.window.FormData(form).has('permiso_marcado')).toBe(false);
    });

    it('confirma antes de descartar cambios y actualiza el usuario mediante el formulario', () => {
        const document = preparar();
        const checkbox = document.querySelector('[data-permission-action="consultar"] input[type=checkbox]');
        checkbox.checked = true;
        checkbox.dispatchEvent(new dom.window.Event('change'));
        const form = document.querySelector('[data-permission-user-form]');
        form.requestSubmit = vi.fn();
        const selector = document.querySelector('#permission-user');
        dom.window.confirm.mockReturnValueOnce(false);
        selector.value = '2';
        selector.dispatchEvent(new dom.window.Event('change'));
        expect(selector.value).toBe('1');
        expect(form.requestSubmit).not.toHaveBeenCalled();
        selector.value = '2';
        selector.dispatchEvent(new dom.window.Event('change'));
        expect(form.requestSubmit).toHaveBeenCalledOnce();
    });

    it('permite fijar una denegación explícita que coincide con el estado actual', () => {
        const document = preparar('0');
        const fila = document.querySelector('[data-permission-action="consultar"]');
        expect(fila.querySelector('[data-permission-save] button').disabled).toBe(false);
        expect(new dom.window.FormData(fila.querySelector('[data-permission-save]')).has('permiso_marcado')).toBe(false);
    });

    it('advierte antes de perder cambios de otras acciones al guardar', () => {
        const document = preparar();
        for (const accion of ['consultar', 'agregar']) {
            const checkbox = document.querySelector(`[data-permission-action="${accion}"] input[type=checkbox]`);
            checkbox.checked = !checkbox.checked;
            checkbox.dispatchEvent(new dom.window.Event('change'));
        }
        dom.window.confirm.mockReturnValueOnce(false);
        const event = new dom.window.Event('submit', { bubbles: true, cancelable: true });
        document.querySelector('[data-permission-action="consultar"] [data-permission-save]').dispatchEvent(event);
        expect(event.defaultPrevented).toBe(true);
    });

    it('mantiene el módulo y los cambios si se cancela el descarte', () => {
        const document = preparar();
        const checkbox = document.querySelector('[data-permission-action="consultar"] [data-permission-checkbox]');
        checkbox.checked = true;
        checkbox.dispatchEvent(new dom.window.Event('change'));
        const selector = document.querySelector('#permission-module');
        dom.window.confirm.mockReturnValueOnce(false);

        selector.value = 'clientes';
        selector.dispatchEvent(new dom.window.Event('change'));

        expect(selector.value).toBe('productos');
        expect(checkbox.checked).toBe(true);
        expect(document.querySelector('[data-selected-module]').value).toBe('productos');
        expect(document.querySelector('[data-permission-action="consultar"] [data-permission-module-value]').value).toBe('productos');
    });

    it('deshabilita una acción sin datos y la recupera al volver a un módulo válido', () => {
        const document = preparar('1', true);
        const selector = document.querySelector('#permission-module');
        const fila = document.querySelector('[data-permission-action="consultar"]');
        selector.value = 'clientes';
        selector.dispatchEvent(new dom.window.Event('change'));

        expect(fila.querySelector('[data-permission-checkbox]').disabled).toBe(true);
        expect(fila.querySelector('[data-permission-save] button').disabled).toBe(true);
        expect(fila.querySelector('[data-permission-restore]').hidden).toBe(true);
        expect(fila.querySelector('[data-permission-origin]').textContent).toBe('Sin información disponible');

        selector.value = 'productos';
        selector.dispatchEvent(new dom.window.Event('change'));
        expect(fila.querySelector('[data-permission-checkbox]').disabled).toBe(false);
        expect(fila.querySelector('[data-permission-save] button').disabled).toBe(false);
        expect(fila.querySelector('[data-permission-restore]').hidden).toBe(false);
    });
});
