<?php
/**
 * recuperar.php
 * Recuperación de contraseña y desbloqueo de cuenta mediante pregunta de seguridad.
 * Actualiza simultáneamente en MySQL y PostgreSQL con límite de intentos.
 */
require_once __DIR__ . '/includes/auth.php';
if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config/Database.php';

$error = null;
$success = null;
$user_found = null;
$identificador = trim($_POST['identificador'] ?? '');

// Verificar bloqueo temporal por exceso de intentos en recuperación
$ahora = time();
$bloqueado_hasta = (int)($_SESSION['rec_bloqueo_hasta'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'buscar';

    if (!validar_csrf()) {
        $error = "Token de seguridad inválido. Recargue la página e intente nuevamente.";
    } elseif ($bloqueado_hasta > $ahora) {
        $faltan = $bloqueado_hasta - $ahora;
        $error = "Demasiados intentos fallidos. Espere {$faltan} segundo(s) antes de volver a intentar.";
    } elseif ($accion === 'buscar') {
        if (empty($identificador)) {
            $error = "Debe ingresar su cédula o correo electrónico.";
        } elseif (ctype_digit($identificador) && !validar_cedula($identificador)) {
            $error = "La cédula debe contener solo números (de 6 hasta 8 dígitos).";
        } elseif (!ctype_digit($identificador) && (!validar_texto($identificador, 5, 100) || !filter_var($identificador, FILTER_VALIDATE_EMAIL))) {
            $error = "Ingrese una cédula válida (hasta 8 números) o un correo electrónico válido.";
        } else {
            try {
                $sql = "SELECT u.id_usuario, u.bloqueado, p.pregunta 
                        FROM usuarios u 
                        JOIN preguntas_seguridad p ON u.id_usuario = p.id_usuario 
                        WHERE u.cedula = :cedula OR u.correo = :correo LIMIT 1";
                $user_found = Database::queryOne($sql, [
                    'cedula' => $identificador,
                    'correo' => $identificador
                ], 'mysql');

                if (!$user_found) {
                    $error = "No se encontró ningún usuario con los datos ingresados.";
                } else {
                    // Guardar el usuario a recuperar en sesión para evitar manipulación del formulario
                    $_SESSION['rec_usuario_id'] = (int)$user_found['id_usuario'];
                    $_SESSION['rec_intentos']   = 0;
                }
            } catch (Exception $e) {
                error_log("Error en recuperar.php (buscar): " . $e->getMessage());
                $error = "No se pudo consultar la cuenta en este momento.";
            }
        }
    } elseif ($accion === 'actualizar') {
        $id_usuario  = (int)($_SESSION['rec_usuario_id'] ?? 0);
        $respuesta   = trim($_POST['respuesta'] ?? '');
        $clave_nueva = $_POST['clave_nueva'] ?? '';
        $clave_rep   = $_POST['clave_rep'] ?? '';

        try {
            $sql = "SELECT u.id_usuario, u.bloqueado, p.pregunta, p.respuesta_hash 
                    FROM usuarios u 
                    JOIN preguntas_seguridad p ON u.id_usuario = p.id_usuario 
                    WHERE u.id_usuario = :id LIMIT 1";
            $user_found = $id_usuario > 0 ? Database::queryOne($sql, ['id' => $id_usuario], 'mysql') : false;

            if (!$user_found) {
                $error = "Sesión de recuperación expirada. Ingrese su cédula o correo nuevamente.";
                unset($_SESSION['rec_usuario_id'], $_SESSION['rec_intentos']);
            } elseif (!validar_texto($respuesta, 2, 60)) {
                $error = "La respuesta secreta debe tener entre 2 y 60 caracteres.";
            } elseif (strlen($clave_nueva) < 6 || strlen($clave_nueva) > 20) {
                $error = "La nueva contraseña debe tener entre 6 y 20 caracteres.";
            } elseif ($clave_nueva !== $clave_rep) {
                $error = "Las contraseñas no coinciden.";
            } elseif (!password_verify(mb_strtolower($respuesta, 'UTF-8'), $user_found['respuesta_hash'])) {
                $intentos = (int)($_SESSION['rec_intentos'] ?? 0) + 1;
                $_SESSION['rec_intentos'] = $intentos;

                if ($intentos >= 3) {
                    $_SESSION['rec_bloqueo_hasta'] = time() + 60;
                    unset($_SESSION['rec_usuario_id'], $_SESSION['rec_intentos']);
                    $user_found = null;
                    $error = "Ha fallado 3 veces la pregunta de seguridad. Espere 60 segundos para volver a intentarlo.";
                } else {
                    $restantes = 3 - $intentos;
                    $error = "La respuesta a la pregunta de seguridad no es correcta. Le quedan {$restantes} intento(s).";
                }
            } else {
                // Respuesta correcta: actualizar contraseña y desbloquear cuenta en ambas BD
                $nueva_hash = password_hash($clave_nueva, PASSWORD_BCRYPT);
                Database::executeDual(
                    "UPDATE usuarios SET clave_hash = :hash, intentos_fallidos = 0, bloqueado = 0 WHERE id_usuario = :id",
                    [
                        'hash' => $nueva_hash,
                        'id'   => $id_usuario
                    ]
                );

                unset($_SESSION['rec_usuario_id'], $_SESSION['rec_intentos'], $_SESSION['rec_bloqueo_hasta']);
                $success = "¡Contraseña actualizada exitosamente! Su cuenta ha sido desbloqueada. Ya puede iniciar sesión.";
                $user_found = null;
            }
        } catch (Exception $e) {
            error_log("Error en recuperar.php (actualizar): " . $e->getMessage());
            $error = "No se pudo actualizar la contraseña en este momento. Intente nuevamente.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña | Laboratorio de Programación UBV Zulia</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f3f5;
        }
        .recovery-card {
            max-width: 500px;
            margin: auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 py-4">

<div class="container">
    <div class="card recovery-card bg-white border">
        <div class="card-header bg-white border-bottom text-center py-3">
            <h4 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill text-primary me-2"></i>Recuperar Contraseña</h4>
            <div class="text-muted small">Desbloqueo y Restablecimiento de Credenciales</div>
        </div>

        <div class="card-body p-4">
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show small" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success) ?>
                </div>
                <div class="text-center mt-3">
                    <a href="login.php" class="btn btn-primary px-4">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Ir a Iniciar Sesión
                    </a>
                </div>
            <?php else: ?>

                <?php if (!$user_found): ?>
                    <!-- PASO 1: Ingreso de Cédula o Correo -->
                    <form method="POST" action="recuperar.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">
                        <input type="hidden" name="accion" value="buscar">
                        <div class="mb-3">
                            <label for="identificador" class="form-label small fw-semibold text-secondary">
                                Ingrese su Cédula o Correo Electrónico
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="identificador" name="identificador" 
                                       placeholder="Ej: 12345678 o usuario@ubv.edu.ve"
                                       oninput="this.value = this.value.replace(/\s/g, ''); if (/^[0-9]+$/.test(this.value)) this.value = this.value.slice(0, 8);"
                                       value="<?= htmlspecialchars($identificador) ?>" required minlength="5" maxlength="100">
                            </div>
                            <div class="form-text small">Cédula (solo números, hasta 8 dígitos) o correo electrónico.</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-arrow-right-circle me-1"></i> Continuar
                        </button>
                    </form>
                <?php else: ?>
                    <!-- PASO 2: Responder pregunta de seguridad y fijar nueva clave -->
                    <div class="alert alert-light border small mb-3">
                        <div><i class="bi bi-person-check text-primary me-1"></i><strong>Cuenta localizada.</strong> Responda su pregunta de seguridad para continuar.</div>
                        <?php if ((int)$user_found['bloqueado'] === 1): ?>
                            <div class="text-danger mt-1"><i class="bi bi-lock-fill me-1"></i>Estado actual: <strong>Bloqueado</strong> (se desbloqueará al validar su respuesta).</div>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="recuperar.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">
                        <input type="hidden" name="accion" value="actualizar">

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Pregunta de Seguridad</label>
                            <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($user_found['pregunta']) ?>" readonly>
                        </div>

                        <div class="mb-3">
                            <label for="respuesta" class="form-label small fw-semibold text-secondary">
                                Su Respuesta Secreta <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="respuesta" name="respuesta" 
                                   placeholder="Mínimo 2 caracteres" minlength="2" maxlength="60"
                                   oninput="this.value = this.value.slice(0, 60)" required autofocus>
                        </div>

                        <div class="mb-3">
                            <label for="clave_nueva" class="form-label small fw-semibold text-secondary">
                                Nueva Contraseña <span class="text-danger">*</span>
                            </label>
                            <input type="password" class="form-control" id="clave_nueva" name="clave_nueva" 
                                   placeholder="6 a 20 caracteres" minlength="6" maxlength="20"
                                   oninput="this.value = this.value.slice(0, 20)" required>
                        </div>

                        <div class="mb-3">
                            <label for="clave_rep" class="form-label small fw-semibold text-secondary">
                                Confirmar Nueva Contraseña <span class="text-danger">*</span>
                            </label>
                            <input type="password" class="form-control" id="clave_rep" name="clave_rep" 
                                   placeholder="Repita la nueva contraseña" minlength="6" maxlength="20"
                                   oninput="this.value = this.value.slice(0, 20)" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-unlock-fill me-1"></i> Restablecer y Desbloquear
                        </button>
                    </form>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none small">
                        <i class="bi bi-arrow-left me-1"></i>Regresar al Inicio de Sesión
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
