<?php
/**
 * instalar.php
 * Instalación simple y automática del sistema.
 * Protegida: si el sistema ya fue instalado, solo un Administrador autenticado puede reinstalarlo.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/Database.php';

$mensaje = null;
$tipo = 'info';
$es_cli = (php_sapi_name() === 'cli');

// Verificar si el sistema ya tiene la base de datos con usuarios cargados
$ya_instalado = false;
try {
    $total = Database::queryOne("SELECT COUNT(*) AS total FROM usuarios", [], 'mysql');
    if ($total && (int)$total['total'] > 0) {
        $ya_instalado = true;
    }
} catch (Exception $e) {
    $ya_instalado = false;
}

// Solo puede instalar si: es CLI, aún no está instalado, o el usuario en sesión es Administrador
$puede_instalar = $es_cli || !$ya_instalado || es_admin();

if ((($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') || $es_cli) {
    if (!$puede_instalar) {
        $mensaje = "Acceso denegado. El sistema ya está instalado y solo un Administrador puede reinstalarlo.";
        $tipo = 'danger';
    } elseif (!$es_cli && !validar_csrf()) {
        $mensaje = "Token de seguridad inválido. Recargue la página e intente nuevamente.";
        $tipo = 'danger';
    } else {
        try {
            $cfg = Database::getConfig();
            $my = $cfg['mysql'];
            $pg = $cfg['pgsql'];

            $mysqlSql = file_get_contents(__DIR__ . '/database/mysql.sql');
            $pgsqlSql = file_get_contents(__DIR__ . '/database/postgresql.sql');

            if (es_entorno_vercel()) {
                // En Vercel las bases de datos ya existen en la nube (TiDB Cloud / Neon)
                $mysqlSql = preg_replace('/^\s*(CREATE DATABASE|USE)\b.*$/mi', '', $mysqlSql);
                Database::getMySQL()->exec($mysqlSql);
                Database::getPostgres()->exec($pgsqlSql);
            } else {
                // 1. MySQL local (XAMPP)
                $mysqlRoot = new PDO("mysql:host={$my['host']};port={$my['port']};charset=utf8mb4", $my['user'], $my['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
                $mysqlRoot->exec("CREATE DATABASE IF NOT EXISTS `{$my['db']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

                Database::getMySQL()->exec($mysqlSql);

                // 2. PostgreSQL local
                $pgsqlAdmin = new PDO("pgsql:host={$pg['host']};port={$pg['port']};dbname=postgres", $pg['user'], $pg['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);

                $stmtCheck = $pgsqlAdmin->prepare("SELECT 1 FROM pg_database WHERE datname = :db");
                $stmtCheck->execute(['db' => $pg['db']]);
                if (!$stmtCheck->fetchColumn()) {
                    $pgsqlAdmin->exec("CREATE DATABASE {$pg['db']}");
                }

                Database::getPostgres()->exec($pgsqlSql);
            }

            $mensaje = "¡El sistema se ha instalado y configurado con éxito!";
            $tipo = 'success';
            $ya_instalado = true;

        } catch (Exception $e) {
            error_log("Error en instalar.php: " . $e->getMessage());
            $mensaje = "Ocurrió un inconveniente al instalar el sistema. Verifique que MySQL y PostgreSQL estén encendidos y configurados.";
            $tipo = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalación del Sistema | Laboratorio de Programación UBV Zulia</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
        }
        body {
            background-color: #f8f9fa;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: #212529;
        }
        .card {
            border-radius: 8px;
            border: 1px solid #dee2e6;
        }
    </style>
</head>
<body class="py-5">
<div class="container" style="max-width: 680px;">
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-bottom text-center">
            <h4 class="mb-1 fw-bold text-dark">
                <i class="bi bi-cpu text-primary me-2"></i>Laboratorio de Programación
            </h4>
            <div class="text-muted small">PFG en Informática &bull; UBV Sede Zulia</div>
        </div>

        <div class="card-body p-4">
            <h5 class="fw-semibold mb-2 text-center">Preparación Inicial del Sistema</h5>
            <p class="text-muted text-center small mb-4">
                Presiona el botón de abajo para preparar el sistema y cargar los datos de prueba listos para usar.
            </p>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipo ?> alert-dismissible fade show text-center my-3" role="alert">
                    <i class="bi bi-<?= $tipo === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-2"></i>
                    <strong><?= htmlspecialchars($mensaje) ?></strong>
                </div>

                <?php if ($tipo === 'success'): ?>
                    <div class="card bg-light border-0 mb-4 p-3">
                        <h6 class="fw-bold mb-2 text-dark">
                            <i class="bi bi-person-check-fill text-primary me-2"></i>Cuentas listas para ingresar:
                        </h6>
                        <div class="table-responsive small">
                            <table class="table table-sm table-bordered bg-white mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Tipo de Usuario</th>
                                        <th>Cédula</th>
                                        <th>Contraseña</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><span class="badge bg-danger">Administrador</span></td>
                                        <td><code>12345678</code></td>
                                        <td><code>12345678</code></td>
                                    </tr>
                                    <tr>
                                        <td><span class="badge bg-primary">Docente</span></td>
                                        <td><code>18500200</code></td>
                                        <td><code>Docente123*</code></td>
                                    </tr>
                                    <tr>
                                        <td><span class="badge bg-success">Estudiante (Roxelys Diaz)</span></td>
                                        <td><code>20947927</code></td>
                                        <td><code>123456</code></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="text-center mb-3">
                        <a href="login.php" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Ir a Iniciar Sesión
                        </a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($puede_instalar): ?>
                <form method="POST" onsubmit="return confirm('¿Desea instalar o reiniciar las bases de datos del sistema?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generar_csrf()) ?>">
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i> <?= $ya_instalado ? 'Reinstalar Sistema (Solo Admin)' : 'Instalar Sistema' ?>
                    </button>
                </form>
            <?php else: ?>
                <div class="alert alert-warning small text-center mb-3">
                    <i class="bi bi-shield-lock-fill me-1"></i>
                    El sistema ya se encuentra instalado. Solo un <strong>Administrador</strong> autenticado puede reinstalarlo.
                </div>
                <div class="text-center">
                    <a href="login.php" class="btn btn-primary px-4">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Ir a Iniciar Sesión
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-footer bg-light text-center py-2 text-muted small">
            Universidad Bolivariana de Venezuela &bull; Eje Geopolítico Regional Cacique Mara
        </div>
    </div>
</div>
</body>
</html>
