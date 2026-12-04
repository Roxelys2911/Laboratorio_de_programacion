<?php
/**
 * joins.php
 * Módulo 2: Consultas Relacionales JOIN en MySQL y PostgreSQL
 * 4 Pestañas limpias (INNER JOIN, LEFT JOIN, RIGHT JOIN, CROSS JOIN)
 * Botón discreto "Ver SQL" y selector de motor de base de datos.
 */
require_once __DIR__ . '/includes/auth.php';
check_auth();
require_once __DIR__ . '/config/Database.php';

// Selector de motor: 'mysql' (por defecto) o 'pgsql'
$motor = trim($_GET['motor'] ?? 'mysql');
if (!in_array($motor, ['mysql', 'pgsql'])) {
    $motor = 'mysql';
}

// 1. Sentencia INNER JOIN
$sql_inner = "
    SELECT 
        a.id_actividad,
        u.cedula,
        u.nombre AS docente_nombre,
        u.apellido AS docente_apellido,
        m.codigo_materia,
        m.nombre_materia,
        c.nombre_categoria,
        s.codigo_seccion,
        s.turno,
        d.nombre_dia,
        a.bloque_horario,
        a.tema_practica
    FROM actividades_laboratorio a
    INNER JOIN usuarios u ON a.id_usuario = u.id_usuario
    INNER JOIN materias m ON a.id_materia = m.id_materia
    INNER JOIN categorias c ON a.id_categoria = c.id_categoria
    INNER JOIN secciones s ON a.id_seccion = s.id_seccion
    INNER JOIN dias_semana d ON a.id_dia = d.id_dia
    ORDER BY a.id_actividad ASC
";

// 2. Sentencia LEFT JOIN (Muestra todas las materias, incluso las que no tienen actividades con NULLs)
$sql_left = "
    SELECT 
        m.id_materia,
        m.codigo_materia,
        m.nombre_materia,
        t.nombre_trayecto,
        a.id_actividad,
        a.tema_practica,
        a.bloque_horario,
        s.codigo_seccion,
        d.nombre_dia,
        u.nombre AS docente_nombre,
        u.apellido AS docente_apellido
    FROM materias m
    INNER JOIN trayectos t ON m.id_trayecto = t.id_trayecto
    LEFT JOIN actividades_laboratorio a ON m.id_materia = a.id_materia
    LEFT JOIN secciones s ON a.id_seccion = s.id_seccion
    LEFT JOIN dias_semana d ON a.id_dia = d.id_dia
    LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
    ORDER BY m.id_materia ASC, a.id_actividad ASC
";

// 3. Sentencia RIGHT JOIN (Muestra todas las secciones, incluso las que no tienen actividades con NULLs)
$sql_right = "
    SELECT 
        s.id_seccion,
        s.codigo_seccion,
        s.turno,
        a.id_actividad,
        a.tema_practica,
        a.bloque_horario,
        m.nombre_materia,
        d.nombre_dia,
        u.nombre AS docente_nombre,
        u.apellido AS docente_apellido
    FROM actividades_laboratorio a
    RIGHT JOIN secciones s ON a.id_seccion = s.id_seccion
    LEFT JOIN materias m ON a.id_materia = m.id_materia
    LEFT JOIN dias_semana d ON a.id_dia = d.id_dia
    LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
    ORDER BY s.id_seccion ASC, a.id_actividad ASC
";

// 4. Sentencia CROSS JOIN (Producto cartesiano días laborables x secciones)
$sql_cross = "
    SELECT 
        d.id_dia,
        d.nombre_dia,
        s.id_seccion,
        s.codigo_seccion,
        s.turno,
        CONCAT(d.nombre_dia, ' - Turno ', s.turno) AS matriz_operativa
    FROM dias_semana d
    CROSS JOIN secciones s
    WHERE d.id_dia <= 5
    ORDER BY d.id_dia ASC, s.codigo_seccion ASC
";

// Ejecución según el motor seleccionado (con manejo de errores)
$error_bd = null;
$datos_inner = $datos_left = $datos_right = $datos_cross = [];

try {
    $datos_inner = Database::queryAll($sql_inner, [], $motor);
    $datos_left  = Database::queryAll($sql_left, [], $motor);
    $datos_right = Database::queryAll($sql_right, [], $motor);
    $datos_cross = Database::queryAll($sql_cross, [], $motor);
} catch (Exception $e) {
    error_log("Error en joins.php ({$motor}): " . $e->getMessage());
    $nombre_motor = ($motor === 'pgsql') ? 'PostgreSQL' : 'MySQL';
    $error_bd = "No se pudieron ejecutar las consultas en {$nombre_motor}. Verifique que el servicio esté activo.";
}

$page_title = "Consultas JOIN | Laboratorio de Programación UBV Zulia";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4">
    <div class="container-fluid px-4">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <div>
                <h4 class="mb-0 fw-bold text-dark">
                    <i class="bi bi-diagram-3-fill me-2 text-primary"></i>Consultas JOIN
                </h4>
                <div class="text-muted small">Ejemplos prácticos de unión de tablas con datos reales</div>
            </div>

            <!-- Selector discreto de lectura -->
            <div class="mt-2 mt-md-0 d-flex align-items-center">
                <div class="btn-group btn-group-sm" role="group">
                    <a href="joins.php?motor=mysql" class="btn <?= ($motor === 'mysql') ? 'btn-primary' : 'btn-outline-secondary' ?>">
                        MySQL
                    </a>
                    <a href="joins.php?motor=pgsql" class="btn <?= ($motor === 'pgsql') ? 'btn-primary' : 'btn-outline-secondary' ?>">
                        PostgreSQL
                    </a>
                </div>
            </div>
        </div>

        <?php if ($error_bd): ?>
            <div class="alert alert-danger small" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error_bd) ?>
            </div>
        <?php endif; ?>

        <!-- 4 PESTAÑAS LIMPIAS (NAV-TABS) -->
        <ul class="nav nav-tabs mb-3" id="joinTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="inner-tab" data-bs-toggle="tab" data-bs-target="#tab-inner" type="button" role="tab" aria-selected="true">
                    <strong>INNER JOIN</strong>
                    <span class="badge bg-primary ms-1"><?= count($datos_inner) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="left-tab" data-bs-toggle="tab" data-bs-target="#tab-left" type="button" role="tab" aria-selected="false">
                    <strong>LEFT JOIN</strong>
                    <span class="badge bg-secondary ms-1"><?= count($datos_left) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="right-tab" data-bs-toggle="tab" data-bs-target="#tab-right" type="button" role="tab" aria-selected="false">
                    <strong>RIGHT JOIN</strong>
                    <span class="badge bg-secondary ms-1"><?= count($datos_right) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="cross-tab" data-bs-toggle="tab" data-bs-target="#tab-cross" type="button" role="tab" aria-selected="false">
                    <strong>CROSS JOIN</strong>
                    <span class="badge bg-secondary ms-1"><?= count($datos_cross) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="joinTabsContent">

            <!-- ========================================== -->
            <!-- 1. PESTAÑA: INNER JOIN                     -->
            <!-- ========================================== -->
            <div class="tab-pane fade show active" id="tab-inner" role="tabpanel" aria-labelledby="inner-tab">
                <div class="card bg-white mb-4">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small text-secondary">
                            Muestra solo las actividades que tienen profesor, materia y sección asignados
                        </span>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#sqlCollapseInner" aria-expanded="false">
                            <i class="bi bi-code-slash me-1"></i>Ver SQL
                        </button>
                    </div>

                    <div class="collapse" id="sqlCollapseInner">
                        <div class="card-body bg-light border-bottom p-3">
                            <h6 class="fw-bold small text-dark mb-1">Consulta SQL Ejecutada:</h6>
                            <pre class="bg-white p-3 border rounded small text-dark mb-0 font-monospace"><?= htmlspecialchars(trim($sql_inner)) ?></pre>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">ID</th>
                                    <th>Docente</th>
                                    <th>Cédula</th>
                                    <th>Materia</th>
                                    <th>Área</th>
                                    <th>Sección / Turno</th>
                                    <th>Día y Horario</th>
                                    <th>Tema de la Práctica</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($datos_inner as $r): ?>
                                    <tr>
                                        <td class="text-center fw-bold"><?= $r['id_actividad'] ?></td>
                                        <td><?= htmlspecialchars($r['docente_nombre'] . ' ' . $r['docente_apellido']) ?></td>
                                        <td><?= htmlspecialchars($r['cedula']) ?></td>
                                        <td><strong><?= htmlspecialchars($r['codigo_materia']) ?></strong> - <?= htmlspecialchars($r['nombre_materia']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($r['nombre_categoria']) ?></span></td>
                                        <td><?= htmlspecialchars($r['codigo_seccion']) ?> (<?= htmlspecialchars($r['turno']) ?>)</td>
                                        <td><?= htmlspecialchars($r['nombre_dia']) ?>, <?= htmlspecialchars($r['bloque_horario']) ?></td>
                                        <td><?= htmlspecialchars($r['tema_practica']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- 2. PESTAÑA: LEFT JOIN                      -->
            <!-- ========================================== -->
            <div class="tab-pane fade" id="tab-left" role="tabpanel" aria-labelledby="left-tab">
                <div class="card bg-white mb-4">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small text-secondary">
                            Muestra todas las materias de la carrera (incluso las que aún no tienen clases en el laboratorio)
                        </span>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#sqlCollapseLeft" aria-expanded="false">
                            <i class="bi bi-code-slash me-1"></i>Ver SQL
                        </button>
                    </div>

                    <div class="collapse" id="sqlCollapseLeft">
                        <div class="card-body bg-light border-bottom p-3">
                            <h6 class="fw-bold small text-dark mb-1">Consulta SQL Ejecutada:</h6>
                            <pre class="bg-white p-3 border rounded small text-dark mb-0 font-monospace"><?= htmlspecialchars(trim($sql_left)) ?></pre>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>Código</th>
                                    <th>Nombre de la Materia</th>
                                    <th>Trayecto</th>
                                    <th class="text-center">Estado</th>
                                    <th>Tema de Práctica</th>
                                    <th>Horario / Día</th>
                                    <th>Sección</th>
                                    <th>Docente</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($datos_left as $r): ?>
                                    <tr class="<?= is_null($r['id_actividad']) ? 'table-light' : '' ?>">
                                        <td class="text-center fw-semibold"><?= $r['id_materia'] ?></td>
                                        <td><strong><?= htmlspecialchars($r['codigo_materia']) ?></strong></td>
                                        <td><?= htmlspecialchars($r['nombre_materia']) ?></td>
                                        <td><?= htmlspecialchars($r['nombre_trayecto']) ?></td>
                                        <td class="text-center">
                                            <?php if (is_null($r['id_actividad'])): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border">Sin clase</span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border">Con clase</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['tema_practica'])): ?>
                                                <span class="text-muted fst-italic">Sin práctica registrada</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['tema_practica']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['nombre_dia'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['nombre_dia']) ?>, <?= htmlspecialchars($r['bloque_horario']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['codigo_seccion'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['codigo_seccion']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['docente_nombre'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['docente_nombre'] . ' ' . $r['docente_apellido']) ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- 3. PESTAÑA: RIGHT JOIN                     -->
            <!-- ========================================== -->
            <div class="tab-pane fade" id="tab-right" role="tabpanel" aria-labelledby="right-tab">
                <div class="card bg-white mb-4">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small text-secondary">
                            Muestra todas las secciones (incluso si no tienen actividades asignadas en el laboratorio)
                        </span>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#sqlCollapseRight" aria-expanded="false">
                            <i class="bi bi-code-slash me-1"></i>Ver SQL
                        </button>
                    </div>

                    <div class="collapse" id="sqlCollapseRight">
                        <div class="card-body bg-light border-bottom p-3">
                            <h6 class="fw-bold small text-dark mb-1">Consulta SQL Ejecutada:</h6>
                            <pre class="bg-white p-3 border rounded small text-dark mb-0 font-monospace"><?= htmlspecialchars(trim($sql_right)) ?></pre>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>Código de Sección</th>
                                    <th>Turno</th>
                                    <th class="text-center">Estado</th>
                                    <th>Tema de la Práctica</th>
                                    <th>Materia</th>
                                    <th>Día y Horario</th>
                                    <th>Docente</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($datos_right as $r): ?>
                                    <tr class="<?= is_null($r['id_actividad']) ? 'table-light' : '' ?>">
                                        <td class="text-center fw-semibold"><?= $r['id_seccion'] ?></td>
                                        <td><strong><?= htmlspecialchars($r['codigo_seccion']) ?></strong></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($r['turno']) ?></span></td>
                                        <td class="text-center">
                                            <?php if (is_null($r['id_actividad'])): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border">Sin clase</span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border">Con clase</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['tema_practica'])): ?>
                                                <span class="text-muted fst-italic">Sin clase registrada</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['tema_practica']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['nombre_materia'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['nombre_materia']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['nombre_dia'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['nombre_dia']) ?>, <?= htmlspecialchars($r['bloque_horario']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (is_null($r['docente_nombre'])): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($r['docente_nombre'] . ' ' . $r['docente_apellido']) ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- 4. PESTAÑA: CROSS JOIN                     -->
            <!-- ========================================== -->
            <div class="tab-pane fade" id="tab-cross" role="tabpanel" aria-labelledby="cross-tab">
                <div class="card bg-white mb-4">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small text-secondary">
                            Todas las combinaciones posibles de Días y Secciones para el laboratorio
                        </span>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#sqlCollapseCross" aria-expanded="false">
                            <i class="bi bi-code-slash me-1"></i>Ver SQL
                        </button>
                    </div>

                    <div class="collapse" id="sqlCollapseCross">
                        <div class="card-body bg-light border-bottom p-3">
                            <h6 class="fw-bold small text-dark mb-1">Consulta SQL Ejecutada:</h6>
                            <pre class="bg-white p-3 border rounded small text-dark mb-0 font-monospace"><?= htmlspecialchars(trim($sql_cross)) ?></pre>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">#</th>
                                    <th>Día de la Semana</th>
                                    <th>Código de Sección</th>
                                    <th>Turno</th>
                                    <th>Día y Turno Combinados</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($datos_cross as $i => $r): ?>
                                    <tr>
                                        <td class="text-center text-muted"><?= $i + 1 ?></td>
                                        <td><i class="bi bi-calendar-day me-1 text-primary"></i><strong><?= htmlspecialchars($r['nombre_dia']) ?></strong></td>
                                        <td><strong><?= htmlspecialchars($r['codigo_seccion']) ?></strong></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($r['turno']) ?></span></td>
                                        <td><span class="badge bg-primary-subtle text-primary border"><?= htmlspecialchars($r['matriz_operativa']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
