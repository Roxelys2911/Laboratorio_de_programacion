<?php
/**
 * configuracion.php
 * Módulo 3: Configuración del Sistema y Personalización del Color Principal
 * Permite cambiar la variable CSS --primary-color y guardarla en MySQL y PostgreSQL.
 */
require_once __DIR__ . '/includes/auth.php';
check_auth();
require_once __DIR__ . '/config/Database.php';

$user = current_user();

// Paleta de colores predefinida con nombres sobrios
$paleta_colores = [
    ['hex' => '#0d6efd', 'nombre' => 'Azul Institucional',  'descripcion' => 'Color estándar Bootstrap / UBV'],
    ['hex' => '#b02a37', 'nombre' => 'Rojo Carmesí',        'descripcion' => 'Tono universitario sobrio'],
    ['hex' => '#198754', 'nombre' => 'Verde Esperanza',     'descripcion' => 'Tono ecológico y académico'],
    ['hex' => '#6f42c1', 'nombre' => 'Púrpura Académico',   'descripcion' => 'Tono solemne y formal'],
    ['hex' => '#0b5ed7', 'nombre' => 'Azul Marino',         'descripcion' => 'Tono corporativo profundo'],
    ['hex' => '#495057', 'nombre' => 'Gris Pizarra',        'descripcion' => 'Tono neutro y minimalista'],
    ['hex' => '#d97706', 'nombre' => 'Ámbar Cálido',        'descripcion' => 'Tono de alta visibilidad'],
    ['hex' => '#0d9488', 'nombre' => 'Verde Azulado',       'descripcion' => 'Tono tecnológico moderno']
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validar_csrf()) {
        set_flash("Token de seguridad inválido. Recargue la página e intente nuevamente.", 'danger');
        header("Location: configuracion.php");
        exit;
    }

    // Distinguir si se hizo clic en un botón de la paleta o en el selector personalizado
    if (!empty($_POST['color_paleta'])) {
        $nuevo_color = trim($_POST['color_paleta']);
    } else {
        $nuevo_color = trim($_POST['color_picker'] ?? '');
    }

    if (!preg_match('/^#[a-fA-F0-9]{6}$/', $nuevo_color)) {
        set_flash("El formato de color hexadecimal ingresado no es válido.", 'danger');
    } else {
        try {
            $id_usuario = (int)$user['id'];

            $existe = Database::queryOne(
                "SELECT id_config FROM configuracion_usuario WHERE id_usuario = :id LIMIT 1",
                ['id' => $id_usuario],
                'mysql'
            );

            if ($existe) {
                $sql = "UPDATE configuracion_usuario SET color_tema = :color WHERE id_usuario = :id";
                Database::executeDual($sql, ['color' => $nuevo_color, 'id' => $id_usuario]);
            } else {
                $sql = "INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES (:id, :color)";
                Database::executeDual($sql, ['id' => $id_usuario, 'color' => $nuevo_color]);
            }

            $_SESSION['color_tema'] = $nuevo_color;
            set_flash("Color principal actualizado exitosamente a {$nuevo_color}.", 'success');
        } catch (Exception $e) {
            error_log("Error en configuracion.php: " . $e->getMessage());
            set_flash("No se pudo actualizar el color en este momento. Intente nuevamente.", 'danger');
        }
    }

    header("Location: configuracion.php");
    exit;
}

$flash = get_flash();
$mensaje = $flash['mensaje'] ?? null;
$tipo_mensaje = $flash['tipo'] ?? 'success';

$color_actual = get_primary_color();
$page_title = "Configuración del Sistema | Laboratorio de Programación UBV Zulia";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="py-4">
    <div class="container" style="max-width: 820px;">

        <!-- Encabezado -->
        <div class="mb-4 pb-2 border-bottom">
            <h4 class="fw-bold mb-1 text-dark">
                <i class="bi bi-palette-fill me-2 text-primary"></i>Configuración de Usuario y Apariencia
            </h4>
            <div class="text-muted small">Personalización visual del sistema guardada por usuario</div>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= htmlspecialchars($tipo_mensaje) ?> alert-dismissible fade show small" role="alert">
                <i class="bi bi-<?= $tipo_mensaje === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-2"></i>
                <?= htmlspecialchars($mensaje) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Datos del Usuario Actual -->
        <div class="card bg-white mb-4">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold text-secondary small">
                    <i class="bi bi-person-badge-fill text-primary me-2"></i>Información del Usuario en Sesión
                </span>
            </div>
            <div class="card-body p-3">
                <div class="row g-2 small">
                    <div class="col-md-4">
                        <span class="text-muted">Nombre Completo:</span>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($user['nombre_completo']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <span class="text-muted">Cédula de Identidad:</span>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($user['cedula']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <span class="text-muted">Rol Académico:</span>
                        <div><span class="badge bg-light text-dark border"><?= htmlspecialchars($user['nombre_rol']) ?></span></div>
                    </div>
                    <div class="col-md-8 mt-2">
                        <span class="text-muted">Correo Institucional:</span>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($user['correo']) ?></div>
                    </div>
                    <div class="col-md-4 mt-2">
                        <span class="text-muted">Color Principal Actual:</span>
                        <div class="d-flex align-items-center mt-1">
                            <span class="d-inline-block rounded me-2 border" style="width: 20px; height: 20px; background-color: <?= htmlspecialchars($color_actual) ?>;"></span>
                            <code><?= htmlspecialchars($color_actual) ?></code>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Selector de Color Principal -->
        <div class="card bg-white mb-4">
            <div class="card-header bg-white py-3">
                <span class="fw-semibold text-secondary small">
                    <i class="bi bi-paint-bucket text-primary me-2"></i>Selección de Color Principal del Sistema (<code>--primary-color</code>)
                </span>
            </div>
            <div class="card-body p-4">
                <p class="text-muted small mb-3">
                    Seleccione un color predefinido o elija uno personalizado para el tema de la plataforma.
                </p>

                <!-- Botones de la Paleta Predefinida -->
                <form method="POST" action="configuracion.php" id="formColor">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">

                    <div class="row g-3 mb-4">
                        <?php foreach ($paleta_colores as $col): ?>
                            <?php $es_activo = (strtolower($col['hex']) === strtolower($color_actual)); ?>
                            <div class="col-md-3 col-sm-6">
                                <button type="submit" name="color_paleta" value="<?= htmlspecialchars($col['hex']) ?>"
                                        class="btn w-100 p-3 text-start border d-flex flex-column justify-content-between h-100 <?= $es_activo ? 'border-2 border-dark shadow-sm' : '' ?>"
                                        style="background-color: #fff;">
                                    <div class="d-flex align-items-center mb-2">
                                        <span class="d-inline-block rounded-circle me-2 border shadow-sm" 
                                              style="width: 24px; height: 24px; background-color: <?= htmlspecialchars($col['hex']) ?>;"></span>
                                        <strong class="small text-dark"><?= htmlspecialchars($col['nombre']) ?></strong>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($col['descripcion']) ?></div>
                                    <div class="mt-2 d-flex justify-content-between align-items-center">
                                        <code style="font-size: 0.75rem;"><?= htmlspecialchars($col['hex']) ?></code>
                                        <?php if ($es_activo): ?>
                                            <span class="badge bg-dark small" style="font-size: 0.65rem;">Activo</span>
                                        <?php endif; ?>
                                    </div>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Selector Libre de Color HTML5 -->
                    <div class="bg-light border rounded p-3 mb-4">
                        <div class="row align-items-center g-2">
                            <div class="col-auto">
                                <label for="color_picker" class="form-label small fw-semibold text-secondary mb-0">
                                    O elija un color personalizado:
                                </label>
                            </div>
                            <div class="col-auto">
                                <input type="color" class="form-control form-control-color" id="color_picker" name="color_picker" 
                                       value="<?= htmlspecialchars($color_actual) ?>" title="Elegir color personalizado">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-check-lg me-1"></i>Aplicar Color Personalizado
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="card-footer bg-light text-muted small py-2">
                El color seleccionado actualiza inmediatamente la variable CSS <code>--primary-color</code> en toda la aplicación.
            </div>
        </div>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
