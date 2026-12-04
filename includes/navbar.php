<?php
/**
 * includes/navbar.php
 * Barra de navegación superior horizontal clásica (Bootstrap Navbar)
 * Cumple estrictamente con mostrar ÚNICAMENTE:
 * - Nombre del portal
 * - Enlaces a los 3 módulos ("Actividades", "Consultas JOIN", "Configuración")
 * - Nombre del usuario
 * - Botón de Salir
 */

$user = current_user();
$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="navbar navbar-expand-lg bg-white border-bottom shadow-sm py-2">
    <div class="container-fluid px-4">
        <!-- Nombre del portal -->
        <a class="navbar-brand fw-bold text-dark d-flex align-items-center" href="index.php">
            <i class="bi bi-terminal-fill text-primary me-2 fs-4"></i>
            <span>Laboratorio de Programación - PFG Informática UBV Zulia</span>
        </a>

        <!-- Botón toggle para dispositivos móviles -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarPrincipal" aria-controls="navbarPrincipal" aria-expanded="false" aria-label="Navegación">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarPrincipal">
            <!-- Enlaces a los 3 módulos -->
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                <li class="nav-item">
                    <a class="nav-link <?= ($current_page === 'index.php') ? 'active' : '' ?>" href="index.php">
                        <i class="bi bi-calendar-check me-1"></i>Actividades
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($current_page === 'joins.php') ? 'active' : '' ?>" href="joins.php">
                        <i class="bi bi-diagram-3 me-1"></i>Consultas JOIN
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($current_page === 'configuracion.php') ? 'active' : '' ?>" href="configuracion.php">
                        <i class="bi bi-palette me-1"></i>Configuración
                    </a>
                </li>
            </ul>

            <!-- Sección de usuario y botón de salir -->
            <div class="d-flex align-items-center">
                <?php if ($user): ?>
                    <span class="navbar-text me-3 text-secondary fw-semibold">
                        <i class="bi bi-person-circle text-primary me-1"></i>
                        <?= htmlspecialchars($user['nombre_completo']) ?>
                    </span>
                    <a href="logout.php" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-box-arrow-right me-1"></i>Salir
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
