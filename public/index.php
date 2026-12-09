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
use Core\Request;
use Core\SecurityHeaders;
use Core\UntrustedHostException;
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
Env::boot(ROOT . '.env', 'production');

// Configuration for: Environment
$appEnv = Env::get('APP_ENV', 'production');
define('ENVIRONMENT', ($appEnv !== null && $appEnv !== '') ? $appEnv : 'production');

// Configuration for: URL
define('URL_PUBLIC_FOLDER', 'public');
try {
    $baseUrl = Request::baseUrl();
} catch (UntrustedHostException) {
    if (!headers_sent()) {
        http_response_code(400);
    }
    echo 'Bad Request';
    exit;
} catch (\Throwable $e) {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Internal Server Error';
    exit;
}

$urlParts = parse_url($baseUrl);
$urlHost = is_array($urlParts) ? (string) ($urlParts['host'] ?? 'localhost') : 'localhost';
if (is_array($urlParts) && isset($urlParts['port'])) {
    $urlHost .= ':' . (int) $urlParts['port'];
}
define('URL_PROTOCOL', Request::isHttps() ? 'https://' : 'http://');
define('URL_DOMAIN', $urlHost);
define('URL_SUB_FOLDER', Request::subFolder());
define('URL', $baseUrl);

// Configuration for: Error reporting
if (ENVIRONMENT === 'development' || ENVIRONMENT === 'dev') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    // Keep function arguments (passwords, tokens) out of logged stack traces.
    ini_set('zend.exception_ignore_args', '1');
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
SecurityHeaders::send(Request::isHttps());

// Default controller
define('DEFAULT_CONTROLLER', 'DefaultController');

// start the application
$app = new Application();
$app->start_app();
