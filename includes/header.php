<?php
/**
 * includes/header.php
 * Encabezado común HTML con Bootstrap 5, Bootstrap Icons y color dinámico
 */
if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}
require_once __DIR__ . '/auth.php';

$page_title = $page_title ?? 'Laboratorio de Programación | UBV Sede Zulia';
$primary_color = get_primary_color();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Estilos personalizados -->
    <link href="css/style.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: <?= htmlspecialchars($primary_color) ?>;
        }
    </style>
</head>
<body>
