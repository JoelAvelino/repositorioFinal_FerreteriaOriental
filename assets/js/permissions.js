'use strict';

const userForm = document.querySelector('[data-permission-user-form]');
const userSelect = userForm?.querySelector('#permission-user');
const moduleForm = document.querySelector('[data-permission-module-form]');
const moduleSelect = moduleForm?.querySelector('#permission-module');
const table = document.querySelector('[data-permission-table]');
const rows = table ? JSON.parse(table.dataset.permissionRows) : {};
const currentUser = userSelect?.value || '';
let currentModule = moduleSelect?.value || '';
let dirty = false;

const confirmDiscard = () => !dirty || window.confirm('Hay cambios sin guardar. ¿Deseas descartarlos?');

userSelect?.addEventListener('change', () => {
    if (!confirmDiscard()) {
        userSelect.value = currentUser;
        return;
    }
    if (userSelect.value) {
        userForm.requestSubmit();
    } else {
        userSelect.value = currentUser;
    }
});

const showModule = (moduleCode) => {
    table?.querySelectorAll('[data-permission-action]').forEach((row) => {
        const data = rows[moduleCode]?.[row.dataset.permissionAction];
        const checkbox = row.querySelector('[data-permission-checkbox]');
        const origin = row.querySelector('[data-permission-origin]');
        const save = row.querySelector('[data-permission-save]');
        const restore = row.querySelector('[data-permission-restore]');
        checkbox.checked = data?.efectivo === true;
        checkbox.dataset.initial = String(checkbox.checked);
        row.dataset.permissionDirty = 'false';
        checkbox.disabled = !save || !data;
        origin.textContent = data
            ? `Heredado: ${data.heredado ? 'permitir' : 'denegar'}; excepción: ${data.excepcion || 'ninguna'}`
            : 'Sin información disponible';
        row.querySelectorAll('[data-permission-module-value]').forEach((field) => {
            field.value = moduleCode;
        });
        if (save) {
            save.querySelector('button').disabled = !data;
        }
        if (restore) {
            restore.hidden = !data || data.excepcion === null;
        }
    });
    const selectedModule = userForm?.querySelector('[data-selected-module]');
    if (selectedModule) {
        selectedModule.value = moduleCode;
    }
    dirty = false;
};

table?.querySelectorAll('[data-permission-checkbox]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        const row = checkbox.closest('[data-permission-action]');
        row.dataset.permissionDirty = String(
            String(checkbox.checked) !== checkbox.dataset.initial
        );
        dirty = [...table.querySelectorAll('[data-permission-action]')]
            .some((item) => item.dataset.permissionDirty === 'true');
    });
});

table?.querySelectorAll('[data-permission-save], [data-permission-restore]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const otherChanges = [...table.querySelectorAll('[data-permission-action]')].some(
            (row) => row !== form.closest('[data-permission-action]') && row.dataset.permissionDirty === 'true'
        );
        if (otherChanges && !window.confirm('Hay otras acciones sin guardar. ¿Deseas descartarlas?')) {
            event.preventDefault();
        }
    });
});

moduleSelect?.addEventListener('change', () => {
    if (!confirmDiscard()) {
        moduleSelect.value = currentModule;
        return;
    }
    currentModule = moduleSelect.value;
    showModule(currentModule);
});

if (table) {
    showModule(currentModule);
}
