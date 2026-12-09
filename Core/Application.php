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
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use ReflectionParameter;
use ReflectionType;

class Application
{
    /** HTTP methods that require a valid CSRF token unless the action declares `#[SkipCsrf]`. */
    private const array CSRF_PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @var string|null The controller */
    private ?string $url_controller = null;

    /** @var string|null The method (of the above controller), often also named "action" */
    private ?string $url_action = null;

    /** @var array<int, string> URL parameters */
    private array $url_params = [];

    /** @var string Base subfolder path */
    private string $basePath;

    private string $controllerNamespace;

    /**
     * Configure the URL base path and controller namespace used for routing.
     *
     * @param string|null $basePath           Base path prefix; when omitted, uses `URL_SUB_FOLDER` or `/`.
     * @param string      $controllerNamespace Namespace containing routed controller classes.
     */
    public function __construct(?string $basePath = null, string $controllerNamespace = '\\Application\\Controllers\\')
    {
        $this->controllerNamespace = '\\' . trim($controllerNamespace, '\\') . '\\';
        if ($basePath !== null) {
            $this->basePath = self::normalizeBasePath($basePath);
        } else {
            $this->basePath = self::normalizeBasePath(
                defined('URL_SUB_FOLDER') ? (string) constant('URL_SUB_FOLDER') : '/'
            );
        }
    }

    /**
     * Resolve the current request and dispatch it to a controller action.
     *
     * Invalid routes are handled by the configured error controller, or a plain 404 response.
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function start_app(): void
    {
        $this->splitUrl();

        if ($this->url_controller === null || $this->url_controller === '') {
            $controller = $this->controllerNamespace . DEFAULT_CONTROLLER;
            if (!$this->isControllerClass($controller)) {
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
        $controllerClass = $this->controllerNamespace . $controllerName;

        if (!$this->isControllerClass($controllerClass)) {
            $this->notFound();
            return;
        }

        $controllerInstance = new $controllerClass();
        $action = ($this->url_action === null || $this->url_action === '') ? 'index' : $this->url_action;

        $this->invokeAction($controllerInstance, $action);
    }

    /**
     * Validate and invoke a controller action for the current request.
     *
     * Only public, non-static actions declared on controllers and decorated with `HttpMethod` are routable.
     * Invalid actions or arguments produce a 404 response; a disallowed request method produces a 405 response.
     * POST, PUT, PATCH, and DELETE requests without a valid CSRF token produce a 403 response unless the
     * action declares `#[SkipCsrf]`.
     *
     * @param object $controllerInstance Instantiated controller to dispatch to.
     * @param string $action             Action name resolved from the URL.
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
        $allowedMethods = $this->resolveAllowedHttpMethods($reflection);

        if (
            !$reflection->isPublic()
            || $reflection->isStatic()
            || $declaringClass === self::class
            || $declaringClass === Controller::class
            || $allowedMethods === null
            || self::hasVariadicParameters($reflection)
            || $reflection->getNumberOfRequiredParameters() > count($this->url_params)
            || count($this->url_params) > $reflection->getNumberOfParameters()
        ) {
            $this->notFound();
            return;
        }

        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            $this->methodNotAllowed($allowedMethods);
            return;
        }

        if (
            in_array($requestMethod, self::CSRF_PROTECTED_METHODS, true)
            && $reflection->getAttributes(SkipCsrf::class) === []
            && !Csrf::verify(Csrf::fromRequest())
        ) {
            $this->csrfFailed();
            return;
        }

        $arguments = [];
        foreach ($this->url_params as $index => $parameter) {
            $reflectionParameter = $reflection->getParameters()[$index] ?? null;
            if ($reflectionParameter === null || $reflectionParameter->isVariadic()) {
                $this->notFound();
                return;
            }

            $converted = self::convertParameter($parameter, $reflectionParameter->getType());
            if ($converted === null) {
                $this->notFound();
                return;
            }
            $arguments[] = $converted;
        }

        $controllerInstance->{$action}(...$arguments);
    }

    /**
     * Read the allowed HTTP methods declared on an action.
     *
     * @param ReflectionMethod $reflection Reflected controller action.
     * @return list<string>|null Normalized allowed methods, or `null` when no attribute is present.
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
     * Determine whether a class is a concrete, instantiable controller.
     *
     * @param string $className Fully qualified candidate class name.
     */
    private function isControllerClass(string $className): bool
    {
        if (!class_exists($className)) {
            return false;
        }

        $class = new ReflectionClass($className);

        return !$class->isAbstract() && $class->isInstantiable() && $class->isSubclassOf(Controller::class);
    }

    /**
     * Check whether an action signature contains a variadic parameter.
     *
     * @param ReflectionMethod $reflection Reflected controller action.
     */
    private static function hasVariadicParameters(ReflectionMethod $reflection): bool
    {
        foreach ($reflection->getParameters() as $parameter) {
            if ($parameter->isVariadic()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Convert a URL segment to a supported built-in parameter type without loose coercion.
     *
     * @param string              $value URL segment to convert.
     * @param ReflectionType|null $type  Declared parameter type, if any.
     * @return int|float|bool|string|null Converted value, or `null` when the value is invalid or unsupported.
     */
    private static function convertParameter(string $value, ?ReflectionType $type): int|float|bool|string|null
    {
        if ($type === null) {
            return $value;
        }

        if ($type instanceof ReflectionUnionType) {
            $types = $type->getTypes();
            foreach ($types as $unionType) {
                if (
                    $unionType instanceof ReflectionNamedType
                    && in_array($unionType->getName(), ['string', 'mixed'], true)
                ) {
                    return $value;
                }
            }
            foreach ($types as $unionType) {
                $converted = self::convertParameter($value, $unionType);
                if ($converted !== null) {
                    return $converted;
                }
            }

            return null;
        }

        if (!$type instanceof ReflectionNamedType || !$type->isBuiltin()) {
            return null;
        }

        return match ($type->getName()) {
            'string', 'mixed' => $value,
            'int' => filter_var($value, FILTER_VALIDATE_INT) === false ? null : (int) $value,
            'float' => is_numeric($value) && is_finite((float) $value) ? (float) $value : null,
            'bool' => match (strtolower($value)) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => null,
            },
            default => null,
        };
    }

    /**
     * Normalize a base path to `/` or a leading- and trailing-slash path.
     *
     * @param string $basePath Configured path prefix.
     */
    private static function normalizeBasePath(string $basePath): string
    {
        $basePath = '/' . trim($basePath, '/');

        return $basePath === '/' ? '/' : $basePath . '/';
    }

    /**
     * Send a 405 response and an `Allow` header when headers are still available.
     *
     * @param list<string> $allowedMethods Methods accepted by the requested action.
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
     * Send a 403 response for a state-changing request without a valid CSRF token.
     *
     * The status code is set only while headers remain available; the plain-text body is always emitted.
     * The controller action is not invoked.
     */
    private function csrfFailed(): void
    {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo '403 Invalid CSRF Token';
    }

    /**
     * Dispatch the configured 404 action, or emit a plain not-found response.
     *
     * The response status is set directly; this method does not redirect.
     */
    private function notFound(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $errorControllerClass = $this->controllerNamespace . 'ErrorController';
        if (
            $this->isControllerClass($errorControllerClass)
        ) {
            $errorController = new $errorControllerClass();
            if (method_exists($errorController, '_404')) {
                $notFoundMethod = new ReflectionMethod($errorController, '_404');
                if ($notFoundMethod->isPublic() && !$notFoundMethod->isStatic()) {
                    $notFoundMethod->invoke($errorController);
                    return;
                }
            }
        }

        echo '404 Not Found';
    }

    /**
     * Parse the request path into controller, action, and positional parameter segments.
     *
     * Query strings are ignored, the configured base path is removed, and invalid path segments
     * mark the route as invalid so dispatch falls back to the 404 handler.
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
            if ($path === $base || $path === $this->basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $this->basePath)) {
                $remainingPath = substr($path, strlen($this->basePath));
                if (str_starts_with($remainingPath, '/')) {
                    $this->url_controller = '__invalid__';
                    $this->url_action = null;
                    $this->url_params = [];
                    return;
                }
                $path = $remainingPath;
            }
        }

        $url = trim($path, '/');
        if (str_contains($url, '//')) {
            $this->url_controller = '__invalid__';
            $this->url_action = null;
            $this->url_params = [];
            return;
        }
        $segments = $url !== '' ? explode('/', $url) : [];

        foreach ($segments as $segment) {
            if (
                preg_match('/^[a-zA-Z0-9._~-]+$/', $segment) !== 1
                || $segment === '.'
                || $segment === '..'
            ) {
                $this->url_controller = '__invalid__';
                $this->url_action = null;
                $this->url_params = [];
                return;
            }
        }

        $this->url_controller = isset($segments[0]) ? $segments[0] : null;
        $this->url_action = isset($segments[1])
            ? (is_numeric($segments[1]) ? '_' : '') . $segments[1]
            : null;

        unset($segments[0], $segments[1]);

        $this->url_params = array_values($segments);
    }
}
