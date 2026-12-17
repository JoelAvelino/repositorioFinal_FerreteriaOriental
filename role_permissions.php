<?php

$escape = static fn ($value): string => htmlspecialchars(
    is_scalar($value) ? (string) $value : '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$actionLabels = [
    'consultar' => 'Consultar',
    'agregar' => 'Agregar',
    'modificar' => 'Modificar',
    'eliminar' => 'Eliminar',
];
$roleLabels = [
    'administrador' => 'Administrador',
    'ventas' => 'Ventas',
    'almacen' => 'Almacén',
];
$permissionTarget = $selectedPermissionUser['usuario'] ?? null;
$permissionTargetIsRoot = $permissionTarget !== null
    && (int) $permissionTarget['es_administrador_raiz'] === 1;
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roles y permisos | Ferretería Oriental</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<header>
    <h1>Ferretería Oriental</h1>
    <p>Consulta de roles y administración de excepciones individuales</p>
    <?php require __DIR__ . '/session_controls.php'; ?>
</header>
<main>
    <nav aria-label="Módulos">
        <?php foreach ($modules as $key => $item): ?>
            <a href="?modulo=<?= $escape($key) ?>"<?= $key === 'roles_permisos' ? ' aria-current="page"' : '' ?>><?= $escape($item['title']) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($message !== null): ?>
        <div class="alert <?= $escape($messageType) ?>" role="status"><?= $escape($message) ?></div>
    <?php endif; ?>
    <?php if (isset($permissionAdminErrors['_form'])): ?>
        <div class="alert error" role="alert"><?= $escape($permissionAdminErrors['_form']) ?></div>
    <?php endif; ?>

    <section class="product-catalog" aria-labelledby="role-matrix-title">
        <h2 id="role-matrix-title">Matriz heredada por rol</h2>
        <p>La matriz es de solo consulta. No se permiten roles personalizados ni cambios globales desde esta pantalla.</p>
        <p>La lectura del módulo está permitida cuando cualquiera de las cuatro acciones está permitida, aunque Consultar esté denegado.</p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Módulo</th>
                    <th>Rol</th>
                    <?php foreach ($rolePermissionMatrix['acciones'] as $action): ?>
                        <th><?= $escape($actionLabels[$action] ?? $action) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rolePermissionMatrix['modulos'] as $moduleRow): ?>
                    <?php foreach ($rolePermissionMatrix['roles'] as $role): ?>
                        <tr>
                            <th scope="row"><?= $escape($moduleRow['nombre']) ?></th>
                            <td><?= $escape($role['nombre']) ?></td>
                            <?php foreach ($rolePermissionMatrix['acciones'] as $action): ?>
                                <?php $granted = $rolePermissionMatrix['permisos'][$role['codigo']][$moduleRow['codigo']][$action] ?? false; ?>
                                <td><?= $granted ? 'Sí' : '—' ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="product-catalog" aria-labelledby="exception-user-search-title">
        <h2 id="exception-user-search-title">Buscar usuario para administrar excepciones</h2>
        <form class="filters" method="get" action="index.php">
            <input type="hidden" name="modulo" value="roles_permisos">
            <div>
                <label for="buscar-usuario-permiso">Nombre o usuario</label>
                <input id="buscar-usuario-permiso" name="buscar" type="search" maxlength="150" value="<?= $escape($permissionUserSearch) ?>">
            </div>
            <div class="filter-actions">
                <button type="submit">Buscar</button>
                <a href="?modulo=roles_permisos">Limpiar</a>
            </div>
        </form>

        <?php if (!$filteredPermissionUsers): ?>
            <p class="empty">No se encontraron usuarios.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Nombre</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Cuenta especial</th>
                        <th>Permisos</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($filteredPermissionUsers as $user): ?>
                        <tr>
                            <td><?= $escape($user['nombre_usuario']) ?></td>
                            <td><?= $escape($user['nombre']) ?></td>
                            <td><?= $escape($roleLabels[$user['rol']] ?? $user['rol']) ?></td>
                            <td><?= (int) $user['activo'] === 1 ? 'Activa' : 'Inactiva' ?></td>
                            <td><?= (int) $user['es_administrador_raiz'] === 1 ? '<strong>Administrador Raíz</strong>' : '—' ?></td>
                            <td><a href="?modulo=roles_permisos&amp;usuario_id=<?= $escape($user['id']) ?>&amp;buscar=<?= rawurlencode($permissionUserSearch) ?>">Consultar</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($permissionTarget !== null): ?>
        <section class="product-catalog" aria-labelledby="permission-details-title">
            <h2 id="permission-details-title">
                Permisos de <?= $escape($permissionTarget['nombre_usuario']) ?>
                (<?= $escape($roleLabels[$permissionTarget['rol']] ?? $permissionTarget['rol']) ?>)
            </h2>
            <?php if ($permissionTargetIsRoot): ?>
                <div class="alert success" role="status">
                    Administrador Raíz: conserva acceso completo permanente; no se pueden administrar excepciones para esta cuenta.
                </div>
            <?php elseif ((int) $permissionTarget['activo'] !== 1): ?>
                <div class="alert error" role="status">
                    La cuenta está inactiva; sus permisos efectivos están denegados hasta que se active.
                </div>
            <?php endif; ?>

            <?php if ($canModifyPermissions && !$permissionTargetIsRoot): ?>
                <h3>Crear o cambiar una excepción</h3>
                <p>La excepción individual prevalece sobre el permiso heredado. Eliminarla restaura la herencia del rol. Cualquier acción permitida habilita la lectura del módulo, incluso si Consultar está denegado.</p>
                <form method="post" action="?modulo=roles_permisos&amp;usuario_id=<?= $escape($permissionTarget['id']) ?>" data-confirm-action="¿Guardar esta excepción individual de permisos?">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="_accion" value="guardar_excepcion">
                    <input type="hidden" name="usuario_id" value="<?= $escape($permissionTarget['id']) ?>">
                    <input type="hidden" name="buscar" value="<?= $escape($permissionUserSearch) ?>">
                    <label for="excepcion-modulo">Módulo</label>
                    <select id="excepcion-modulo" name="modulo" required>
                        <option value="">Selecciona un módulo</option>
                        <?php foreach ($moduleOptions as $moduleOption): ?>
                            <option value="<?= $escape($moduleOption['codigo']) ?>"><?= $escape($moduleOption['nombre']) ?><?= (int) $moduleOption['activo'] === 1 ? '' : ' (inactivo)' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <fieldset>
                        <legend>Acciones</legend>
                        <?php foreach ($rolePermissionMatrix['acciones'] as $action): ?>
                            <label>
                                <input type="checkbox" name="acciones[]" value="<?= $escape($action) ?>">
                                <?= $escape($actionLabels[$action] ?? $action) ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label for="excepcion-efecto">Efecto</label>
                    <select id="excepcion-efecto" name="efecto" required>
                        <option value="permitir">Permitir</option>
                        <option value="denegar">Denegar</option>
                    </select>
                    <button type="submit">Guardar excepción</button>
                </form>
            <?php endif; ?>

            <h3>Permisos heredados y efectivos</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Módulo</th>
                        <th>Acción</th>
                        <th>Heredado del rol</th>
                        <th>Excepción individual</th>
                        <th>Acción efectiva</th>
                        <?php if ($canModifyPermissions && !$permissionTargetIsRoot): ?><th>Restaurar herencia</th><?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($selectedPermissionUser['filas'] as $row): ?>
                        <?php $exceptionEffect = $row['excepcion']; ?>
                        <tr>
                            <td><?= $escape($row['modulo_nombre']) ?><?= $row['modulo_activo'] ? '' : ' (inactivo)' ?></td>
                            <td><?= $escape($actionLabels[$row['accion']] ?? $row['accion']) ?></td>
                            <td><?= $row['heredado'] ? 'Sí' : 'No' ?></td>
                            <td><?= $exceptionEffect === null ? '—' : ($exceptionEffect === 'permitir' ? 'Permitir' : 'Denegar') ?></td>
                            <td><?= $row['efectivo'] ? 'Permitir' : 'Denegar' ?></td>
                            <?php if ($canModifyPermissions && !$permissionTargetIsRoot): ?>
                                <td>
                                    <?php if ($exceptionEffect !== null): ?>
                                        <form method="post" action="?modulo=roles_permisos&amp;usuario_id=<?= $escape($permissionTarget['id']) ?>" data-confirm-action="¿Eliminar la excepción y restaurar la herencia del rol?">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="_accion" value="eliminar_excepcion">
                                            <input type="hidden" name="usuario_id" value="<?= $escape($permissionTarget['id']) ?>">
                                            <input type="hidden" name="modulo" value="<?= $escape($row['modulo']) ?>">
                                            <input type="hidden" name="accion" value="<?= $escape($row['accion']) ?>">
                                            <input type="hidden" name="buscar" value="<?= $escape($permissionUserSearch) ?>">
                                            <button type="submit">Restaurar</button>
                                        </form>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
