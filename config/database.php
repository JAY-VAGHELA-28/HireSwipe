<?php
declare(strict_types=1);

// Application Base URL (adjust if folder name differs in htdocs)
define('BASE_URL', '/HireSwipe');
define('APP_NAME', 'HireSwipe');
define('APP_TAGLINE', 'Efficient Recruitment Processes.');

// Database Credentials (Default XAMPP configuration)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'hireswipe');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO instance with strict prepared statements.
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database Connection Error: ' . $e->getMessage());
            http_response_code(500);
            exit('Service temporarily unavailable. Please check your database configuration.');
        }
    }

    return $pdo;
}