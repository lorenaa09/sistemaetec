<?php
declare(strict_types=1);

$configPath = __DIR__ . '/config.local.php';
$config = is_file($configPath) ? require $configPath : [];
$config = is_array($config) ? $config : [];

$host = (string)($config['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1'));
$port = (string)($config['port'] ?? (getenv('DB_PORT') ?: '3306'));
$database = (string)($config['database'] ?? (getenv('DB_NAME') ?: 'sistema_etec'));
$username = (string)($config['username'] ?? (getenv('DB_USER') ?: 'root'));
$password = (string)($config['password'] ?? (getenv('DB_PASS') ?: ''));

$dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $exception) {
    error_log('Falha ao conectar ao banco sistema_etec: ' . $exception->getMessage());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Não foi possível conectar ao MySQL. Confira o serviço, a porta e as credenciais em instalar.php.\n");
        exit(1);
    }
    http_response_code(503);
    header('Location: index.php?erro=banco');
    exit;
}
