<?php
/**
 * logout.php
 * Cierre de sesión seguro (XAMPP y Vercel) y redirección al login
 */
require_once __DIR__ . '/includes/auth.php';

$motivo = ($_GET['motivo'] ?? '') === 'timeout' ? 'timeout' : 'logout';

cerrar_sesion();
header("Location: login.php?msg=" . $motivo);
exit;
