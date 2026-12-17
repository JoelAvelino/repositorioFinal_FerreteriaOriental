import { afterEach, describe, expect, test, vi } from 'vitest';
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';

const app = readFileSync(new URL('../../assets/js/app.js', import.meta.url), 'utf8');
let dom;

function preparar(tipo) {
    const obligatorio = tipo === 'required' ? 'required' : '';
    dom = new JSDOM(`
        <form data-contact-validation="${tipo}">
            <input id="correo" type="email" pattern="[^@\\s]+@gmail\\.com" ${obligatorio}>
            <p id="correo-format-error" hidden></p>
            <input id="telefono" type="tel" maxlength="10" pattern="[0-9]{10}" data-character-count ${obligatorio}>
            <p id="telefono-counter"></p>
            <p id="telefono-format-error" hidden></p>
            ${tipo === 'optional' ? '<p id="contact-method-error" hidden></p>' : ''}
            <button data-submit-button>Guardar</button>
        </form>`, { runScripts: 'outside-only' });
    dom.window.eval(app);
    return dom.window.document;
}

function enviar(document) {
    const event = new dom.window.Event('submit', { bubbles: true, cancelable: true });
    document.querySelector('form').dispatchEvent(event);
    return event;
}

afterEach(() => dom?.window.close());

describe('validación de contacto en formularios', () => {
    test('proveedores: exige correo y teléfono y cancela el envío vacío', () => {
        const document = preparar('required');
        const correo = document.querySelector('#correo');
        const telefono = document.querySelector('#telefono');
        const reportar = vi.spyOn(correo, 'reportValidity');

        const event = enviar(document);

        expect(event.defaultPrevented).toBe(true);
        expect(correo.validationMessage).toBe('El correo electrónico es obligatorio.');
        expect(telefono.validationMessage).toBe('El teléfono es obligatorio.');
        expect(document.querySelector('#correo-format-error').hidden).toBe(false);
        expect(document.querySelector('#telefono-format-error').hidden).toBe(false);
        expect(reportar).toHaveBeenCalledOnce();
        expect(document.querySelector('button').disabled).toBe(false);
    });

    test('proveedores: acepta contacto válido y permite el envío', () => {
        const document = preparar('required');
        document.querySelector('#correo').value = 'prueba.ficticia@gmail.com';
        document.querySelector('#telefono').value = '9511234567';

        const event = enviar(document);

        expect(event.defaultPrevented).toBe(false);
        expect(document.querySelector('#correo').validity.valid).toBe(true);
        expect(document.querySelector('#telefono').validity.valid).toBe(true);
        expect(document.querySelector('#correo-format-error').hidden).toBe(true);
        expect(document.querySelector('#telefono-format-error').hidden).toBe(true);
    });

    test.each([
        ['correo malformado', 'correo-invalido', 'Ingresa un correo electrónico válido.'],
        ['dominio distinto', 'prueba@example.com', 'El correo electrónico debe terminar en @gmail.com.'],
    ])('proveedores: rechaza %s', (_caso, valor, mensaje) => {
        const document = preparar('required');
        const correo = document.querySelector('#correo');
        correo.value = valor;
        document.querySelector('#telefono').value = '9511234567';

        const event = enviar(document);

        expect(event.defaultPrevented).toBe(true);
        expect(correo.validationMessage).toBe(mensaje);
        expect(document.querySelector('#correo-format-error').textContent).toBe(mensaje);
        expect(document.querySelector('#correo-format-error').hidden).toBe(false);
    });

    test('proveedores: rechaza teléfono corto y elimina el error al corregirlo', () => {
        const document = preparar('required');
        const telefono = document.querySelector('#telefono');
        document.querySelector('#correo').value = 'prueba.ficticia@gmail.com';
        telefono.value = '123456789';

        expect(enviar(document).defaultPrevented).toBe(true);
        expect(telefono.validationMessage).toBe('El teléfono debe contener exactamente 10 dígitos numéricos, sin espacios ni otros caracteres.');
        expect(document.querySelector('#telefono-format-error').hidden).toBe(false);

        telefono.value = '9511234567';
        telefono.dispatchEvent(new dom.window.Event('input', { bubbles: true }));
        expect(telefono.validity.valid).toBe(true);
        expect(document.querySelector('#telefono-format-error').hidden).toBe(true);
        expect(enviar(document).defaultPrevented).toBe(false);
    });

    test('clientes: exige al menos un medio de contacto', () => {
        const document = preparar('optional');
        const feedback = document.querySelector('#contact-method-error');

        expect(feedback.hidden).toBe(true);
        const event = enviar(document);

        expect(event.defaultPrevented).toBe(true);
        expect(feedback.hidden).toBe(false);
        expect(feedback.textContent).toBe('Debes proporcionar un correo electrónico o un número telefónico como mínimo');
        expect(document.querySelector('#correo').validity.valid).toBe(false);
        expect(document.querySelector('#telefono').validity.valid).toBe(false);
    });

    test.each([
        ['correo', 'prueba.ficticia@gmail.com'],
        ['telefono', '9511234567'],
    ])('clientes: acepta solo %s válido', (campo, valor) => {
        const document = preparar('optional');
        document.querySelector(`#${campo}`).value = valor;

        const event = enviar(document);

        expect(event.defaultPrevented).toBe(false);
        expect(document.querySelector('#correo').validity.valid).toBe(true);
        expect(document.querySelector('#telefono').validity.valid).toBe(true);
        expect(document.querySelector('#contact-method-error').hidden).toBe(true);
    });

    test('clientes: un correo inválido no se acepta aunque el teléfono sea válido', () => {
        const document = preparar('optional');
        document.querySelector('#correo').value = 'prueba@example.com';
        document.querySelector('#telefono').value = '9511234567';

        const event = enviar(document);

        expect(event.defaultPrevented).toBe(true);
        expect(document.querySelector('#correo-format-error').textContent).toBe('El correo electrónico debe terminar en @gmail.com.');
        expect(document.querySelector('#telefono').validity.valid).toBe(true);
        expect(document.querySelector('#contact-method-error').hidden).toBe(true);
    });
});
