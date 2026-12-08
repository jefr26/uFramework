<?php

/**
 * uFramework - Simple and Minimal PHP framework
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */

declare(strict_types=1);

namespace Core;

use ReflectionAttribute;
use ReflectionMethod;

class Application
{
    /** @var string|null The controller */
    private ?string $url_controller = null;

    /** @var string|null The method (of the above controller), often also named "action" */
    private ?string $url_action = null;

    /** @var array<int, string> URL parameters */
    private array $url_params = [];

    /** @var string Base subfolder path */
    private string $basePath;

    public function __construct(?string $basePath = null)
    {
        if ($basePath !== null) {
            $this->basePath = $basePath;
        } else {
            $subFolder = defined('URL_SUB_FOLDER') ? (string) constant('URL_SUB_FOLDER') : '/';
            $this->basePath = $subFolder;
        }
    }

    /**
     * "Start" the application:
     * Analyze the URL elements and call the matching controller/method or the fallback.
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function start_app(): void
    {
        $this->splitUrl();

        if ($this->url_controller === null || $this->url_controller === '') {
            $controller = '\\Application\\Controllers\\' . DEFAULT_CONTROLLER;
            if (!class_exists($controller)) {
                $this->notFound();
                return;
            }
            $page = new $controller();
            $this->invokeAction($page, 'index');
            return;
        }

        if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $this->url_controller) !== 1) {
            $this->notFound();
            return;
        }

        $controllerName = ucfirst($this->url_controller) . 'Controller';
        $controllerFile = APP . 'Controllers/' . $controllerName . '.php';
        $controllerClass = '\\Application\\Controllers\\' . $controllerName;

        if (!is_file($controllerFile) || !class_exists($controllerClass)) {
            $this->notFound();
            return;
        }

        $controllerInstance = new $controllerClass();
        $action = ($this->url_action === null || $this->url_action === '') ? 'index' : $this->url_action;

        $this->invokeAction($controllerInstance, $action);
    }

    /**
     * Validate visibility, declaring class, HTTP method attribute, and parameters before invoking a controller action.
     */
    private function invokeAction(object $controllerInstance, string $action): void
    {
        if (
            preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $action) !== 1
            || str_starts_with($action, '__')
            || !method_exists($controllerInstance, $action)
        ) {
            $this->notFound();
            return;
        }

        $reflection = new ReflectionMethod($controllerInstance, $action);
        $declaringClass = $reflection->getDeclaringClass()->getName();

        if (
            !$reflection->isPublic()
            || $declaringClass === self::class
            || $declaringClass === Controller::class
            || $reflection->getNumberOfRequiredParameters() > count($this->url_params)
        ) {
            $this->notFound();
            return;
        }

        $allowedMethods = $this->resolveAllowedHttpMethods($reflection);
        if ($allowedMethods !== null) {
            $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if (!in_array($requestMethod, $allowedMethods, true)) {
                $this->methodNotAllowed($allowedMethods);
                return;
            }
        }

        if ($this->url_params !== []) {
            $controllerInstance->{$action}(...$this->url_params);
        } else {
            $controllerInstance->{$action}();
        }
    }

    /**
     * @return list<string>|null
     */
    private function resolveAllowedHttpMethods(ReflectionMethod $reflection): ?array
    {
        $attributes = $reflection->getAttributes(HttpMethod::class, ReflectionAttribute::IS_INSTANCEOF);
        if ($attributes === []) {
            return null;
        }

        $methods = [];
        foreach ($attributes as $attribute) {
            /** @var HttpMethod $instance */
            $instance = $attribute->newInstance();
            foreach ($instance->methods as $method) {
                $methods[] = $method;
            }
        }

        return array_values(array_unique($methods));
    }

    /**
     * Respond with 405 Method Not Allowed.
     *
     * @param list<string> $allowedMethods
     */
    private function methodNotAllowed(array $allowedMethods): void
    {
        if (!headers_sent()) {
            http_response_code(405);
            header('Allow: ' . implode(', ', $allowedMethods));
        }
        echo '405 Method Not Allowed';
    }

    /**
     * Handle 404 Not Found directly without redirect loops.
     */
    private function notFound(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $errorControllerClass = '\\Application\\Controllers\\ErrorController';
        if (
            is_file(APP . 'Controllers/ErrorController.php')
            && class_exists($errorControllerClass)
        ) {
            $errorController = new $errorControllerClass();
            $errorController->_404();
            return;
        }

        echo '404 Not Found';
    }

    /**
     * Split the URL in segments.
     */
    private function splitUrl(): void
    {
        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        $path = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if (!is_string($path)) {
            $path = '';
        }

        if ($this->basePath !== '/') {
            $base = rtrim($this->basePath, '/');
            if ($base !== '' && str_starts_with($path, $base)) {
                $path = substr($path, strlen($base));
            }
        }

        $url = trim($path, '/');
        $url = filter_var($url, FILTER_SANITIZE_URL);
        $segments = is_string($url) && $url !== '' ? explode('/', $url) : [];

        $this->url_controller = (isset($segments[0]) && $segments[0] !== '') ? $segments[0] : null;
        $this->url_action = (isset($segments[1]) && $segments[1] !== '')
            ? (is_numeric($segments[1]) ? '_' : '') . $segments[1]
            : null;

        unset($segments[0], $segments[1]);

        $this->url_params = array_values($segments);
    }
}
