<?php
/**
 * Environment Loader and Database Connection
 * Simple database connection for the project
 */

// Load environment variables from .env file
// Check multiple possible locations for .env file
$env_paths = [
    __DIR__ . '/.env',
    __DIR__ . '/../.env',
    dirname(__DIR__) . '/.env'
];

foreach ($env_paths as $env_file) {
    if (file_exists($env_file)) {
        $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
                list($key, $value) = explode('=', $line, 2);
                $_ENV[trim($key)] = trim($value);
            }
        }
        break; // Stop after finding the first .env file
    }
}

// Database configuration from environment variables with fallback defaults
$db_config = [
    'host' => $_ENV['DB_HOST'] ?? 'localhost',
    'dbname' => $_ENV['DB_NAME'] ?? 'listleap',
    'username' => $_ENV['DB_USER'] ?? 'root',
    'password' => $_ENV['DB_PASS'] ?? '',  // 기본 비밀번호를 빈 문자열로 설정 (XAMPP/WAMP 기본값)
    'charset' => 'utf8mb4'
];

// 디버깅을 위한 정보 출력 (개발 환경에서만)
if (isset($_GET['debug']) && $_GET['debug'] === '1') {
    echo "<!-- DB Config: " . json_encode($db_config) . " -->";
}

/**
 * Get environment variable value
 * @param string $key Environment variable key
 * @param mixed $default Default value if key not found
 * @return mixed Environment variable value or default
 */
function env($key, $default = null) {
    return $_ENV[$key] ?? $default;
}

/**
 * Get database connection
 * @return PDO Database connection
 * @throws Exception If connection fails
 */
function getDBConnection() {
    global $db_config;
    
    try {
        $dsn = "mysql:host={$db_config['host']};dbname={$db_config['dbname']};charset={$db_config['charset']}";
        $pdo = new PDO($dsn, $db_config['username'], $db_config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        throw new Exception("Database connection failed: " . $e->getMessage());
    }
}
?>