<?php
/**
 * includes/auth.php
 * Manejo de sesión (compatible con XAMPP y Vercel serverless), roles, CSRF,
 * mensajes flash, validaciones simples y control de inactividad (120 s).
 */

define('SESSION_COOKIE_NAME', 'lab_ubv_sesion');

/**
 * Detecta si la aplicación se está ejecutando en Vercel (entorno serverless)
 */
function es_entorno_vercel(): bool {
    return getenv('VERCEL') !== false;
}

/**
 * Clave secreta para firmar la cookie de sesión en Vercel
 */
function obtener_clave_sesion(): string {
    $clave = getenv('SESSION_SECRET');
    if ($clave !== false && strlen($clave) >= 16) {
        return $clave;
    }
    return 'ubv_zulia_lab_prog_clave_local_2026';
}

/**
 * Carga los datos de $_SESSION desde una cookie firmada (solo en Vercel)
 */
function cargar_sesion_cookie(): void {
    $_SESSION = [];
    $raw = $_COOKIE[SESSION_COOKIE_NAME] ?? '';
    if (!is_string($raw) || !str_contains($raw, '.')) {
        return;
    }

    [$payload, $firma] = explode('.', $raw, 2);
    $esperada = hash_hmac('sha256', $payload, obtener_clave_sesion());
    if (!hash_equals($esperada, $firma)) {
        return;
    }

    $datos = json_decode(base64_decode($payload, true) ?: '', true);
    if (is_array($datos)) {
        $_SESSION = $datos;
    }
}

/**
 * Guarda $_SESSION en una cookie HttpOnly firmada al finalizar la petición (solo en Vercel)
 */
function guardar_sesion_cookie(): void {
    if (headers_sent()) {
        return;
    }

    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    if (empty($_SESSION)) {
        setcookie(SESSION_COOKIE_NAME, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => $esHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return;
    }

    $payload = base64_encode(json_encode($_SESSION, JSON_UNESCAPED_UNICODE));
    $firma   = hash_hmac('sha256', $payload, obtener_clave_sesion());

    setcookie(SESSION_COOKIE_NAME, $payload . '.' . $firma, [
        'expires'  => 0,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Cierra y limpia la sesión tanto en XAMPP como en Vercel
 */
function cerrar_sesion(): void {
    $_SESSION = [];

    if (es_entorno_vercel()) {
        guardar_sesion_cookie();
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
    }
}

// Iniciar sesión según el entorno (XAMPP local vs Vercel serverless)
if (php_sapi_name() !== 'cli') {
    if (es_entorno_vercel()) {
        // Buffer de salida para poder guardar la cookie firmada incluso tras imprimir HTML
        if (ob_get_level() === 0) {
            ob_start();
        }
        cargar_sesion_cookie();
        register_shutdown_function('guardar_sesion_cookie');
    } elseif (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Control estricto de inactividad (120 segundos = 2 minutos)
$inactivity_limit = 120;

if (isset($_SESSION['usuario_id'])) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $inactivity_limit)) {
        cerrar_sesion();
        header("Location: login.php?msg=timeout");
        exit;
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Exige autenticación para acceder a una página protegida
 */
function check_auth(): void {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: login.php");
        exit;
    }
}

/**
 * Retorna los datos del usuario en sesión
 */
function current_user(): ?array {
    if (!isset($_SESSION['usuario_id'])) {
        return null;
    }
    return [
        'id'              => (int)$_SESSION['usuario_id'],
        'cedula'          => $_SESSION['cedula'] ?? '',
        'nombre'          => $_SESSION['nombre'] ?? '',
        'apellido'        => $_SESSION['apellido'] ?? '',
        'nombre_completo' => ($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? ''),
        'correo'          => $_SESSION['correo'] ?? '',
        'id_rol'          => (int)($_SESSION['id_rol'] ?? 0),
        'nombre_rol'      => $_SESSION['nombre_rol'] ?? 'Usuario',
        'color_tema'      => $_SESSION['color_tema'] ?? '#0d6efd',
    ];
}

/**
 * Helpers sencillos de roles (1 = Administrador, 2 = Docente, 3 = Estudiante)
 */
function es_admin(): bool {
    return isset($_SESSION['id_rol']) && (int)$_SESSION['id_rol'] === 1;
}

function es_docente(): bool {
    return isset($_SESSION['id_rol']) && (int)$_SESSION['id_rol'] === 2;
}

function es_estudiante(): bool {
    return isset($_SESSION['id_rol']) && (int)$_SESSION['id_rol'] === 3;
}

/**
 * Genera y valida el token CSRF de la sesión
 */
function generar_csrf(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

function validar_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return !empty($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Mensajes flash para patrón PRG (Post/Redirect/Get)
 */
function set_flash(string $mensaje, string $tipo = 'success'): void {
    $_SESSION['flash'] = ['mensaje' => $mensaje, 'tipo' => $tipo];
}

function get_flash(): ?array {
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Validaciones básicas reutilizables:
 * - Cédula: solo números, de 6 hasta 8 dígitos
 * - Texto general: mínimo 2 caracteres (sin contar espacios al inicio/fin)
 * - Solo letras: letras, tildes, ñ y espacios (mínimo 2 caracteres)
 * - Código corto: letras, números y guion (2 a 8 caracteres, ej: MAT-101, INF-201)
 */
function validar_cedula(string $cedula): bool {
    return preg_match('/^[0-9]{6,8}$/', $cedula) === 1;
}

function validar_texto(string $texto, int $min = 2, int $max = 100): bool {
    $largo = mb_strlen(trim($texto), 'UTF-8');
    return $largo >= $min && $largo <= $max;
}

function validar_solo_letras(string $texto, int $min = 2, int $max = 60): bool {
    $limpio = trim($texto);
    return validar_texto($limpio, $min, $max)
        && preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u', $limpio) === 1;
}

function validar_codigo(string $codigo, int $min = 2, int $max = 8): bool {
    $limpio = trim($codigo);
    return validar_texto($limpio, $min, $max)
        && preg_match('/^[A-Za-z0-9\-]+$/', $limpio) === 1;
}

/**
 * Obtiene el color de tema actual del usuario
 */
function get_primary_color(): string {
    return $_SESSION['color_tema'] ?? '#0d6efd';
}
