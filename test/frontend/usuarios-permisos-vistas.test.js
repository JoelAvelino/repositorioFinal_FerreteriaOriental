import { afterEach, describe, expect, it } from 'vitest';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { JSDOM } from 'jsdom';

const phpRenderer = `
$payload = json_decode(file_get_contents('php://stdin'), true, 512, JSON_THROW_ON_ERROR);
extract($payload['variables'], EXTR_SKIP);
ob_start();
require $payload['template'];
echo ob_get_clean();
`;
let dom;

function renderView(templateUrl, variables) {
    return execFileSync(process.env.PHP_CLI || 'php', ['-r', phpRenderer], {
        input: JSON.stringify({
            template: fileURLToPath(templateUrl),
            variables,
        }),
        encoding: 'utf8',
    });
}

function renderDocument(templateUrl, variables) {
    dom = new JSDOM(renderView(templateUrl, variables));
    return dom.window.document;
}

function usuarioFixture(overrides = {}) {
    const user = {
        id: 42,
        nombre_usuario: 'usuario-ficticio',
        nombre: 'Usuario Ficticio',
        rol: 'ventas',
        activo: 1,
        es_administrador_raiz: 0,
    };

    return {
        modules: {
            usuarios: { title: 'Usuarios' },
            roles_permisos: { title: 'Permisos' },
        },
        activeUserName: 'admin-ficticio',
        activeRoleLabel: 'Administrador',
        authCsrfToken: 'csrf-sesion-ficticio',
        message: null,
        messageType: '',
        adminErrors: [],
        userSearch: '',
        adminRoles: [
            { codigo: 'administrador', nombre: 'Administrador' },
            { codigo: 'ventas', nombre: 'Ventas' },
            { codigo: 'almacen', nombre: 'Almacén' },
        ],
        userRoleFilter: '',
        userActiveFilter: '',
        filteredUsers: [user],
        canInsertUsers: true,
        csrfToken: 'csrf-ficticio',
        selectedUser: user,
        currentUserId: 42,
        actorIsRoot: false,
        canModifyUsers: true,
        ...overrides,
    };
}

function permisoUsuario(esRaiz = false, activo = 1, id = 42) {
    return {
        id,
        nombre_usuario: esRaiz ? 'raiz-ficticio' : 'usuario-ficticio',
        nombre: esRaiz ? 'Raíz Ficticio' : 'Usuario Ficticio',
        rol: esRaiz ? 'administrador' : 'ventas',
        activo,
        es_administrador_raiz: esRaiz ? 1 : 0,
    };
}

function permisoFixture(overrides = {}) {
    const user = permisoUsuario();
    return {
        modules: {
            roles_permisos: { title: 'Permisos' },
            usuarios: { title: 'Usuarios' },
        },
        activeUserName: 'admin-ficticio',
        activeRoleLabel: 'Administrador',
        authCsrfToken: 'csrf-sesion-ficticio',
        message: null,
        messageType: '',
        permissionAdminErrors: [],
        selectedPermissionUser: {
            usuario: user,
            filas: [
                {
                    modulo: 'productos',
                    accion: 'consultar',
                    modulo_activo: true,
                    heredado: true,
                    excepcion: null,
                    efectivo: true,
                },
                {
                    modulo: 'productos',
                    accion: 'agregar',
                    modulo_activo: true,
                    heredado: false,
                    excepcion: 'denegar',
                    efectivo: false,
                },
                {
                    modulo: 'ventas',
                    accion: 'consultar',
                    modulo_activo: false,
                    heredado: true,
                    excepcion: null,
                    efectivo: true,
                },
            ],
        },
        filteredPermissionUsers: [user],
        moduleOptions: [
            { id: 1, codigo: 'productos', nombre: 'Productos', activo: 1 },
        ],
        selectedPermissionModule: 'productos',
        canModifyPermissions: true,
        csrfToken: 'csrf-ficticio',
        ...overrides,
    };
}

afterEach(() => dom?.window.close());

describe('renderizado PHP de la vista Usuarios', () => {
    it('renderiza las restricciones HTML requeridas para crear usuarios y contraseñas', () => {
        // Arrange
        const fixture = usuarioFixture({
            selectedUser: null,
            filteredUsers: [],
            canInsertUsers: true,
        });

        // Act
        const document = renderDocument(new URL('../../app/Views/users.php', import.meta.url), fixture);
        const username = document.querySelector('#nuevo-nombre-usuario');
        const initialPassword = document.querySelector('#nueva-contrasena');
        const passwordConfirmation = document.querySelector('#confirmar-contrasena');

        // Assert
        expect(username.required).toBe(true);
        expect(username.maxLength).toBe(80);
        expect(initialPassword.required).toBe(true);
        expect(initialPassword.minLength).toBe(12);
        expect(initialPassword.maxLength).toBe(72);
        expect(passwordConfirmation.required).toBe(true);
        expect(passwordConfirmation.minLength).toBe(12);
        expect(passwordConfirmation.maxLength).toBe(72);
    });

    it('omite los controles de administración cuando el objetivo es otro Administrador Raíz', () => {
        // Arrange
        const root = {
            ...usuarioFixture().selectedUser,
            id: 99,
            nombre_usuario: 'raiz-ficticio',
            es_administrador_raiz: 1,
        };
        const fixture = usuarioFixture({
            selectedUser: root,
            filteredUsers: [root],
            currentUserId: 1,
            actorIsRoot: true,
            canInsertUsers: false,
            canModifyUsers: true,
        });

        // Act
        const document = renderDocument(new URL('../../app/Views/users.php', import.meta.url), fixture);
        const selectedUserSection = document.querySelector('#selected-user-title').closest('section');

        // Assert
        expect(selectedUserSection.textContent).toContain('su rol, estado activo y privilegios están protegidos');
        expect(selectedUserSection.querySelector('form')).toBeNull();
    });

    it('requiere contraseña actual para editar la cuenta propia y conserva límites de contraseña', () => {
        // Arrange
        const fixture = usuarioFixture({
            currentUserId: 42,
            selectedUser: usuarioFixture().selectedUser,
            canInsertUsers: false,
            canModifyUsers: true,
        });

        // Act
        const document = renderDocument(new URL('../../app/Views/users.php', import.meta.url), fixture);
        const profilePassword = document.querySelector('#confirmar-perfil-contrasena');
        const currentPassword = document.querySelector('#contrasena-actual');
        const newPassword = document.querySelector('#cambiar-contrasena');
        const confirmNewPassword = document.querySelector('#confirmar-cambio-contrasena');

        // Assert
        expect(profilePassword.required).toBe(true);
        expect(currentPassword.required).toBe(true);
        expect(newPassword.required).toBe(true);
        expect(newPassword.minLength).toBe(12);
        expect(newPassword.maxLength).toBe(72);
        expect(confirmNewPassword.required).toBe(true);
        expect(confirmNewPassword.minLength).toBe(12);
        expect(confirmNewPassword.maxLength).toBe(72);
    });

    it('omite los formularios de administración cuando el usuario actual no tiene permiso de modificar', () => {
        // Arrange
        const fixture = usuarioFixture({
            canInsertUsers: false,
            canModifyUsers: false,
        });

        // Act
        const document = renderDocument(new URL('../../app/Views/users.php', import.meta.url), fixture);
        const selectedUserSection = document.querySelector('#selected-user-title').closest('section');

        // Assert
        expect(selectedUserSection.querySelector('form')).toBeNull();
    });
});

describe('renderizado PHP de la vista Permisos', () => {
    it('renderiza casillas de solo lectura y omite formularios de excepción sin permiso de modificar', () => {
        // Arrange
        const fixture = permisoFixture({ canModifyPermissions: false });

        // Act
        const document = renderDocument(
            new URL('../../app/Views/role_permissions.php', import.meta.url),
            fixture
        );
        const checkboxes = [...document.querySelectorAll('[data-permission-checkbox]')];

        // Assert
        expect(checkboxes.length).toBe(4);
        expect(checkboxes.every((checkbox) => checkbox.disabled)).toBe(true);
        expect(document.querySelector('[data-permission-save], [data-permission-restore]')).toBeNull();
        expect(document.querySelector('[data-permission-action="consultar"] [data-permission-checkbox]').checked).toBe(true);
        expect(document.querySelector('[data-permission-action="agregar"] [data-permission-origin]').textContent)
            .toContain('excepción: denegar');
    });

    it('restringe las excepciones para Administrador Raíz aunque se permita modificar', () => {
        // Arrange
        const root = permisoUsuario(true, 1, 99);
        const fixture = permisoFixture({
            selectedPermissionUser: {
                ...permisoFixture().selectedPermissionUser,
                usuario: root,
            },
            filteredPermissionUsers: [root],
            canModifyPermissions: true,
        });

        // Act
        const document = renderDocument(
            new URL('../../app/Views/role_permissions.php', import.meta.url),
            fixture
        );
        const checkboxes = [...document.querySelectorAll('[data-permission-checkbox]')];

        // Assert
        expect(document.body.textContent).toContain('no se pueden administrar excepciones para esta cuenta');
        expect(checkboxes.every((checkbox) => checkbox.disabled)).toBe(true);
        expect(document.querySelector('[data-permission-save], [data-permission-restore]')).toBeNull();
    });

    it('selecciona el usuario y conserva solo módulos activos al normalizar el módulo elegido', () => {
        // Arrange
        const fixture = permisoFixture({
            moduleOptions: [
                { id: 1, codigo: 'productos', nombre: 'Productos', activo: 1 },
                { id: 2, codigo: 'ventas', nombre: 'Ventas', activo: 0 },
            ],
            selectedPermissionModule: 'ventas',
        });

        // Act
        const document = renderDocument(
            new URL('../../app/Views/role_permissions.php', import.meta.url),
            fixture
        );
        const userSelect = document.querySelector('#permission-user');
        const moduleSelect = document.querySelector('#permission-module');
        const rows = JSON.parse(document.querySelector('[data-permission-table]').dataset.permissionRows);

        // Assert
        expect(userSelect.value).toBe('42');
        expect(moduleSelect.value).toBe('productos');
        expect([...moduleSelect.options].map((option) => option.value)).toEqual(['productos']);
        expect(document.querySelector('[data-selected-module]').value).toBe('productos');
        expect(rows.productos).toBeDefined();
        expect(rows.ventas).toBeUndefined();
    });

    it('muestra el estado vacío y deshabilita la selección de módulo sin usuario seleccionado', () => {
        // Arrange
        const fixture = permisoFixture({
            selectedPermissionUser: null,
            selectedPermissionModule: 'productos',
        });

        // Act
        const document = renderDocument(
            new URL('../../app/Views/role_permissions.php', import.meta.url),
            fixture
        );

        // Assert
        expect(document.body.textContent).toContain('Selecciona un usuario para consultar sus permisos.');
        expect(document.querySelector('#permission-module').disabled).toBe(true);
        expect(document.querySelector('[data-permission-table]')).toBeNull();
    });

    it('muestra el estado vacío sin tabla cuando no hay módulos activos', () => {
        // Arrange
        const fixture = permisoFixture({
            moduleOptions: [
                { id: 2, codigo: 'ventas', nombre: 'Ventas', activo: 0 },
            ],
            selectedPermissionModule: '',
        });

        // Act
        const document = renderDocument(
            new URL('../../app/Views/role_permissions.php', import.meta.url),
            fixture
        );

        // Assert
        expect(document.body.textContent).toContain('No hay módulos activos disponibles.');
        expect(document.querySelector('#permission-module').options).toHaveLength(0);
        expect(document.querySelector('[data-permission-table]')).toBeNull();
    });
});
