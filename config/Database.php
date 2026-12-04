<?php
/**
 * Database.php
 * Conexión simultánea a MySQL (XAMPP / TiDB Cloud) y PostgreSQL (local / Neon)
 * con ejecución dual transaccional (executeDual).
 * Lee variables de entorno en Vercel y usa localhost por defecto en XAMPP.
 */

class Database {
    private static ?PDO $pdoMySQL = null;
    private static ?PDO $pdoPgSQL = null;

    /**
     * Lee la primera variable de entorno disponible o retorna el valor por defecto
     */
    private static function env(array $nombres, string $default = ''): string {
        foreach ($nombres as $nombre) {
            $valor = getenv($nombre);
            if ($valor !== false && $valor !== '') {
                return $valor;
            }
        }
        return $default;
    }

    /**
     * Busca el certificado CA del sistema (necesario para activar TLS/SSL en TiDB Cloud y Vercel)
     */
    private static function getSslCaPath(): ?string {
        $certLocations = function_exists('openssl_get_cert_locations') ? openssl_get_cert_locations() : [];
        $rutas = [
            ini_get('openssl.cafile') ?: '',
            ini_get('curl.cainfo') ?: '',
            $certLocations['default_cert_file'] ?? '',
            '/etc/ssl/certs/ca-certificates.crt', // Debian / Ubuntu / Vercel
            '/etc/pki/tls/certs/ca-bundle.crt',   // Amazon Linux / RHEL
            '/etc/ssl/cert.pem',                  // Alpine / macOS
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt', // XAMPP Windows
        ];
        foreach ($rutas as $ruta) {
            if ($ruta !== '' && file_exists($ruta)) {
                return $ruta;
            }
        }
        return null;
    }

    /**
     * Retorna la configuración de conexión (compatible con XAMPP local y Vercel)
     */
    public static function getConfig(): array {
        $myHost = self::env(['MYSQL_HOST', 'TIDB_HOST'], 'localhost');
        $myPass = getenv('MYSQL_PASS');
        if ($myPass === false) {
            $myPass = getenv('TIDB_PASSWORD');
        }
        $mySslEnv = strtolower(self::env(['MYSQL_SSL'], ''));
        $usarSslMy = ($mySslEnv === 'true' || $mySslEnv === '1' || str_contains($myHost, 'tidbcloud.com'));

        $pgHost = self::env(['PG_HOST', 'PGHOST'], 'localhost');
        $pgPass = getenv('PG_PASS');
        if ($pgPass === false) {
            $pgPass = getenv('PGPASSWORD');
        }
        $pgSslMode = self::env(['PG_SSLMODE', 'PGSSLMODE'], str_contains($pgHost, 'neon.tech') ? 'require' : '');

        return [
            'mysql' => [
                'host' => $myHost,
                'port' => (int)self::env(['MYSQL_PORT', 'TIDB_PORT'], '3306'),
                'db'   => self::env(['MYSQL_DB', 'TIDB_DATABASE'], 'db_laboratorio'),
                'user' => self::env(['MYSQL_USER', 'TIDB_USER'], 'root'),
                'pass' => ($myPass !== false) ? $myPass : '',
                'ssl'  => $usarSslMy,
            ],
            'pgsql' => [
                'host'    => $pgHost,
                'port'    => (int)self::env(['PG_PORT', 'PGPORT'], '5432'),
                'db'      => self::env(['PG_DB', 'PGDATABASE'], 'db_laboratorio'),
                'user'    => self::env(['PG_USER', 'PGUSER'], 'postgres'),
                'pass'    => ($pgPass !== false) ? $pgPass : '12345678',
                'sslmode' => $pgSslMode,
            ],
        ];
    }

    /**
     * Retorna conexión PDO a MySQL / TiDB Cloud
     */
    public static function getMySQL(): PDO {
        if (self::$pdoMySQL === null) {
            $my = self::getConfig()['mysql'];
            $dsn = "mysql:host={$my['host']};port={$my['port']};dbname={$my['db']};charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            if ($my['ssl']) {
                $attrSslCa = defined('Pdo\\Mysql::ATTR_SSL_CA')
                    ? constant('Pdo\\Mysql::ATTR_SSL_CA')
                    : (defined('PDO::MYSQL_ATTR_SSL_CA') ? constant('PDO::MYSQL_ATTR_SSL_CA') : null);
                $attrSslVerify = defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
                    ? constant('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
                    : (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') ? constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT') : null);

                if ($attrSslCa !== null) {
                    $ca = self::getSslCaPath();
                    if ($ca !== null) {
                        $options[$attrSslCa] = $ca;
                    } else {
                        $options[$attrSslCa] = true;
                        if ($attrSslVerify !== null) {
                            $options[$attrSslVerify] = false;
                        }
                    }
                }
            }

            self::$pdoMySQL = new PDO($dsn, $my['user'], $my['pass'], $options);
        }
        return self::$pdoMySQL;
    }

    /**
     * Retorna conexión PDO a PostgreSQL / Neon
     */
    public static function getPostgres(): PDO {
        if (self::$pdoPgSQL === null) {
            $pg = self::getConfig()['pgsql'];
            $dsn = "pgsql:host={$pg['host']};port={$pg['port']};dbname={$pg['db']}";
            if ($pg['sslmode'] !== '') {
                $dsn .= ";sslmode={$pg['sslmode']}";
            }

            // Neon requiere indicar el endpoint si libpq no soporta SNI
            if (str_contains($pg['host'], 'neon.tech')) {
                $endpoint = preg_replace('/-pooler$/', '', explode('.', $pg['host'])[0]);
                $dsn .= ";options='endpoint={$endpoint}'";
            }

            // Si se usa conexión con pooler (PgBouncer), activar prepares emulados para evitar conflictos
            $esPooler = str_contains($pg['host'], '-pooler');

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => $esPooler,
            ];
            self::$pdoPgSQL = new PDO($dsn, $pg['user'], $pg['pass'], $options);
        }
        return self::$pdoPgSQL;
    }

    /**
     * Inicia una transacción simultánea en MySQL y PostgreSQL
     */
    public static function beginDualTransaction(): void {
        $pdoMy = self::getMySQL();
        $pdoPg = self::getPostgres();
        if (!$pdoMy->inTransaction()) {
            $pdoMy->beginTransaction();
        }
        if (!$pdoPg->inTransaction()) {
            $pdoPg->beginTransaction();
        }
    }

    /**
     * Confirma la transacción simultánea en MySQL y PostgreSQL
     */
    public static function commitDualTransaction(): void {
        $pdoMy = self::getMySQL();
        $pdoPg = self::getPostgres();
        if ($pdoMy->inTransaction()) {
            $pdoMy->commit();
        }
        if ($pdoPg->inTransaction()) {
            $pdoPg->commit();
        }
    }

    /**
     * Revierte la transacción simultánea en caso de error
     */
    public static function rollbackDualTransaction(): void {
        if (self::$pdoMySQL !== null && self::$pdoMySQL->inTransaction()) {
            self::$pdoMySQL->rollBack();
        }
        if (self::$pdoPgSQL !== null && self::$pdoPgSQL->inTransaction()) {
            self::$pdoPgSQL->rollBack();
        }
    }

    /**
     * Ejecuta una sentencia SQL (INSERT, UPDATE, DELETE) en AMBAS bases de datos con transacciones.
     * Si falla cualquiera de los dos motores, revierte el cambio en ambos.
     */
    public static function executeDual(string $sql, array $params = []): array {
        $result = [
            'success'        => false,
            'mysql'          => false,
            'pgsql'          => false,
            'mysql_affected' => 0,
            'pgsql_affected' => 0,
            'mysql_last_id'  => null,
            'pgsql_last_id'  => null,
            'mysql_error'    => null,
            'pgsql_error'    => null,
        ];

        $esInsert = (stripos(ltrim($sql), 'INSERT') === 0);
        $transaccionPropia = false;

        try {
            $pdoMy = self::getMySQL();
            $pdoPg = self::getPostgres();

            if (!$pdoMy->inTransaction() && !$pdoPg->inTransaction()) {
                $pdoMy->beginTransaction();
                $pdoPg->beginTransaction();
                $transaccionPropia = true;
            }

            // 1. Ejecutar en MySQL
            $stmtMy = $pdoMy->prepare($sql);
            $stmtMy->execute($params);
            $result['mysql'] = true;
            $result['mysql_affected'] = $stmtMy->rowCount();
            if ($esInsert) {
                $result['mysql_last_id'] = $pdoMy->lastInsertId();
            }

            // 2. Ejecutar en PostgreSQL
            $stmtPg = $pdoPg->prepare($sql);
            $stmtPg->execute($params);
            $result['pgsql'] = true;
            $result['pgsql_affected'] = $stmtPg->rowCount();
            if ($esInsert) {
                $result['pgsql_last_id'] = $pdoPg->lastInsertId();
            }

            if ($transaccionPropia) {
                $pdoMy->commit();
                $pdoPg->commit();
            }

            $result['success'] = true;
            return $result;

        } catch (PDOException $e) {
            if ($transaccionPropia) {
                self::rollbackDualTransaction();
            }
            $motor = $result['mysql'] ? 'PostgreSQL' : 'MySQL';
            error_log("Error en ejecución dual ({$motor}): " . $e->getMessage());
            throw new Exception("Error en ejecución dual ({$motor}): " . $e->getMessage());
        }
    }

    /**
     * Consulta y retorna todos los registros de una tabla según el motor indicado
     */
    public static function queryAll(string $sql, array $params = [], string $engine = 'mysql'): array {
        $pdo = ($engine === 'pgsql' || $engine === 'postgresql') ? self::getPostgres() : self::getMySQL();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Consulta y retorna un único registro
     */
    public static function queryOne(string $sql, array $params = [], string $engine = 'mysql') {
        $pdo = ($engine === 'pgsql' || $engine === 'postgresql') ? self::getPostgres() : self::getMySQL();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }
}
