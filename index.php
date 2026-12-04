<?php
/**
 * index.php
 * Módulo 1: Control y Gestión de Actividades del Laboratorio de Programación
 * CRUD con permisos por rol, anti-choque de horarios, validaciones estrictas, CSRF y PRG.
 */
require_once __DIR__ . '/includes/auth.php';
check_auth();
require_once __DIR__ . '/config/Database.php';

$user         = current_user();
$es_admin     = es_admin();
$es_docente   = es_docente();
$puede_crear  = $es_admin || $es_docente;

// Bloques horarios válidos (se usan tanto al crear como al editar)
$bloques_horarios = [
    '08:00 - 10:00' => '08:00 - 10:00 (Mañana)',
    '10:00 - 12:00' => '10:00 - 12:00 (Mañana)',
    '12:00 - 14:00' => '12:00 - 14:00 (Mediodía)',
    '14:00 - 16:00' => '14:00 - 16:00 (Tarde)',
    '16:00 - 18:00' => '16:00 - 18:00 (Tarde)',
    '18:00 - 20:00' => '18:00 - 20:00 (Noche)',
];

// Manejo de acciones CRUD vía POST (con patrón PRG para evitar duplicados al recargar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $mensaje_post = '';
    $tipo_post = 'success';

    try {
        if (!validar_csrf()) {
            throw new Exception("Token de seguridad inválido. Recargue la página e intente nuevamente.");
        }

        if ($accion === 'crear_actividad') {
            if (!$puede_crear) {
                throw new Exception("No tiene permisos para registrar actividades.");
            }

            // Si es Docente, solo puede registrar actividades a su propio nombre
            $id_usuario     = $es_docente ? $user['id'] : (int)($_POST['id_usuario'] ?? 0);
            $id_materia     = (int)($_POST['id_materia'] ?? 0);
            $id_categoria   = (int)($_POST['id_categoria'] ?? 0);
            $id_seccion     = (int)($_POST['id_seccion'] ?? 0);
            $id_dia         = (int)($_POST['id_dia'] ?? 0);
            $bloque_horario = trim($_POST['bloque_horario'] ?? '');
            $tema_practica  = trim($_POST['tema_practica'] ?? '');

            if (!$id_usuario || !$id_materia || !$id_categoria || !$id_seccion || !$id_dia || empty($bloque_horario) || empty($tema_practica)) {
                throw new Exception("Todos los campos de la actividad son obligatorios.");
            }
            if (!array_key_exists($bloque_horario, $bloques_horarios)) {
                throw new Exception("Debe seleccionar un bloque horario válido de la lista.");
            }
            if (!validar_texto($tema_practica, 2, 150)) {
                throw new Exception("El tema de la práctica debe tener mínimo 2 y máximo 150 caracteres.");
            }

            // Verificar que el docente asignado exista con rol Docente
            $docValido = Database::queryOne(
                "SELECT id_usuario FROM usuarios WHERE id_usuario = :id AND id_rol = 2 LIMIT 1",
                ['id' => $id_usuario],
                'mysql'
            );
            if (!$docValido) {
                throw new Exception("El docente seleccionado no es válido.");
            }

            // Validación anti-choque de horarios (un solo laboratorio: mismo día + mismo bloque)
            $choque = Database::queryOne(
                "SELECT a.id_actividad, m.nombre_materia, s.codigo_seccion, d.nombre_dia, a.bloque_horario, u.nombre, u.apellido
                 FROM actividades_laboratorio a
                 JOIN materias m ON a.id_materia = m.id_materia
                 JOIN secciones s ON a.id_seccion = s.id_seccion
                 JOIN dias_semana d ON a.id_dia = d.id_dia
                 JOIN usuarios u ON a.id_usuario = u.id_usuario
                 WHERE a.id_dia = :id_dia AND a.bloque_horario = :bloque_horario
                 LIMIT 1",
                ['id_dia' => $id_dia, 'bloque_horario' => $bloque_horario],
                'mysql'
            );
            if ($choque) {
                throw new Exception(
                    "Choque de horario: el laboratorio ya está ocupado el {$choque['nombre_dia']} ({$choque['bloque_horario']}) por {$choque['nombre_materia']} - Sección {$choque['codigo_seccion']} (Prof. {$choque['nombre']} {$choque['apellido']})."
                );
            }

            $sql = "INSERT INTO actividades_laboratorio 
                    (id_usuario, id_materia, id_categoria, id_seccion, id_dia, tema_practica, bloque_horario) 
                    VALUES (:id_usuario, :id_materia, :id_categoria, :id_seccion, :id_dia, :tema_practica, :bloque_horario)";

            Database::executeDual($sql, [
                'id_usuario'     => $id_usuario,
                'id_materia'     => $id_materia,
                'id_categoria'   => $id_categoria,
                'id_seccion'     => $id_seccion,
                'id_dia'         => $id_dia,
                'tema_practica'  => $tema_practica,
                'bloque_horario' => $bloque_horario
            ]);

            $mensaje_post = "Actividad académica registrada exitosamente.";
        }
        elseif ($accion === 'editar_actividad') {
            if (!$puede_crear) {
                throw new Exception("No tiene permisos para modificar actividades.");
            }

            $id_actividad   = (int)($_POST['id_actividad'] ?? 0);
            $id_usuario     = $es_docente ? $user['id'] : (int)($_POST['id_usuario'] ?? 0);
            $id_materia     = (int)($_POST['id_materia'] ?? 0);
            $id_categoria   = (int)($_POST['id_categoria'] ?? 0);
            $id_seccion     = (int)($_POST['id_seccion'] ?? 0);
            $id_dia         = (int)($_POST['id_dia'] ?? 0);
            $bloque_horario = trim($_POST['bloque_horario'] ?? '');
            $tema_practica  = trim($_POST['tema_practica'] ?? '');

            if (!$id_actividad || !$id_usuario || !$id_materia || !$id_categoria || !$id_seccion || !$id_dia || empty($bloque_horario) || empty($tema_practica)) {
                throw new Exception("Todos los campos para modificar la actividad son obligatorios.");
            }
            if (!array_key_exists($bloque_horario, $bloques_horarios)) {
                throw new Exception("Debe seleccionar un bloque horario válido de la lista.");
            }
            if (!validar_texto($tema_practica, 2, 150)) {
                throw new Exception("El tema de la práctica debe tener mínimo 2 y máximo 150 caracteres.");
            }

            // Verificar que la actividad exista y pertenezca al docente si no es Admin
            $actActual = Database::queryOne(
                "SELECT id_actividad, id_usuario FROM actividades_laboratorio WHERE id_actividad = :id LIMIT 1",
                ['id' => $id_actividad],
                'mysql'
            );
            if (!$actActual) {
                throw new Exception("La actividad seleccionada no existe.");
            }
            if ($es_docente && (int)$actActual['id_usuario'] !== $user['id']) {
                throw new Exception("Solo puede editar sus propias actividades.");
            }

            // Validación anti-choque excluyendo la actividad que se está editando
            $choque = Database::queryOne(
                "SELECT a.id_actividad, m.nombre_materia, s.codigo_seccion, d.nombre_dia, a.bloque_horario, u.nombre, u.apellido
                 FROM actividades_laboratorio a
                 JOIN materias m ON a.id_materia = m.id_materia
                 JOIN secciones s ON a.id_seccion = s.id_seccion
                 JOIN dias_semana d ON a.id_dia = d.id_dia
                 JOIN usuarios u ON a.id_usuario = u.id_usuario
                 WHERE a.id_dia = :id_dia AND a.bloque_horario = :bloque_horario AND a.id_actividad != :id_actividad
                 LIMIT 1",
                [
                    'id_dia'         => $id_dia,
                    'bloque_horario' => $bloque_horario,
                    'id_actividad'   => $id_actividad
                ],
                'mysql'
            );
            if ($choque) {
                throw new Exception(
                    "Choque de horario: el laboratorio ya está ocupado el {$choque['nombre_dia']} ({$choque['bloque_horario']}) por {$choque['nombre_materia']} - Sección {$choque['codigo_seccion']} (Prof. {$choque['nombre']} {$choque['apellido']})."
                );
            }

            $sql = "UPDATE actividades_laboratorio SET 
                    id_usuario = :id_usuario, 
                    id_materia = :id_materia, 
                    id_categoria = :id_categoria, 
                    id_seccion = :id_seccion, 
                    id_dia = :id_dia, 
                    tema_practica = :tema_practica, 
                    bloque_horario = :bloque_horario 
                    WHERE id_actividad = :id_actividad";

            Database::executeDual($sql, [
                'id_usuario'     => $id_usuario,
                'id_materia'     => $id_materia,
                'id_categoria'   => $id_categoria,
                'id_seccion'     => $id_seccion,
                'id_dia'         => $id_dia,
                'tema_practica'  => $tema_practica,
                'bloque_horario' => $bloque_horario,
                'id_actividad'   => $id_actividad
            ]);

            $mensaje_post = "Actividad académica actualizada con éxito.";
        }
        elseif ($accion === 'eliminar_actividad') {
            if (!$puede_crear) {
                throw new Exception("No tiene permisos para eliminar actividades.");
            }

            $id_actividad = (int)($_POST['id_actividad'] ?? 0);
            if (!$id_actividad) {
                throw new Exception("Identificador de actividad inválido.");
            }

            $actActual = Database::queryOne(
                "SELECT id_actividad, id_usuario FROM actividades_laboratorio WHERE id_actividad = :id LIMIT 1",
                ['id' => $id_actividad],
                'mysql'
            );
            if (!$actActual) {
                throw new Exception("La actividad seleccionada no existe.");
            }
            if ($es_docente && (int)$actActual['id_usuario'] !== $user['id']) {
                throw new Exception("Solo puede eliminar sus propias actividades.");
            }

            Database::executeDual(
                "DELETE FROM actividades_laboratorio WHERE id_actividad = :id",
                ['id' => $id_actividad]
            );

            $mensaje_post = "Actividad académica eliminada correctamente.";
        }
        elseif ($accion === 'crear_materia') {
            if (!$es_admin) {
                throw new Exception("Solo el Administrador puede registrar nuevas materias.");
            }

            $codigo   = strtoupper(trim($_POST['codigo_materia'] ?? ''));
            $nombre   = trim($_POST['nombre_materia'] ?? '');
            $trayecto = (int)($_POST['id_trayecto'] ?? 0);

            if (!validar_codigo($codigo, 2, 8)) {
                throw new Exception("El código de la materia debe tener entre 2 y 8 caracteres (letras, números o guion).");
            }
            if (!validar_texto($nombre, 2, 100) || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ0-9\s]+$/u', $nombre)) {
                throw new Exception("El nombre de la materia debe tener entre 2 y 100 caracteres (solo letras y números).");
            }
            if (!$trayecto) {
                throw new Exception("Debe seleccionar un trayecto válido.");
            }

            $dup = Database::queryOne("SELECT id_materia FROM materias WHERE codigo_materia = :codigo LIMIT 1", ['codigo' => $codigo], 'mysql');
            if ($dup) {
                throw new Exception("Ya existe una materia registrada con el código '{$codigo}'.");
            }

            Database::executeDual(
                "INSERT INTO materias (codigo_materia, nombre_materia, id_trayecto) VALUES (:codigo, :nombre, :trayecto)",
                ['codigo' => $codigo, 'nombre' => $nombre, 'trayecto' => $trayecto]
            );

            $mensaje_post = "Nueva materia académica '{$nombre}' añadida exitosamente.";
        }
        elseif ($accion === 'crear_categoria') {
            if (!$es_admin) {
                throw new Exception("Solo el Administrador puede registrar nuevas categorías.");
            }

            $nombre = trim($_POST['nombre_categoria'] ?? '');
            if (!validar_solo_letras($nombre, 2, 60)) {
                throw new Exception("El nombre de la categoría solo debe tener letras (entre 2 y 60 caracteres).");
            }

            $dup = Database::queryOne("SELECT id_categoria FROM categorias WHERE nombre_categoria = :nombre LIMIT 1", ['nombre' => $nombre], 'mysql');
            if ($dup) {
                throw new Exception("La categoría '{$nombre}' ya se encuentra registrada.");
            }

            Database::executeDual(
                "INSERT INTO categorias (nombre_categoria) VALUES (:nombre)",
                ['nombre' => $nombre]
            );

            $mensaje_post = "Categoría temática '{$nombre}' creada exitosamente.";
        }
        elseif ($accion === 'crear_seccion') {
            if (!$es_admin) {
                throw new Exception("Solo el Administrador puede registrar nuevas secciones.");
            }

            $codigo = strtoupper(trim($_POST['codigo_seccion'] ?? ''));
            $turno  = trim($_POST['turno'] ?? '');
            if (!validar_codigo($codigo, 2, 8) || !in_array($turno, ['Mañana', 'Tarde', 'Noche'], true)) {
                throw new Exception("El código de sección debe tener entre 2 y 8 caracteres (ej: INF-601) y un turno válido.");
            }

            $dup = Database::queryOne("SELECT id_seccion FROM secciones WHERE codigo_seccion = :codigo LIMIT 1", ['codigo' => $codigo], 'mysql');
            if ($dup) {
                throw new Exception("La sección '{$codigo}' ya se encuentra registrada.");
            }

            Database::executeDual(
                "INSERT INTO secciones (codigo_seccion, turno) VALUES (:codigo, :turno)",
                ['codigo' => $codigo, 'turno' => $turno]
            );

            $mensaje_post = "Sección '{$codigo}' ({$turno}) agregada exitosamente.";
        } else {
            throw new Exception("Acción no reconocida.");
        }
    } catch (Exception $e) {
        $tipo_post = 'danger';
        if (str_starts_with($e->getMessage(), 'Error en ejecución dual')) {
            error_log("Error CRUD en index.php: " . $e->getMessage());
            $mensaje_post = "No se pudo guardar el cambio en las bases de datos. Intente nuevamente.";
        } else {
            $mensaje_post = $e->getMessage();
        }
    }

    set_flash($mensaje_post, $tipo_post);
    header("Location: index.php");
    exit;
}

// Recuperar mensaje flash tras redirección PRG
$flash = get_flash();
$mensaje = $flash['mensaje'] ?? null;
$tipo_mensaje = $flash['tipo'] ?? 'success';

// Procesar y validar Buscador Multicriterio
$filtro_cedula    = trim($_GET['filtro_cedula'] ?? '');
$filtro_nombre    = trim($_GET['filtro_nombre'] ?? '');
$filtro_categoria = (int)($_GET['filtro_categoria'] ?? 0);
$filtro_materia   = trim($_GET['filtro_materia'] ?? '');
$filtro_dia       = (int)($_GET['filtro_dia'] ?? 0);
$filtro_seccion   = (int)($_GET['filtro_seccion'] ?? 0);

$avisos_filtro = [];
if ($filtro_cedula !== '' && !preg_match('/^[0-9]{2,8}$/', $filtro_cedula)) {
    $avisos_filtro[] = "La cédula del filtro solo permite números (de 2 hasta 8 dígitos).";
    $filtro_cedula = '';
}
if ($filtro_nombre !== '' && !validar_solo_letras($filtro_nombre, 2, 60)) {
    $avisos_filtro[] = "El nombre docente solo permite letras (mínimo 2 caracteres).";
    $filtro_nombre = '';
}
if ($filtro_materia !== '' && (!validar_texto($filtro_materia, 2, 100) || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ0-9\-\s]+$/u', $filtro_materia))) {
    $avisos_filtro[] = "El filtro de materia debe tener mínimo 2 caracteres válidos.";
    $filtro_materia = '';
}
if (!empty($avisos_filtro) && !$mensaje) {
    $mensaje = implode(' ', $avisos_filtro);
    $tipo_mensaje = 'warning';
}

// Consultas de lectura protegidas con try/catch
$docentes = $materias = $categorias = $secciones = $dias = $trayectos = $actividades = [];

try {
    $docentes   = Database::queryAll("SELECT id_usuario, cedula, nombre, apellido FROM usuarios WHERE id_rol = 2 ORDER BY nombre ASC");
    $materias   = Database::queryAll("SELECT id_materia, codigo_materia, nombre_materia FROM materias ORDER BY codigo_materia ASC");
    $categorias = Database::queryAll("SELECT id_categoria, nombre_categoria FROM categorias ORDER BY nombre_categoria ASC");
    $secciones  = Database::queryAll("SELECT id_seccion, codigo_seccion, turno FROM secciones ORDER BY codigo_seccion ASC");
    $dias       = Database::queryAll("SELECT id_dia, nombre_dia FROM dias_semana ORDER BY id_dia ASC");
    $trayectos  = Database::queryAll("SELECT id_trayecto, nombre_trayecto FROM trayectos ORDER BY id_trayecto ASC");

    $where = ["1=1"];
    $params = [];

    if ($filtro_cedula !== '') {
        $where[] = "u.cedula LIKE :cedula";
        $params['cedula'] = "%{$filtro_cedula}%";
    }
    if ($filtro_nombre !== '') {
        $where[] = "(u.nombre LIKE :nombre1 OR u.apellido LIKE :nombre2)";
        $params['nombre1'] = "%{$filtro_nombre}%";
        $params['nombre2'] = "%{$filtro_nombre}%";
    }
    if ($filtro_categoria > 0) {
        $where[] = "a.id_categoria = :categoria";
        $params['categoria'] = $filtro_categoria;
    }
    if ($filtro_materia !== '') {
        $where[] = "(m.nombre_materia LIKE :materia1 OR m.codigo_materia LIKE :materia2)";
        $params['materia1'] = "%{$filtro_materia}%";
        $params['materia2'] = "%{$filtro_materia}%";
    }
    if ($filtro_dia > 0) {
        $where[] = "a.id_dia = :dia";
        $params['dia'] = $filtro_dia;
    }
    if ($filtro_seccion > 0) {
        $where[] = "a.id_seccion = :seccion";
        $params['seccion'] = $filtro_seccion;
    }

    $where_clause = implode(" AND ", $where);

    $query_actividades = "
        SELECT 
            a.id_actividad,
            a.id_usuario,
            a.id_materia,
            a.id_categoria,
            a.id_seccion,
            a.id_dia,
            a.tema_practica,
            a.bloque_horario,
            u.cedula,
            u.nombre AS docente_nombre,
            u.apellido AS docente_apellido,
            u.correo AS docente_correo,
            m.codigo_materia,
            m.nombre_materia,
            t.nombre_trayecto,
            c.nombre_categoria,
            s.codigo_seccion,
            s.turno,
            d.nombre_dia
        FROM actividades_laboratorio a
        JOIN usuarios u ON a.id_usuario = u.id_usuario
        JOIN materias m ON a.id_materia = m.id_materia
        JOIN trayectos t ON m.id_trayecto = t.id_trayecto
        JOIN categorias c ON a.id_categoria = c.id_categoria
        JOIN secciones s ON a.id_seccion = s.id_seccion
        JOIN dias_semana d ON a.id_dia = d.id_dia
        WHERE {$where_clause}
        ORDER BY a.id_dia ASC, a.bloque_horario ASC, a.id_actividad DESC
    ";

    $actividades = Database::queryAll($query_actividades, $params, 'mysql');
} catch (Exception $e) {
    error_log("Error de lectura en index.php: " . $e->getMessage());
    $mensaje = "No se pudieron cargar los datos del laboratorio. Verifique la conexión a la base de datos.";
    $tipo_mensaje = 'danger';
}

$csrf_token = generar_csrf();
$page_title = "Actividades de Laboratorio | PFG Informática UBV Zulia";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4">
    <div class="container-fluid px-4">

        <!-- Título y Acciones Principales -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <div>
                <h4 class="mb-0 fw-bold text-dark">
                    <i class="bi bi-calendar-event me-2 text-primary"></i>Control de Actividades y Clases del Laboratorio
                </h4>
                <div class="text-muted small">Registro académico de prácticas y sesiones de programación del PFG de Informática</div>
            </div>
            <?php if ($puede_crear): ?>
                <div class="mt-2 mt-md-0 d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCrearActividad">
                        <i class="bi bi-plus-circle me-1"></i>Registrar Actividad
                    </button>
                    <?php if ($es_admin): ?>
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-folder-plus me-1"></i>Catálogos Rápidos
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalCrearMateria"><i class="bi bi-book me-2"></i>Nueva Materia</a></li>
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalCrearCategoria"><i class="bi bi-tag me-2"></i>Nueva Categoría</a></li>
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalCrearSeccion"><i class="bi bi-people me-2"></i>Nueva Sección</a></li>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Alerta de Notificaciones -->
        <?php if ($mensaje): ?>
            <div class="alert alert-<?= htmlspecialchars($tipo_mensaje) ?> alert-dismissible fade show small" role="alert">
                <i class="bi bi-<?= $tipo_mensaje === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-2"></i>
                <?= htmlspecialchars($mensaje) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- BUSCADOR MULTICRITERIO -->
        <div class="card mb-4 bg-white">
            <div class="card-header bg-white py-2">
                <span class="small fw-bold text-secondary">
                    <i class="bi bi-funnel-fill text-primary me-1"></i>Filtros de Búsqueda Multicriterio
                </span>
            </div>
            <div class="card-body p-3">
                <form method="GET" action="index.php" class="row g-2 align-items-end">
                    <!-- Cédula -->
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Cédula Docente</label>
                        <input type="text" class="form-control form-control-sm" name="filtro_cedula" 
                               placeholder="2 a 8 números" inputmode="numeric"
                               pattern="[0-9]{2,8}" minlength="2" maxlength="8" title="Solo números (de 2 hasta 8 dígitos)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 8)"
                               value="<?= htmlspecialchars($filtro_cedula) ?>">
                    </div>

                    <!-- Nombre Docente -->
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Nombre Docente</label>
                        <input type="text" class="form-control form-control-sm" name="filtro_nombre" 
                               placeholder="Mín. 2 letras" pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ ]{2,60}" minlength="2" maxlength="60"
                               title="Solo letras y espacios (mínimo 2 caracteres)"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ ]/g, '').slice(0, 60)"
                               value="<?= htmlspecialchars($filtro_nombre) ?>">
                    </div>

                    <!-- Categoría -->
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Categoría</label>
                        <select class="form-select form-select-sm" name="filtro_categoria">
                            <option value="">Todas las áreas</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= (int)$c['id_categoria'] ?>" <?= ($filtro_categoria == $c['id_categoria']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['nombre_categoria']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Materia -->
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Materia</label>
                        <input type="text" class="form-control form-control-sm" name="filtro_materia" 
                               placeholder="Mín. 2 caract." pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ0-9\- ]{2,100}" minlength="2" maxlength="100"
                               title="Mínimo 2 caracteres"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ0-9\- ]/g, '').slice(0, 100)"
                               value="<?= htmlspecialchars($filtro_materia) ?>">
                    </div>

                    <!-- Día -->
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Día</label>
                        <select class="form-select form-select-sm" name="filtro_dia">
                            <option value="">Todos los días</option>
                            <?php foreach ($dias as $d): ?>
                                <option value="<?= (int)$d['id_dia'] ?>" <?= ($filtro_dia == $d['id_dia']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($d['nombre_dia']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Sección -->
                    <div class="col-md-1 col-sm-6">
                        <label class="form-label small fw-semibold text-secondary mb-1">Sección</label>
                        <select class="form-select form-select-sm" name="filtro_seccion">
                            <option value="">Todas</option>
                            <?php foreach ($secciones as $s): ?>
                                <option value="<?= (int)$s['id_seccion'] ?>" <?= ($filtro_seccion == $s['id_seccion']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['codigo_seccion']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Botones de Acción -->
                    <div class="col-md-1 col-sm-12 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm w-100" title="Aplicar filtros">
                            <i class="bi bi-search"></i>
                        </button>
                        <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- TABLA DE ACTIVIDADES -->
        <div class="card bg-white">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-semibold text-dark">
                    Listado de Actividades y Sesiones Académicas (<?= count($actividades) ?> registro(s) encontrados)
                </span>
                <?php if (es_estudiante()): ?>
                    <span class="badge bg-light text-secondary border">Modo consulta (Estudiante)</span>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0 align-middle">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 50px;">#</th>
                            <th>Día y Horario</th>
                            <th>Materia / Trayecto</th>
                            <th>Área / Categoría</th>
                            <th>Sección / Turno</th>
                            <th>Docente</th>
                            <th>Tema de la Práctica</th>
                            <th class="text-center" style="width: 140px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($actividades)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                    No se encontraron actividades registradas con los criterios seleccionados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($actividades as $i => $act): ?>
                                <?php
                                $act_json = htmlspecialchars(json_encode($act, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                $puede_gestionar_fila = $es_admin || ($es_docente && (int)$act['id_usuario'] === $user['id']);
                                ?>
                                <tr>
                                    <td class="text-center fw-semibold text-secondary"><?= $i + 1 ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark">
                                            <i class="bi bi-calendar3 me-1 text-primary"></i><?= htmlspecialchars($act['nombre_dia']) ?>
                                        </div>
                                        <span class="badge bg-light text-dark border small">
                                            <i class="bi bi-clock me-1"></i><?= htmlspecialchars($act['bloque_horario']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($act['nombre_materia']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($act['codigo_materia']) ?> &bull; <?= htmlspecialchars($act['nombre_trayecto']) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                            <?= htmlspecialchars($act['nombre_categoria']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($act['codigo_seccion']) ?></div>
                                        <span class="badge bg-light text-secondary border small"><?= htmlspecialchars($act['turno']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($act['docente_nombre'] . ' ' . $act['docente_apellido']) ?></div>
                                        <small class="text-muted">C.I. <?= htmlspecialchars($act['cedula']) ?></small>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($act['tema_practica']) ?>">
                                            <?= htmlspecialchars($act['tema_practica']) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <!-- Ver Detalle (disponible para todos los roles) -->
                                            <button type="button" class="btn btn-outline-info" title="Ver detalles"
                                                    data-actividad="<?= $act_json ?>"
                                                    onclick="verDetalle(this)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php if ($puede_gestionar_fila): ?>
                                                <!-- Editar -->
                                                <button type="button" class="btn btn-outline-warning" title="Editar actividad"
                                                        data-actividad="<?= $act_json ?>"
                                                        onclick="editarActividad(this)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <!-- Eliminar -->
                                                <button type="button" class="btn btn-outline-danger" title="Eliminar actividad"
                                                        data-id="<?= (int)$act['id_actividad'] ?>"
                                                        data-tema="<?= htmlspecialchars($act['tema_practica'], ENT_QUOTES, 'UTF-8') ?>"
                                                        onclick="confirmarEliminar(this)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

<?php if ($puede_crear): ?>
<!-- MODAL: REGISTRAR NUEVA ACTIVIDAD -->
<div class="modal fade" id="modalCrearActividad" tabindex="-1" aria-labelledby="lblCrearActividad" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="crear_actividad">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold" id="lblCrearActividad">
                        <i class="bi bi-plus-circle-fill text-primary me-2"></i>Registrar Actividad de Laboratorio
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Docente Responsable <span class="text-danger">*</span></label>
                            <?php if ($es_docente): ?>
                                <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($user['nombre_completo'] . ' (C.I. ' . $user['cedula'] . ')') ?>" readonly>
                                <input type="hidden" name="id_usuario" value="<?= (int)$user['id'] ?>">
                            <?php else: ?>
                                <select class="form-select" name="id_usuario" required>
                                    <option value="">Seleccione el docente...</option>
                                    <?php foreach ($docentes as $doc): ?>
                                        <option value="<?= (int)$doc['id_usuario'] ?>">
                                            <?= htmlspecialchars($doc['nombre'] . ' ' . $doc['apellido']) ?> (C.I. <?= htmlspecialchars($doc['cedula']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Materia Curricular <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_materia" required>
                                <option value="">Seleccione la materia...</option>
                                <?php foreach ($materias as $mat): ?>
                                    <option value="<?= (int)$mat['id_materia'] ?>">
                                        <?= htmlspecialchars($mat['codigo_materia'] . ' - ' . $mat['nombre_materia']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Área / Categoría <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_categoria" required>
                                <option value="">Seleccione categoría...</option>
                                <?php foreach ($categorias as $cat): ?>
                                    <option value="<?= (int)$cat['id_categoria'] ?>">
                                        <?= htmlspecialchars($cat['nombre_categoria']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Sección y Turno <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_seccion" required>
                                <option value="">Seleccione sección...</option>
                                <?php foreach ($secciones as $sec): ?>
                                    <option value="<?= (int)$sec['id_seccion'] ?>">
                                        <?= htmlspecialchars($sec['codigo_seccion'] . ' (' . $sec['turno'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Día Semanal <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_dia" required>
                                <option value="">Seleccione día...</option>
                                <?php foreach ($dias as $d): ?>
                                    <option value="<?= (int)$d['id_dia'] ?>"><?= htmlspecialchars($d['nombre_dia']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Bloque Horario <span class="text-danger">*</span></label>
                            <select class="form-select" name="bloque_horario" required>
                                <option value="">Seleccione bloque...</option>
                                <?php foreach ($bloques_horarios as $valor => $etiqueta): ?>
                                    <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($etiqueta) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-secondary">Tema o Contenido de la Práctica <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="tema_practica" 
                                   placeholder="Ej: Práctica de Programación y Estructuras de Datos" 
                                   minlength="2" maxlength="150"
                                   oninput="this.value = this.value.slice(0, 150)" required>
                            <div class="form-text small">Entre 2 y 150 caracteres.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="bi bi-save me-1"></i> Guardar Actividad
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR ACTIVIDAD -->
<div class="modal fade" id="modalEditarActividad" tabindex="-1" aria-labelledby="lblEditarActividad" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="editar_actividad">
                <input type="hidden" name="id_actividad" id="edit_id_actividad">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold" id="lblEditarActividad">
                        <i class="bi bi-pencil-square text-warning me-2"></i>Modificar Actividad de Laboratorio
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Docente Responsable <span class="text-danger">*</span></label>
                            <?php if ($es_docente): ?>
                                <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($user['nombre_completo'] . ' (C.I. ' . $user['cedula'] . ')') ?>" readonly>
                                <input type="hidden" name="id_usuario" id="edit_id_usuario" value="<?= (int)$user['id'] ?>">
                            <?php else: ?>
                                <select class="form-select" name="id_usuario" id="edit_id_usuario" required>
                                    <?php foreach ($docentes as $doc): ?>
                                        <option value="<?= (int)$doc['id_usuario'] ?>">
                                            <?= htmlspecialchars($doc['nombre'] . ' ' . $doc['apellido']) ?> (C.I. <?= htmlspecialchars($doc['cedula']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Materia Curricular <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_materia" id="edit_id_materia" required>
                                <?php foreach ($materias as $mat): ?>
                                    <option value="<?= (int)$mat['id_materia'] ?>">
                                        <?= htmlspecialchars($mat['codigo_materia'] . ' - ' . $mat['nombre_materia']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Área / Categoría <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_categoria" id="edit_id_categoria" required>
                                <?php foreach ($categorias as $cat): ?>
                                    <option value="<?= (int)$cat['id_categoria'] ?>">
                                        <?= htmlspecialchars($cat['nombre_categoria']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Sección y Turno <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_seccion" id="edit_id_seccion" required>
                                <?php foreach ($secciones as $sec): ?>
                                    <option value="<?= (int)$sec['id_seccion'] ?>">
                                        <?= htmlspecialchars($sec['codigo_seccion'] . ' (' . $sec['turno'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Día Semanal <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_dia" id="edit_id_dia" required>
                                <?php foreach ($dias as $d): ?>
                                    <option value="<?= (int)$d['id_dia'] ?>"><?= htmlspecialchars($d['nombre_dia']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Bloque Horario <span class="text-danger">*</span></label>
                            <select class="form-select" name="bloque_horario" id="edit_bloque_horario" required>
                                <?php foreach ($bloques_horarios as $valor => $etiqueta): ?>
                                    <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($etiqueta) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-secondary">Tema o Contenido de la Práctica <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="tema_practica" id="edit_tema_practica" 
                                   minlength="2" maxlength="150"
                                   oninput="this.value = this.value.slice(0, 150)" required>
                            <div class="form-text small">Entre 2 y 150 caracteres.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: CONFIRMAR ELIMINACIÓN -->
<div class="modal fade" id="modalEliminarActividad" tabindex="-1" aria-labelledby="lblEliminarActividad" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="eliminar_actividad">
                <input type="hidden" name="id_actividad" id="del_id_actividad">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold text-danger" id="lblEliminarActividad">
                        <i class="bi bi-trash-fill me-2"></i>Confirmar Eliminación
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="mb-2">¿Está seguro de que desea eliminar la siguiente actividad académica?</p>
                    <div class="alert alert-warning small mb-0">
                        <strong id="del_tema_preview"></strong>
                    </div>
                    <div class="text-muted small mt-2">
                        Esta acción eliminará el registro de forma permanente.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger fw-semibold">
                        <i class="bi bi-trash me-1"></i> Eliminar Registro
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL: VER DETALLE ACTIVIDAD -->
<div class="modal fade" id="modalVerDetalle" tabindex="-1" aria-labelledby="lblVerDetalle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-white border-bottom">
                <h5 class="modal-title fw-bold" id="lblVerDetalle">
                    <i class="bi bi-info-circle-fill text-info me-2"></i>Detalle de la Actividad de Laboratorio
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <table class="table table-bordered table-sm mb-0">
                    <tbody>
                        <tr>
                            <th class="bg-light w-40">ID Actividad</th>
                            <td id="det_id"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Docente</th>
                            <td id="det_docente"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Cédula</th>
                            <td id="det_cedula"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Correo Docente</th>
                            <td id="det_correo"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Materia</th>
                            <td id="det_materia"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Trayecto</th>
                            <td id="det_trayecto"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Área / Categoría</th>
                            <td id="det_categoria"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Sección / Turno</th>
                            <td id="det_seccion"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Día y Horario</th>
                            <td id="det_horario"></td>
                        </tr>
                        <tr>
                            <th class="bg-light">Tema de Práctica</th>
                            <td id="det_tema" class="fw-semibold"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php if ($es_admin): ?>
<!-- MODAL: AGREGAR MATERIA RÁPIDA -->
<div class="modal fade" id="modalCrearMateria" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="crear_materia">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-book text-primary me-2"></i>Nueva Materia Curricular</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Código de la Materia <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="codigo_materia" placeholder="Ej: MAT-302"
                               pattern="[A-Za-z0-9\-]{2,8}" minlength="2" maxlength="8"
                               title="Letras, números o guion (entre 2 y 8 caracteres)"
                               oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9\-]/g, '').slice(0, 8)" required>
                        <div class="form-text small">Entre 2 y 8 caracteres (ej: MAT-302).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Nombre de la Unidad Curricular <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nombre_materia" placeholder="Ej: Seguridad Informática"
                               pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ0-9 ]{2,100}" minlength="2" maxlength="100"
                               title="Solo letras y números (mínimo 2 caracteres)"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ0-9 ]/g, '').slice(0, 100)" required>
                        <div class="form-text small">Mínimo 2 caracteres.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Trayecto <span class="text-danger">*</span></label>
                        <select class="form-select" name="id_trayecto" required>
                            <option value="">Seleccione trayecto...</option>
                            <?php foreach ($trayectos as $t): ?>
                                <option value="<?= (int)$t['id_trayecto'] ?>"><?= htmlspecialchars($t['nombre_trayecto']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Guardar Materia</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: AGREGAR CATEGORÍA RÁPIDA -->
<div class="modal fade" id="modalCrearCategoria" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="crear_categoria">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-tag text-primary me-2"></i>Nueva Categoría / Área</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Nombre del Área Temática <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nombre_categoria" placeholder="Ej: Computación en la Nube"
                               pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ ]{2,60}" minlength="2" maxlength="60"
                               title="Solo letras y espacios (mínimo 2 caracteres)"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ ]/g, '').slice(0, 60)" required>
                        <div class="form-text small">Solo letras (mínimo 2 caracteres).</div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Guardar Categoría</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: AGREGAR SECCIÓN RÁPIDA -->
<div class="modal fade" id="modalCrearSeccion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="crear_seccion">
                <div class="modal-header bg-white border-bottom">
                    <h5 class="modal-title fw-bold"><i class="bi bi-people text-primary me-2"></i>Nueva Sección Académica</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Código de Sección <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="codigo_seccion" placeholder="Ej: INF-601"
                               pattern="[A-Za-z0-9\-]{2,8}" minlength="2" maxlength="8"
                               title="Letras, números o guion (entre 2 y 8 caracteres)"
                               oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9\-]/g, '').slice(0, 8)" required>
                        <div class="form-text small">Entre 2 y 8 caracteres (ej: INF-601).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Turno <span class="text-danger">*</span></label>
                        <select class="form-select" name="turno" required>
                            <option value="">Seleccione turno...</option>
                            <option value="Mañana">Mañana</option>
                            <option value="Tarde">Tarde</option>
                            <option value="Noche">Noche</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Guardar Sección</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// Funciones JavaScript para poblar modales de Ver, Editar y Eliminar
function verDetalle(btn) {
    const act = JSON.parse(btn.dataset.actividad);
    document.getElementById('det_id').textContent = act.id_actividad;
    document.getElementById('det_docente').textContent = act.docente_nombre + ' ' + act.docente_apellido;
    document.getElementById('det_cedula').textContent = act.cedula;
    document.getElementById('det_correo').textContent = act.docente_correo || 'No especificado';
    document.getElementById('det_materia').textContent = act.codigo_materia + ' - ' + act.nombre_materia;
    document.getElementById('det_trayecto').textContent = act.nombre_trayecto;
    document.getElementById('det_categoria').textContent = act.nombre_categoria;
    document.getElementById('det_seccion').textContent = act.codigo_seccion + ' (' + act.turno + ')';
    document.getElementById('det_horario').textContent = act.nombre_dia + ', ' + act.bloque_horario;
    document.getElementById('det_tema').textContent = act.tema_practica;

    new bootstrap.Modal(document.getElementById('modalVerDetalle')).show();
}

function editarActividad(btn) {
    const act = JSON.parse(btn.dataset.actividad);
    document.getElementById('edit_id_actividad').value = act.id_actividad;
    const campoDocente = document.getElementById('edit_id_usuario');
    if (campoDocente) {
        campoDocente.value = act.id_usuario;
    }
    document.getElementById('edit_id_materia').value = act.id_materia;
    document.getElementById('edit_id_categoria').value = act.id_categoria;
    document.getElementById('edit_id_seccion').value = act.id_seccion;
    document.getElementById('edit_id_dia').value = act.id_dia;
    document.getElementById('edit_bloque_horario').value = act.bloque_horario;
    document.getElementById('edit_tema_practica').value = act.tema_practica;

    new bootstrap.Modal(document.getElementById('modalEditarActividad')).show();
}

function confirmarEliminar(btn) {
    document.getElementById('del_id_actividad').value = btn.dataset.id;
    document.getElementById('del_tema_preview').textContent = btn.dataset.tema;

    new bootstrap.Modal(document.getElementById('modalEliminarActividad')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
