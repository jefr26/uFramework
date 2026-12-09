<?php

declare(strict_types=1);

namespace Tests;

use Core\Request;
use Core\UntrustedHostException;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['APP_URL', 'TRUSTED_HOSTS', 'APP_ENV'] as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        unset(
            $_SERVER['HTTP_HOST'],
            $_SERVER['SERVER_NAME'],
            $_SERVER['SCRIPT_NAME'],
            $_SERVER['HTTPS'],
            $_SERVER['SERVER_PORT']
        );
    }

    protected function tearDown(): void
    {
        foreach (['APP_URL', 'TRUSTED_HOSTS', 'APP_ENV'] as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        unset(
            $_SERVER['HTTP_HOST'],
            $_SERVER['SERVER_NAME'],
            $_SERVER['SCRIPT_NAME'],
            $_SERVER['HTTPS'],
            $_SERVER['SERVER_PORT']
        );
    }

    public function testSubfolderRemovesOnlyTerminalPublicSegment(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/publications/public/index.php';

        $this->assertSame('/publications/', Request::subFolder());
    }

    public function testConfiguredBaseUrlAndTrustedHost(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_ENV['APP_URL'] = 'https://example.test/shop';
        $_SERVER['HTTP_HOST'] = 'example.test';
        $_SERVER['HTTPS'] = 'off';

        $this->assertSame('https://example.test/shop/', Request::baseUrl());
        $this->assertTrue(Request::isHttps());

        $_SERVER['HTTP_HOST'] = 'attacker.test';
        $this->expectException(UntrustedHostException::class);
        Request::baseUrl();
    }

    public function testTrustedHostsCanBeUsedWithoutConfiguredAppUrl(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_ENV['TRUSTED_HOSTS'] = 'example.test,localhost';
        $_SERVER['HTTP_HOST'] = 'example.test';
        $_SERVER['SCRIPT_NAME'] = '/shop/public/index.php';
        $_SERVER['HTTPS'] = 'on';

        $this->assertSame('https://example.test/shop/', Request::baseUrl());
    }

    public function testProductionRequiresHostConfiguration(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_SERVER['HTTP_HOST'] = 'example.test';

        $this->expectException(\RuntimeException::class);
        Request::baseUrl();
    }

    public function testUnknownEnvironmentIsTreatedAsProduction(): void
    {
        $_ENV['APP_ENV'] = 'staging';
        $_SERVER['HTTP_HOST'] = 'example.test';

        $this->expectException(\RuntimeException::class);
        Request::baseUrl();
    }

    /**
     * Loopback `Host` header values paired with the expected base URL.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function loopbackHostProvider(): array
    {
        return [
            'localhost with port' => ['localhost:8000', 'http://localhost:8000/'],
            'IPv4 loopback' => ['127.0.0.1', 'http://127.0.0.1/'],
            'IPv6 loopback with port' => ['[::1]:8000', 'http://[::1]:8000/'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('loopbackHostProvider')]
    public function testUnconfiguredNonProductionAcceptsLoopbackHosts(string $host, string $expected): void
    {
        $_ENV['APP_ENV'] = 'development';
        $_SERVER['HTTP_HOST'] = $host;

        $this->assertSame($expected, Request::baseUrl());
    }

    /**
     * `APP_ENV` values that `Env::isProduction()` treats as non-production.
     *
     * @return array<string, array{0: string}>
     */
    public static function permissiveEnvironmentProvider(): array
    {
        return ['development' => ['development'], 'dev' => ['dev'], 'testing' => ['testing'], 'test' => ['test']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('permissiveEnvironmentProvider')]
    public function testUnconfiguredNonProductionRejectsPublicHosts(string $environment): void
    {
        $_ENV['APP_ENV'] = $environment;
        $_SERVER['HTTP_HOST'] = 'attacker.test';

        $this->expectException(UntrustedHostException::class);
        Request::baseUrl();
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function invalidPortProvider(): array
    {
        return [
            'APP_URL port zero' => ['https://example.test:0', null],
            'APP_URL port too high' => ['https://example.test:65536', null],
            'trusted host port zero' => [null, 'example.test:0'],
            'trusted host port too high' => [null, 'example.test:65536'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPortProvider')]
    public function testRejectsInvalidPorts(?string $appUrl, ?string $trustedHosts): void
    {
        $_ENV['APP_ENV'] = 'production';
        if ($appUrl !== null) {
            $_ENV['APP_URL'] = $appUrl;
            $_SERVER['HTTP_HOST'] = 'example.test';
        } else {
            $_ENV['TRUSTED_HOSTS'] = (string) $trustedHosts;
            $_SERVER['HTTP_HOST'] = 'example.test';
        }

        $this->expectException(\RuntimeException::class);
        Request::baseUrl();
    }
}
