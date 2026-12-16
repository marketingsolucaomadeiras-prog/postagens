<?php
/**
 * Configurações globais do sistema de Planejamento Anual de Posts.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Sao_Paulo');

define('APP_NAME', 'Planner');
define('APP_VERSION', '1.0.0');
define('BASE_PATH', dirname(__DIR__));
define('DATA_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'data');
define('UPLOAD_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('POST_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'posts');
define('LOGO_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logos');

/**
 * Driver de banco de dados:
 * - 'sqlite' (padrão): funciona imediatamente no WAMP sem precisar criar banco manualmente.
 * - 'mysql': caso prefira usar MySQL/MariaDB do WAMP, altere DB_DRIVER para 'mysql' e ajuste as credenciais abaixo.
 */
define('DB_DRIVER', 'sqlite');
define('DB_SQLITE_FILE', DATA_PATH . DIRECTORY_SEPARATOR . 'postagens.sqlite');

// Configurações opcionais para MySQL no WAMP
define('DB_MYSQL_HOST', '127.0.0.1');
define('DB_MYSQL_PORT', '3306');
define('DB_MYSQL_NAME', 'postagens_planner');
define('DB_MYSQL_USER', 'root');
define('DB_MYSQL_PASS', '');

// Limites de upload
define('MAX_IMAGE_SIZE', 15 * 1024 * 1024); // 15 MB por imagem
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg']);
define('ALLOWED_IMAGE_MIMES', [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    'image/svg+xml',
]);

// Garante existência das pastas de dados e uploads
foreach ([DATA_PATH, UPLOAD_PATH, POST_UPLOAD_PATH, LOGO_UPLOAD_PATH] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// URL base relativa (funciona em http://localhost/postagens ou VirtualHost)
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$baseUrl = rtrim(dirname($scriptName), '/');
if (substr($baseUrl, -4) === '/api') {
    $baseUrl = rtrim(dirname($baseUrl), '/');
}
define('BASE_URL', $baseUrl === '/' ? '' : $baseUrl);
