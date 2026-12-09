<?php

declare(strict_types=1);

namespace Tests;

use Core\Application;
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

        ob_start();
        (new Application())->start_app();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Hello World!', $output);
        $this->assertStringContainsString('uFramework', $output);
    }

    public function testDefaultRouteStartsSessionBeforeReadingItAndPreservesValues(): void
    {
        $originalSession = $_SESSION ?? [];

        try {
            unset($_SESSION);
            $_SERVER['REQUEST_URI'] = '/';
            $_SERVER['REQUEST_METHOD'] = 'GET';

            ob_start();
            (new Application())->start_app();
            $output = (string) ob_get_clean();

            $this->assertStringContainsString('Hello World!', $output);

            $_SESSION['existing_value'] = 'preserved';

            ob_start();
            (new Application())->start_app();
            ob_get_clean();

            $this->assertSame('preserved', $_SESSION['existing_value']);
        } finally {
            $_SESSION = $originalSession;
        }
    }

    public function testQueryStringIsIgnoredDuringRouting(): void
    {
        $_SERVER['REQUEST_URI'] = '/default/index?foo=bar&baz=1';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        (new Application())->start_app();
        $output = (string) ob_get_clean();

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
}
