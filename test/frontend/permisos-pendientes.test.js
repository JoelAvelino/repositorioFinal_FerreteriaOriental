import { afterEach, describe, expect, it, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const script = readFileSync(new URL('../../assets/js/permissions.js', import.meta.url), 'utf8');
const actions = ['consultar', 'agregar', 'modificar', 'eliminar'];
let dom;

function preparar() {
    const rows = actions.map((action) => `
        <tr data-permission-action="${action}">
            <td>
                <input type="checkbox" name="permiso_marcado" value="permitir"
                    form="guardar-productos-${action}" data-permission-checkbox>
            </td>
            <td data-permission-origin></td>
            <td>
                <form id="guardar-productos-${action}" data-permission-save>
                    <input type="hidden" name="csrf_token" value="csrf-ficticio">
                    <input type="hidden" name="_accion" value="guardar_excepcion">
                    <input type="hidden" name="usuario_id" value="42">
                    <input type="hidden" name="modulo" value="productos" data-permission-module-value>
                    <input type="hidden" name="acciones[]" value="${action}">
                    <input type="hidden" name="estado_desde_casilla" value="1">
                    <button type="submit">Guardar</button>
                </form>
                <form id="restaurar-productos-${action}" data-permission-restore>
                    <input type="hidden" name="csrf_token" value="csrf-ficticio">
                    <input type="hidden" name="_accion" value="eliminar_excepcion">
                    <input type="hidden" name="usuario_id" value="42">
                    <input type="hidden" name="modulo" value="productos" data-permission-module-value>
                    <input type="hidden" name="accion" value="${action}">
                    <button type="submit">Restaurar</button>
                </form>
            </td>
        </tr>`).join('');
    const permissions = Object.fromEntries(actions.map((action) => [
        action,
        {
            heredado: action === 'eliminar',
            excepcion: action === 'consultar' ? 'denegar' : null,
            efectivo: action === 'agregar' || action === 'eliminar',
        },
    ]));
    const clientPermissions = Object.fromEntries(actions.map((action) => [
        action,
        {
            heredado: action === 'consultar',
            excepcion: action === 'consultar' ? 'denegar' : null,
            efectivo: action === 'consultar',
        },
    ]));

    dom = new JSDOM(`
        <form data-permission-user-form>
            <input type="hidden" data-selected-module>
            <select id="permission-user">
                <option value="42" selected>Usuario ficticio</option>
            </select>
        </form>
        <form data-permission-module-form>
            <select id="permission-module">
                <option value="productos" selected>Productos</option>
                <option value="clientes">Clientes</option>
            </select>
        </form>
        <table data-permission-table><tbody>${rows}</tbody></table>`,
    { runScripts: 'outside-only' });

    const table = dom.window.document.querySelector('[data-permission-table]');
    table.dataset.permissionRows = JSON.stringify({
        productos: permissions,
        clientes: clientPermissions,
    });
    dom.window.confirm = vi.fn(() => true);
    dom.window.eval(script);

    return dom.window.document;
}

function dispatchChange(element) {
    element.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
}

function dispatchSubmit(form) {
    const event = new dom.window.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(event);
    return event;
}

afterEach(() => dom?.window.close());

describe('cambios pendientes de permisos', () => {
    it('cambia de módulo cuando se acepta descartar cambios pendientes', () => {
        // Arrange
        const document = preparar();
        const checkbox = document.querySelector(
            '[data-permission-action="consultar"] [data-permission-checkbox]'
        );
        checkbox.checked = true;
        dispatchChange(checkbox);
        const moduleSelect = document.querySelector('#permission-module');

        // Act
        moduleSelect.value = 'clientes';
        dispatchChange(moduleSelect);

        // Assert
        expect(dom.window.confirm).toHaveBeenCalledOnce();
        expect(moduleSelect.value).toBe('clientes');
        expect(document.querySelector('[data-selected-module]').value).toBe('clientes');
        expect(checkbox.checked).toBe(true);
        expect(checkbox.closest('[data-permission-action]').dataset.permissionDirty).toBe('false');
    });

    it('limpia el estado pendiente cuando todas las casillas vuelven a su valor inicial', () => {
        // Arrange
        const document = preparar();
        const checkbox = document.querySelector(
            '[data-permission-action="consultar"] [data-permission-checkbox]'
        );
        const moduleSelect = document.querySelector('#permission-module');

        // Act
        checkbox.checked = true;
        dispatchChange(checkbox);
        checkbox.checked = false;
        dispatchChange(checkbox);
        moduleSelect.value = 'clientes';
        dispatchChange(moduleSelect);

        // Assert
        expect(checkbox.closest('[data-permission-action]').dataset.permissionDirty).toBe('false');
        expect(dom.window.confirm).not.toHaveBeenCalled();
        expect(moduleSelect.value).toBe('clientes');
    });

    it('permite guardar una acción al aceptar descartar cambios de otras acciones', () => {
        // Arrange
        const document = preparar();
        const consultar = document.querySelector(
            '[data-permission-action="consultar"] [data-permission-checkbox]'
        );
        const agregar = document.querySelector(
            '[data-permission-action="agregar"] [data-permission-checkbox]'
        );
        consultar.checked = true;
        dispatchChange(consultar);
        agregar.checked = false;
        dispatchChange(agregar);
        const form = document.querySelector('#guardar-productos-consultar');

        // Act
        const event = dispatchSubmit(form);
        const formData = new dom.window.FormData(form);

        // Assert
        expect(dom.window.confirm).toHaveBeenCalledOnce();
        expect(event.defaultPrevented).toBe(false);
        expect(formData.get('usuario_id')).toBe('42');
        expect(formData.get('modulo')).toBe('productos');
        expect(formData.getAll('acciones[]')).toEqual(['consultar']);
        expect(formData.get('permiso_marcado')).toBe('permitir');
    });

    it('permite enviar una acción sin confirmar cuando no hay otras acciones pendientes', () => {
        // Arrange
        const document = preparar();
        const form = document.querySelector('#guardar-productos-consultar');

        // Act
        const event = dispatchSubmit(form);

        // Assert
        expect(dom.window.confirm).not.toHaveBeenCalled();
        expect(event.defaultPrevented).toBe(false);
    });

    it('envía la restauración de excepción con el usuario, módulo y acción correspondientes', () => {
        // Arrange
        const document = preparar();
        const moduleSelect = document.querySelector('#permission-module');
        moduleSelect.value = 'clientes';
        dispatchChange(moduleSelect);
        const form = document.querySelector('#restaurar-productos-consultar');

        // Act
        const event = dispatchSubmit(form);
        const formData = new dom.window.FormData(form);

        // Assert
        expect(event.defaultPrevented).toBe(false);
        expect(formData.get('_accion')).toBe('eliminar_excepcion');
        expect(formData.get('usuario_id')).toBe('42');
        expect(formData.get('modulo')).toBe('clientes');
        expect(formData.get('accion')).toBe('consultar');
        expect(dom.window.confirm).not.toHaveBeenCalled();
    });
});
