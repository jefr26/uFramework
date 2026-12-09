<?php

declare(strict_types=1);

namespace Tests;

use Core\Application;
use Core\Csrf;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
    }

    public function testDefaultRouteRendersHomePage(): void
    {
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $output = $this->captureOutput(static fn () => (new Application())->start_app());

        $this->assertStringContainsString('Hello World!', $output);
        $this->assertStringContainsString('uFramework', $output);
    }

    public function testDefaultRouteDoesNotExposeSessionOrServerData(): void
    {
        $originalSession = $_SESSION ?? [];
        $originalHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SESSION = ['sensitive_session_marker' => 'session-secret-marker'];
        $_SERVER['HTTP_HOST'] = 'server-secret-marker.example';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        try {
            $output = $this->captureOutput(static fn () => (new Application())->start_app());

            $this->assertStringContainsString('Hello World!', $output);
            $this->assertStringNotContainsString('session-secret-marker', $output);
            $this->assertStringNotContainsString('server-secret-marker.example', $output);
        } finally {
            $_SESSION = $originalSession;
            if ($originalHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $originalHost;
            }
        }
    }

    public function testDefaultRouteStartsSessionBeforeReadingItAndPreservesValues(): void
    {
        $originalSession = $_SESSION ?? [];

        try {
            unset($_SESSION);
            $_SERVER['REQUEST_URI'] = '/';
            $_SERVER['REQUEST_METHOD'] = 'GET';

            $output = $this->captureOutput(static fn () => (new Application())->start_app());

            $this->assertStringContainsString('Hello World!', $output);

            $_SESSION['existing_value'] = 'preserved';

            $this->captureOutput(static fn () => (new Application())->start_app());

            $this->assertSame('preserved', $_SESSION['existing_value']);
        } finally {
            $_SESSION = $originalSession;
        }
    }

    public function testQueryStringIsIgnoredDuringRouting(): void
    {
        $_SERVER['REQUEST_URI'] = '/default/index?foo=bar&baz=1';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $output = $this->captureOutput(static fn () => (new Application())->start_app());

        $this->assertStringContainsString('Hello World!', $output);
    }

    public function testDisallowsHttpMethodNotListedInAttribute(): void
    {
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'POST';

        ob_start();
        (new Application())->start_app();
        $output = (string) ob_get_clean();

        $this->assertSame('405 Method Not Allowed', $output);
    }

    /**
     * HTTP methods that the router CSRF-protects automatically.
     *
     * @return array<string, array{0: string}>
     */
    public static function stateChangingMethodsProvider(): array
    {
        return ['POST' => ['POST'], 'PUT' => ['PUT'], 'PATCH' => ['PATCH'], 'DELETE' => ['DELETE']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stateChangingMethodsProvider')]
    public function testStateChangingRequestsRequireCsrfTokenAutomatically(string $method): void
    {
        $originalSession = $_SESSION ?? [];
        $_SERVER['REQUEST_URI'] = '/sample/store';
        $_SERVER['REQUEST_METHOD'] = $method;
        $application = new Application('/', 'Tests\\Fixtures\\Controllers');

        try {
            $_SESSION = [];
            $token = Csrf::token();

            foreach ([null, '', 'wrong-token'] as $candidate) {
                $_POST = $candidate === null ? [] : ['_token' => $candidate];
                ob_start();
                $application->start_app();
                $this->assertSame('403 Invalid CSRF Token', (string) ob_get_clean());
            }

            $_POST = ['_token' => $token];
            ob_start();
            $application->start_app();
            $this->assertSame('stored', (string) ob_get_clean());

            $_POST = [];
            $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
            ob_start();
            $application->start_app();
            $this->assertSame('stored', (string) ob_get_clean());
        } finally {
            $_POST = [];
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            $_SESSION = $originalSession;
        }
    }

    public function testSkipCsrfAttributeExemptsAction(): void
    {
        $_SERVER['REQUEST_URI'] = '/sample/webhook';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];

        ob_start();
        (new Application('/', 'Tests\\Fixtures\\Controllers'))->start_app();

        $this->assertSame('webhook', (string) ob_get_clean());
    }

    public function testRequiresHttpMethodAttributeAndRejectsStaticActions(): void
    {
        foreach (['/sample/unannotated', '/sample/staticAction'] as $uri) {
            $_SERVER['REQUEST_URI'] = $uri;
            $_SERVER['REQUEST_METHOD'] = 'GET';

            ob_start();
            (new Application('/', 'Tests\\Fixtures\\Controllers'))->start_app();
            $output = (string) ob_get_clean();

            $this->assertSame('404 Not Found', $output);
        }
    }

    public function testMissingErrorActionFallsBackToPlainNotFoundResponse(): void
    {
        $_SERVER['REQUEST_URI'] = '/unknown/action';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        (new Application('/', 'Tests\\Fixtures\\MissingErrorAction'))->start_app();
        $output = (string) ob_get_clean();

        $this->assertSame('404 Not Found', $output);
    }

    public function testConvertsTypedRouteParametersAndRejectsInvalidOrExtraParameters(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $application = new Application('/', 'Tests\\Fixtures\\Controllers');

        $_SERVER['REQUEST_URI'] = '/sample/show/42';
        ob_start();
        $application->start_app();
        $output = (string) ob_get_clean();
        $this->assertSame('id=42', $output);

        $_SERVER['REQUEST_URI'] = '/sample/active/false';
        ob_start();
        $application->start_app();
        $output = (string) ob_get_clean();
        $this->assertSame('active=no', $output);

        $_SERVER['REQUEST_URI'] = '/sample/rate/1.5';
        ob_start();
        $application->start_app();
        $output = (string) ob_get_clean();
        $this->assertSame('rate=1.5', $output);

        $invalidRoutes = [
            '/sample/show',
            '/sample/show/not-an-integer',
            '/sample/show/42/extra',
            '/sample/active/yes',
        ];
        foreach ($invalidRoutes as $uri) {
            $_SERVER['REQUEST_URI'] = $uri;
            ob_start();
            $application->start_app();
            $output = (string) ob_get_clean();
            $this->assertSame('404 Not Found', $output);
        }
    }

    public function testSubfolderMatchingRequiresAPathSegmentBoundary(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/app/sample/show/9';
        ob_start();
        (new Application('/app/', 'Tests\\Fixtures\\Controllers'))->start_app();
        $output = (string) ob_get_clean();
        $this->assertSame('id=9', $output);

        $_SERVER['REQUEST_URI'] = '/application/sample/show/9';
        ob_start();
        (new Application('/app/', 'Tests\\Fixtures\\Controllers'))->start_app();
        $output = (string) ob_get_clean();
        $this->assertSame('404 Not Found', $output);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function blockedRoutesProvider(): array
    {
        return [
            'nonexistent controller' => ['/nonexistent/action'],
            'path traversal' => ['/../config/database'],
            'magic method' => ['/default/__construct'],
            'base controller view method' => ['/default/view'],
            'base controller json method' => ['/default/json'],
            'base controller redirect method' => ['/default/redirect'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedRoutesProvider')]
    public function testBlockedAndUnknownRoutesReturnNotFound(string $uri): void
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        (new Application())->start_app();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('404 - Page Not Found', $output);
    }

    private function captureOutput(callable $callback): string
    {
        $initialBufferLevel = ob_get_level();
        ob_start();

        try {
            $callback();
            $this->assertSame(
                $initialBufferLevel + 1,
                ob_get_level(),
                'The tested code must not leave output buffers open.'
            );

            return (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $initialBufferLevel) {
                ob_end_clean();
            }
        }
    }
}
