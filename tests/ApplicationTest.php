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
