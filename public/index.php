<?php

declare(strict_types=1);

/**
 * uFramework - Simple and Minimal PHP framework
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */

use Core\Application;
use Core\Env;
use Core\View;

// Throw exceptions instead of errors
function exception_error_handler(int $severity, string $message, string $file, int $line): bool
{
    if (!(error_reporting() & $severity)) {
        // This error is not included in error_reporting
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
}
\set_error_handler('exception_error_handler');

// set a constant that holds the project's folder path, like "/var/www/".
// DIRECTORY_SEPARATOR adds a slash to the end of the path
define('ROOT', dirname(__DIR__) . DIRECTORY_SEPARATOR);

// set a constant that holds the project's "core" folder, like "/var/www/core".
define('CORE', ROOT . 'Core' . DIRECTORY_SEPARATOR);

// set a constant that holds the project's "application" folder, like "/var/www/application".
define('APP', ROOT . 'Application' . DIRECTORY_SEPARATOR);

// This is the auto-loader for Composer-dependencies (to load tools into your project).
require ROOT . 'vendor/autoload.php';

// Load .env variables if present
Env::boot(ROOT . '.env');

// Configuration for: Environment
$appEnv = Env::get('APP_ENV', 'development');
define('ENVIRONMENT', ($appEnv !== null && $appEnv !== '') ? $appEnv : 'development');

// Configuration for: URL
define('URL_PUBLIC_FOLDER', 'public');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443);
$protocol = $isHttps ? 'https://' : 'http://';
define('URL_PROTOCOL', $protocol);

$rawHost = (string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
$safeHost = preg_match('/^[a-zA-Z0-9.\-:\[\]]+$/', $rawHost) === 1 ? $rawHost : 'localhost';
define('URL_DOMAIN', $safeHost);

$scriptDir = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
$subFolder = str_replace(URL_PUBLIC_FOLDER, '', str_replace('\\', '/', $scriptDir));
$subFolder = '/' . trim($subFolder, '/');
if ($subFolder !== '/') {
    $subFolder .= '/';
}
define('URL_SUB_FOLDER', $subFolder);
define('URL', URL_PROTOCOL . URL_DOMAIN . URL_SUB_FOLDER);

// Configuration for: Error reporting
if (ENVIRONMENT === 'development' || ENVIRONMENT === 'dev') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    ini_set('display_errors', '0');
    \set_exception_handler(static function (\Throwable $e): void {
        error_log((string) $e);
        if (!headers_sent()) {
            http_response_code(500);
        }
        try {
            (new View('errors/500'))->render();
        } catch (\Throwable) {
            echo 'Internal Server Error';
        }
    });
}

// Security headers for HTTP responses
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; img-src 'self' data:");
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Default controller
define('DEFAULT_CONTROLLER', 'DefaultController');

// start the application
$app = new Application();
$app->start_app();
