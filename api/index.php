<?php
/**
 * api/index.php
 * Enrutador simple para ejecutar las páginas PHP del proyecto en Vercel.
 * Solo permite el acceso a las páginas públicas/módulos autorizados.
 */

// En producción (Vercel), enviar avisos a los logs en lugar de mostrarlos en pantalla
ini_set('display_errors', '0');

$ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$archivo = ltrim((string)$ruta, '/');

if ($archivo === '' || $archivo === 'api/index.php') {
    $archivo = 'index.php';
}

$permitidos = [
    'index.php',
    'login.php',
    'registro.php',
    'recuperar.php',
    'logout.php',
    'joins.php',
    'configuracion.php',
    'instalar.php',
];

if (!in_array($archivo, $permitidos, true)) {
    http_response_code(404);
    echo '404 - Página no encontrada.';
    exit;
}

// Ajustar PHP_SELF para que navbar.php marque el módulo activo correctamente
$_SERVER['PHP_SELF'] = '/' . $archivo;
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/' . $archivo;
