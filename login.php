<?php
/**
 * login.php
 * Acceso por cédula o correo electrónico.
 * Bloqueo de usuario al 3er intento fallido consecutivo en MySQL y PostgreSQL.
 */
require_once __DIR__ . '/includes/auth.php';
if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config/Database.php';

$error = null;
$info = null;

// Mensajes por GET
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'timeout') {
        $error = "Su sesión fue cerrada automáticamente tras 2 minutos (120 segundos) de inactividad.";
    } elseif ($_GET['msg'] === 'logout') {
        $info = "Sesión cerrada correctamente.";
    } elseif ($_GET['msg'] === 'registrado') {
        $info = "Usuario registrado exitosamente. Ahora puede iniciar sesión con sus credenciales.";
    } elseif ($_GET['msg'] === 'recuperado') {
        $info = "Contraseña actualizada exitosamente. Cuenta desbloqueada.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identificador = trim($_POST['identificador'] ?? '');
    $clave = $_POST['clave'] ?? '';

    if (!validar_csrf()) {
        $error = "Token de seguridad inválido. Recargue la página e intente nuevamente.";
    } elseif (empty($identificador) || empty($clave)) {
        $error = "Por favor ingrese todos los campos requeridos.";
    } elseif (ctype_digit($identificador) && !validar_cedula($identificador)) {
        $error = "La cédula debe contener solo números (de 6 hasta 8 dígitos).";
    } elseif (!ctype_digit($identificador) && (!validar_texto($identificador, 5, 100) || !filter_var($identificador, FILTER_VALIDATE_EMAIL))) {
        $error = "Ingrese una cédula válida (hasta 8 números) o un correo electrónico válido.";
    } elseif (strlen($clave) < 6 || strlen($clave) > 20) {
        $error = "La contraseña debe tener entre 6 y 20 caracteres.";
    } else {
        try {
            // Buscar usuario por cédula o por correo
            $sql = "SELECT u.*, r.nombre_rol, c.color_tema 
                    FROM usuarios u 
                    JOIN roles r ON u.id_rol = r.id_rol 
                    LEFT JOIN configuracion_usuario c ON u.id_usuario = c.id_usuario 
                    WHERE u.cedula = :cedula OR u.correo = :correo LIMIT 1";

            $user = Database::queryOne($sql, [
                'cedula' => $identificador,
                'correo' => $identificador
            ], 'mysql');

            if ($user) {
                // Verificar si está bloqueado
                if ((int)$user['bloqueado'] === 1) {
                    $error = "El usuario se encuentra bloqueado por haber alcanzado 3 intentos fallidos consecutivos. Use la opción 'Recuperar Contraseña' para desbloquearlo.";
                } else {
                    // Validar contraseña
                    if (password_verify($clave, $user['clave_hash'])) {
                        // Resetear intentos fallidos en ambas bases de datos si tenía alguno
                        if ((int)$user['intentos_fallidos'] > 0) {
                            Database::executeDual(
                                "UPDATE usuarios SET intentos_fallidos = 0 WHERE id_usuario = :id",
                                ['id' => $user['id_usuario']]
                            );
                        }

                        // Regenerar ID de sesión al autenticarse (en PHP tradicional)
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            session_regenerate_id(true);
                        }

                        $_SESSION['usuario_id']    = (int)$user['id_usuario'];
                        $_SESSION['cedula']        = $user['cedula'];
                        $_SESSION['nombre']        = $user['nombre'];
                        $_SESSION['apellido']      = $user['apellido'];
                        $_SESSION['correo']        = $user['correo'];
                        $_SESSION['id_rol']        = (int)$user['id_rol'];
                        $_SESSION['nombre_rol']    = $user['nombre_rol'];
                        $_SESSION['color_tema']    = $user['color_tema'] ?? '#0d6efd';
                        $_SESSION['last_activity'] = time();

                        header("Location: index.php");
                        exit;
                    } else {
                        // Contraseña incorrecta -> Incrementar intentos fallidos
                        $intentos = (int)$user['intentos_fallidos'] + 1;
                        $bloquear = ($intentos >= 3) ? 1 : 0;

                        Database::executeDual(
                            "UPDATE usuarios SET intentos_fallidos = :intentos, bloqueado = :bloqueado WHERE id_usuario = :id",
                            [
                                'intentos'  => $intentos,
                                'bloqueado' => $bloquear,
                                'id'        => $user['id_usuario']
                            ]
                        );

                        if ($bloquear === 1) {
                            $error = "Credenciales incorrectas. Ha alcanzado el límite de 3 intentos fallidos y su cuenta ha sido bloqueada. Use la opción de Recuperar Contraseña.";
                        } else {
                            $restantes = 3 - $intentos;
                            $error = "Credenciales incorrectas. Intento {$intentos} de 3. Le quedan {$restantes} intento(s) antes del bloqueo.";
                        }
                    }
                }
            } else {
                $error = "Cédula, correo o contraseña incorrectos.";
            }
        } catch (Exception $e) {
            error_log("Error en login.php: " . $e->getMessage());
            $error = "No se pudo procesar el ingreso en este momento. Verifique la conexión con las bases de datos.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión | Laboratorio de Programación UBV Zulia</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f3f5;
        }
        .login-card {
            max-width: 440px;
            margin: auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 py-4">

<div class="container">
    <div class="card login-card bg-white border">
        <div class="card-header bg-white border-bottom text-center py-4">
            <i class="bi bi-terminal-fill text-primary fs-1 mb-2 d-inline-block"></i>
            <h4 class="fw-bold mb-1">Laboratorio de Programación</h4>
            <div class="text-muted small">PFG en Informática &bull; UBV Sede Zulia</div>
            <div class="badge bg-light text-secondary border mt-2">Control de Actividades y Clases</div>
        </div>

        <div class="card-body p-4">
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show small" role="alert">
                    <i class="bi bi-exclamation-circle-fill me-2"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($info): ?>
                <div class="alert alert-success alert-dismissible fade show small" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($info) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">

                <div class="mb-3">
                    <label for="identificador" class="form-label small fw-semibold text-secondary">
                        Cédula o Correo Electrónico
                    </label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="identificador" name="identificador" 
                               placeholder="Ej: 12345678 o usuario@ubv.edu.ve"
                               value="<?= htmlspecialchars($_POST['identificador'] ?? '') ?>"
                               oninput="this.value = this.value.replace(/\s/g, ''); if (/^[0-9]+$/.test(this.value)) this.value = this.value.slice(0, 8);"
                               required minlength="5" maxlength="100" autocomplete="username">
                    </div>
                    <div class="form-text small">Cédula (solo números, hasta 8 dígitos) o correo electrónico.</div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <label for="clave" class="form-label small fw-semibold text-secondary mb-0">
                            Contraseña
                        </label>
                        <a href="recuperar.php" class="small text-decoration-none">¿Olvidó su contraseña?</a>
                    </div>
                    <div class="input-group mt-1">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="clave" name="clave" 
                               placeholder="Ingrese su contraseña"
                               oninput="this.value = this.value.slice(0, 20)"
                               required minlength="6" maxlength="20" autocomplete="current-password">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Iniciar Sesión
                </button>
            </form>

            <hr class="my-3 text-muted">

            <div class="text-center">
                <span class="text-muted small">¿No posee una cuenta aún?</span>
                <a href="registro.php" class="text-decoration-none small fw-semibold ms-1">Regístrese aquí</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
