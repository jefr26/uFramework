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
        unset($_ENV['SESSION_IDLE_TIMEOUT'], $_SERVER['SESSION_IDLE_TIMEOUT']);
        putenv('SESSION_IDLE_TIMEOUT');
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
}
