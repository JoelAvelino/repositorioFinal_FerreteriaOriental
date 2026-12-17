import { afterEach, describe, expect, test } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const script = readFileSync(new URL('../../assets/js/sales.js', import.meta.url), 'utf8');
let dom;

function preparar() {
    const fila = `
        <tr data-sale-line>
            <td>
                <select required data-sale-product>
                    <option value="">Selecciona un producto</option>
                    <option value="1" data-price="12.50">Producto ficticio 1</option>
                    <option value="2" data-price="1000.05">Producto ficticio 2</option>
                    <option value="3" data-price="-5.00" disabled>Precio inválido ficticio</option>
                </select>
                <p data-duplicate-error hidden>No repitas un producto en varias líneas.</p>
            </td>
            <td><input type="number" min="1" step="1" value="1" data-sale-quantity></td>
            <td><output data-line-subtotal>0.00</output></td>
            <td><button type="button" data-remove-sale-line>Quitar</button></td>
        </tr>`;
    dom = new JSDOM(`
        <form action="?modulo=ventas">
            <table><tbody data-sale-lines>${fila}</tbody></table>
            <template data-sale-line-template>${fila}</template>
            <button type="button" data-add-sale-line>Agregar producto</button>
            <output data-sale-total>0.00</output>
        </form>`, { runScripts: 'outside-only' });
    dom.window.eval(script);
    return dom.window.document;
}

function cambiar(elemento, valor, evento = 'change') {
    elemento.value = valor;
    elemento.dispatchEvent(new dom.window.Event(evento, { bubbles: true }));
}

afterEach(() => dom?.window.close());

describe('actualización de la vista previa de ventas', () => {
    test('recalcula subtotales y total al seleccionar productos y cambiar cantidades', () => {
        const document = preparar();
        const primera = document.querySelector('[data-sale-line]');
        cambiar(primera.querySelector('[data-sale-product]'), '1');
        cambiar(primera.querySelector('[data-sale-quantity]'), '3', 'input');
        document.querySelector('[data-add-sale-line]').click();
        const segunda = document.querySelectorAll('[data-sale-line]')[1];
        cambiar(segunda.querySelector('[data-sale-product]'), '2');
        cambiar(segunda.querySelector('[data-sale-quantity]'), '2', 'input');

        expect(primera.querySelector('[data-line-subtotal]').textContent).toBe('37.50');
        expect(segunda.querySelector('[data-line-subtotal]').textContent).toBe('2,000.10');
        expect(document.querySelector('[data-sale-total]').textContent).toBe('2,037.60');
    });

    test('marca ambas líneas duplicadas y elimina el error al cambiar un producto', () => {
        const document = preparar();
        document.querySelector('[data-add-sale-line]').click();
        const [primera, segunda] = document.querySelectorAll('[data-sale-line]');
        const producto1 = primera.querySelector('[data-sale-product]');
        const producto2 = segunda.querySelector('[data-sale-product]');
        cambiar(producto1, '1');
        cambiar(producto2, '1');

        for (const fila of [primera, segunda]) {
            expect(fila.querySelector('[data-sale-product]').validationMessage).toBe('No repitas un producto en varias líneas.');
            expect(fila.querySelector('[data-duplicate-error]').hidden).toBe(false);
        }

        cambiar(producto2, '2');
        for (const fila of [primera, segunda]) {
            expect(fila.querySelector('[data-sale-product]').validity.valid).toBe(true);
            expect(fila.querySelector('[data-duplicate-error]').hidden).toBe(true);
        }
    });

    test('no suma cantidades no positivas ni precios inválidos', () => {
        const document = preparar();
        const producto = document.querySelector('[data-sale-product]');
        const cantidad = document.querySelector('[data-sale-quantity]');
        cambiar(producto, '1');
        cambiar(cantidad, '0', 'input');
        expect(document.querySelector('[data-line-subtotal]').textContent).toBe('0.00');
        expect(document.querySelector('[data-sale-total]').textContent).toBe('0.00');

        cambiar(cantidad, '1', 'input');
        cambiar(producto, '3');
        expect(document.querySelector('[data-line-subtotal]').textContent).toBe('0.00');
        expect(document.querySelector('[data-sale-total]').textContent).toBe('0.00');
    });

    test('habilita quitar con dos líneas y recalcula al eliminar una', () => {
        const document = preparar();
        const primera = document.querySelector('[data-sale-line]');
        cambiar(primera.querySelector('[data-sale-product]'), '1');
        expect(primera.querySelector('[data-remove-sale-line]').disabled).toBe(true);

        document.querySelector('[data-add-sale-line]').click();
        const segunda = document.querySelectorAll('[data-sale-line]')[1];
        cambiar(segunda.querySelector('[data-sale-product]'), '2');
        expect(primera.querySelector('[data-remove-sale-line]').disabled).toBe(false);
        expect(segunda.querySelector('[data-remove-sale-line]').disabled).toBe(false);
        segunda.querySelector('[data-remove-sale-line]').click();

        expect(document.querySelectorAll('[data-sale-line]')).toHaveLength(1);
        expect(document.querySelector('[data-sale-total]').textContent).toBe('12.50');
        expect(primera.querySelector('[data-remove-sale-line]').disabled).toBe(true);
    });
});
