<?php
/**
 * registro.php
 * Registro simple de usuarios (Docente o Estudiante) con pregunta de seguridad.
 * Valida cédula (solo números, máximo 8 dígitos) y mínimo 2 caracteres en el resto de campos.
 * Guarda simultáneamente en MySQL y PostgreSQL dentro de una transacción dual.
 */
require_once __DIR__ . '/includes/auth.php';
if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config/Database.php';

$preguntas_catalogo = [
    "¿Ciudad natal donde realizaste tus estudios?",
    "¿Nombre de tu primera mascota?",
    "¿Nombre de tu escuela primaria?",
    "¿Cuál es tu color o comida favorita?",
    "¿Nombre de tu docente favorito en bachillerato?"
];

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cedula     = trim($_POST['cedula'] ?? '');
    $nombre     = trim($_POST['nombre'] ?? '');
    $apellido   = trim($_POST['apellido'] ?? '');
    $correo     = trim($_POST['correo'] ?? '');
    $telefono   = trim($_POST['telefono'] ?? '');
    $id_rol     = (int)($_POST['id_rol'] ?? 0);
    $clave      = $_POST['clave'] ?? '';
    $clave_rep  = $_POST['clave_rep'] ?? '';
    $pregunta   = trim($_POST['pregunta'] ?? '');
    $respuesta  = trim($_POST['respuesta'] ?? '');

    // Validaciones: cédula solo números hasta 8 dígitos y mínimo 2 caracteres en campos de texto
    if (!validar_csrf()) {
        $error = "Token de seguridad inválido. Recargue la página e intente nuevamente.";
    } elseif (empty($cedula) || empty($nombre) || empty($apellido) || empty($correo) ||
        empty($telefono) || empty($id_rol) || empty($clave) || empty($pregunta) || empty($respuesta)) {
        $error = "Todos los campos son obligatorios.";
    } elseif (!validar_cedula($cedula)) {
        $error = "La cédula debe contener solo números (entre 6 y 8 dígitos).";
    } elseif (!validar_solo_letras($nombre, 2, 60)) {
        $error = "El nombre solo debe contener letras (mínimo 2 y máximo 60 caracteres).";
    } elseif (!validar_solo_letras($apellido, 2, 60)) {
        $error = "El apellido solo debe contener letras (mínimo 2 y máximo 60 caracteres).";
    } elseif (!validar_texto($correo, 5, 100) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = "El formato de correo electrónico no es válido.";
    } elseif (!preg_match('/^[0-9]{10,11}$/', $telefono)) {
        $error = "El teléfono debe contener solo números (10 u 11 dígitos).";
    } elseif (!in_array($id_rol, [2, 3], true)) {
        $error = "Debe seleccionar un rol académico válido (Docente o Estudiante).";
    } elseif (strlen($clave) < 6 || strlen($clave) > 20) {
        $error = "La contraseña debe tener entre 6 y 20 caracteres.";
    } elseif ($clave !== $clave_rep) {
        $error = "Las contraseñas no coinciden.";
    } elseif (!in_array($pregunta, $preguntas_catalogo, true)) {
        $error = "Debe seleccionar una pregunta de seguridad válida de la lista.";
    } elseif (!validar_texto($respuesta, 2, 60)) {
        $error = "La respuesta de seguridad debe tener mínimo 2 y máximo 60 caracteres.";
    } else {
        try {
            // Verificar unicidad de cédula y correo sin revelar datos de otros usuarios
            $checkCedula = Database::queryOne(
                "SELECT id_usuario FROM usuarios WHERE cedula = :cedula LIMIT 1",
                ['cedula' => $cedula],
                'mysql'
            );
            $checkCorreo = Database::queryOne(
                "SELECT id_usuario FROM usuarios WHERE correo = :correo LIMIT 1",
                ['correo' => $correo],
                'mysql'
            );

            if ($checkCedula) {
                $error = "Esta cédula ya se encuentra registrada en el sistema. Si ya tiene cuenta, inicie sesión o recupere su contraseña.";
            } elseif ($checkCorreo) {
                $error = "Este correo electrónico ya se encuentra registrado en el sistema. Ingrese uno diferente.";
            } else {
                $clave_hash = password_hash($clave, PASSWORD_BCRYPT);
                $resp_hash  = password_hash(mb_strtolower($respuesta, 'UTF-8'), PASSWORD_BCRYPT);

                Database::beginDualTransaction();

                // 1. Insertar usuario en ambas bases de datos
                $insertUserSql = "INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado) 
                                  VALUES (:cedula, :nombre, :apellido, :correo, :telefono, :clave_hash, :id_rol, 0, 0)";

                $resInsert = Database::executeDual($insertUserSql, [
                    'cedula'     => $cedula,
                    'nombre'     => $nombre,
                    'apellido'   => $apellido,
                    'correo'     => $correo,
                    'telefono'   => $telefono,
                    'clave_hash' => $clave_hash,
                    'id_rol'     => $id_rol,
                ]);

                $idMy = (int)$resInsert['mysql_last_id'];
                $idPg = (int)$resInsert['pgsql_last_id'];

                // 2. Insertar pregunta de seguridad en MySQL y PostgreSQL
                $insertPregunta = "INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash) VALUES (:id, :preg, :resp)";
                Database::getMySQL()->prepare($insertPregunta)->execute(['id' => $idMy, 'preg' => $pregunta, 'resp' => $resp_hash]);
                Database::getPostgres()->prepare($insertPregunta)->execute(['id' => $idPg, 'preg' => $pregunta, 'resp' => $resp_hash]);

                // 3. Insertar configuración de tema inicial (#0d6efd)
                $insertConfig = "INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES (:id, '#0d6efd')";
                Database::getMySQL()->prepare($insertConfig)->execute(['id' => $idMy]);
                Database::getPostgres()->prepare($insertConfig)->execute(['id' => $idPg]);

                Database::commitDualTransaction();

                header("Location: login.php?msg=registrado");
                exit;
            }
        } catch (Exception $e) {
            Database::rollbackDualTransaction();
            error_log("Error en registro.php: " . $e->getMessage());
            $error = "No se pudo completar el registro en este momento. Intente nuevamente.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Usuario | Laboratorio de Programación UBV Zulia</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f3f5;
        }
        .register-card {
            max-width: 640px;
            margin: auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
    </style>
</head>
<body class="py-4">

<div class="container">
    <div class="card register-card bg-white border">
        <div class="card-header bg-white border-bottom text-center py-3">
            <h4 class="fw-bold mb-1"><i class="bi bi-person-plus-fill text-primary me-2"></i>Registro de Usuario</h4>
            <div class="text-muted small">Laboratorio de Programación &bull; PFG Informática UBV Zulia</div>
        </div>

        <div class="card-body p-4">
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="registro.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">

                <div class="row g-3">
                    <!-- Cédula -->
                    <div class="col-md-6">
                        <label for="cedula" class="form-label small fw-semibold text-secondary">
                            Cédula de Identidad <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="cedula" name="cedula" 
                               placeholder="Ej: 20123456" inputmode="numeric"
                               pattern="[0-9]{6,8}" minlength="6" maxlength="8"
                               title="Solo números (entre 6 y 8 dígitos)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 8)"
                               value="<?= htmlspecialchars($_POST['cedula'] ?? '') ?>" required>
                        <div class="form-text small">Solo números (de 6 hasta 8 dígitos).</div>
                    </div>

                    <!-- Rol -->
                    <div class="col-md-6">
                        <label for="id_rol" class="form-label small fw-semibold text-secondary">
                            Rol Académico <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="id_rol" name="id_rol" required>
                            <option value="">Seleccione su rol...</option>
                            <option value="2" <?= (isset($_POST['id_rol']) && $_POST['id_rol'] == '2') ? 'selected' : '' ?>>Docente</option>
                            <option value="3" <?= (isset($_POST['id_rol']) && $_POST['id_rol'] == '3') ? 'selected' : '' ?>>Estudiante</option>
                        </select>
                    </div>

                    <!-- Nombre -->
                    <div class="col-md-6">
                        <label for="nombre" class="form-label small fw-semibold text-secondary">
                            Nombres <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="nombre" name="nombre" 
                               placeholder="Ej: Ana María" pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ ]{2,60}" minlength="2" maxlength="60"
                               title="Solo letras y espacios (mínimo 2 caracteres)"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ ]/g, '').slice(0, 60)"
                               value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>" required>
                        <div class="form-text small">Solo letras (mínimo 2 caracteres).</div>
                    </div>

                    <!-- Apellido -->
                    <div class="col-md-6">
                        <label for="apellido" class="form-label small fw-semibold text-secondary">
                            Apellidos <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="apellido" name="apellido" 
                               placeholder="Ej: Romero Pirela" pattern="[A-Za-zÁÉÍÓÚáéíóúñÑ ]{2,60}" minlength="2" maxlength="60"
                               title="Solo letras y espacios (mínimo 2 caracteres)"
                               oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúñÑ ]/g, '').slice(0, 60)"
                               value="<?= htmlspecialchars($_POST['apellido'] ?? '') ?>" required>
                        <div class="form-text small">Solo letras (mínimo 2 caracteres).</div>
                    </div>

                    <!-- Correo -->
                    <div class="col-md-6">
                        <label for="correo" class="form-label small fw-semibold text-secondary">
                            Correo Electrónico <span class="text-danger">*</span>
                        </label>
                        <input type="email" class="form-control" id="correo" name="correo" 
                               placeholder="usuario@ubv.edu.ve" minlength="5" maxlength="100"
                               oninput="this.value = this.value.replace(/\s/g, '').slice(0, 100)"
                               value="<?= htmlspecialchars($_POST['correo'] ?? '') ?>" required>
                    </div>

                    <!-- Teléfono -->
                    <div class="col-md-6">
                        <label for="telefono" class="form-label small fw-semibold text-secondary">
                            Teléfono de Contacto <span class="text-danger">*</span>
                        </label>
                        <input type="tel" class="form-control" id="telefono" name="telefono" 
                               placeholder="Ej: 04141234567" inputmode="numeric"
                               pattern="[0-9]{10,11}" minlength="10" maxlength="11"
                               title="Solo números (10 u 11 dígitos)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 11)"
                               value="<?= htmlspecialchars($_POST['telefono'] ?? '') ?>" required>
                        <div class="form-text small">Solo números (10 u 11 dígitos).</div>
                    </div>

                    <!-- Contraseña -->
                    <div class="col-md-6">
                        <label for="clave" class="form-label small fw-semibold text-secondary">
                            Contraseña <span class="text-danger">*</span>
                        </label>
                        <input type="password" class="form-control" id="clave" name="clave" 
                               minlength="6" maxlength="20" placeholder="6 a 20 caracteres"
                               oninput="this.value = this.value.slice(0, 20)" required>
                        <div class="form-text small">Entre 6 y 20 caracteres.</div>
                    </div>

                    <!-- Confirmar Contraseña -->
                    <div class="col-md-6">
                        <label for="clave_rep" class="form-label small fw-semibold text-secondary">
                            Confirmar Contraseña <span class="text-danger">*</span>
                        </label>
                        <input type="password" class="form-control" id="clave_rep" name="clave_rep" 
                               minlength="6" maxlength="20" placeholder="Repita la contraseña"
                               oninput="this.value = this.value.slice(0, 20)" required>
                    </div>

                    <!-- Pregunta de Seguridad -->
                    <div class="col-md-12">
                        <label for="pregunta" class="form-label small fw-semibold text-secondary">
                            Pregunta de Seguridad para Recuperación <span class="text-danger">*</span>
                        </label>
                        <?php $preg_actual = $_POST['pregunta'] ?? ''; ?>
                        <select class="form-select" id="pregunta" name="pregunta" required>
                            <option value="">Seleccione una pregunta...</option>
                            <?php foreach ($preguntas_catalogo as $p_item): ?>
                                <option value="<?= htmlspecialchars($p_item) ?>" <?= ($preg_actual === $p_item) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($p_item) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Respuesta de Seguridad -->
                    <div class="col-md-12">
                        <label for="respuesta" class="form-label small fw-semibold text-secondary">
                            Respuesta Secreta <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="respuesta" name="respuesta" 
                               placeholder="Ingrese una respuesta (mínimo 2 caracteres)" minlength="2" maxlength="60"
                               oninput="this.value = this.value.slice(0, 60)"
                               value="<?= htmlspecialchars($_POST['respuesta'] ?? '') ?>" required>
                        <div class="form-text small">Mínimo 2 caracteres (se almacena encriptada para recuperar su clave).</div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-check-circle me-1"></i> Completar Registro
                    </button>
                </div>
            </form>

            <div class="text-center mt-3">
                <span class="text-muted small">¿Ya posee una cuenta registrada?</span>
                <a href="login.php" class="text-decoration-none small fw-semibold ms-1">Iniciar Sesión</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
