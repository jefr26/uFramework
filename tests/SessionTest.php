<?php

declare(strict_types=1);

namespace Tests;

use Core\Session;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_ENV['SESSION_IDLE_TIMEOUT'] = '1800';
    }

    protected function tearDown(): void
    {
        Session::destroy();
        foreach (['SESSION_IDLE_TIMEOUT', 'SESSION_ABSOLUTE_TIMEOUT'] as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
    }

    public function testSessionAccessorsAndDestroy(): void
    {
        Session::set('user_id', 17);
        $this->assertSame(17, Session::get('user_id'));

        Session::remove('user_id');
        $this->assertNull(Session::get('user_id'));

        Session::set('user_id', 21);
        Session::destroy();
        $this->assertSame([], $_SESSION);
    }

    public function testReservedSessionKeysCannotBeWritten(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Session::set('_uframework_private', 'value');
    }

    public function testInactiveSessionDataIsExpired(): void
    {
        Session::set('user_id', 17);
        $_SESSION['_uframework_last_activity'] = time() - 3601;

        Session::start();

        $this->assertNull(Session::get('user_id'));
    }

    public function testActiveSessionExpiresAfterAbsoluteLifetime(): void
    {
        $_ENV['SESSION_ABSOLUTE_TIMEOUT'] = '3600';
        Session::set('user_id', 17);
        $_SESSION['_uframework_created_at'] = time() - 3601;
        $_SESSION['_uframework_last_activity'] = time();

        Session::start();

        $this->assertNull(Session::get('user_id'));
        $this->assertGreaterThanOrEqual(time() - 1, $_SESSION['_uframework_created_at']);
    }

    public function testSessionWithinAbsoluteLifetimeKeepsData(): void
    {
        $_ENV['SESSION_ABSOLUTE_TIMEOUT'] = '3600';
        Session::set('user_id', 17);
        $_SESSION['_uframework_created_at'] = time() - 3000;

        Session::start();

        $this->assertSame(17, Session::get('user_id'));
    }
}
