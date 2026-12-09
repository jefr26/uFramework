<?php

declare(strict_types=1);

namespace Tests;

use Core\Controller;
use Core\Validator;
use PHPUnit\Framework\TestCase;

final class ControllerTest extends TestCase
{
    public function testJsonOutputsValidJson(): void
    {
        $controller = new class extends Controller {
            public function respond(): void
            {
                $this->json(['status' => 'ok', 'count' => 2]);
            }
        };

        ob_start();
        $controller->respond();
        $output = (string) ob_get_clean();

        $this->assertSame('{"status":"ok","count":2}', $output);
    }

    public function testRedirectRejectsExternalUrl(): void
    {
        $controller = new class extends Controller {
            public function go(string $target): void
            {
                $this->redirect($target);
            }
        };

        $this->expectException(\InvalidArgumentException::class);
        $controller->go('https://evil.example.com/phish');
    }

    public function testRedirectRejectsProtocolRelativeUrl(): void
    {
        $controller = new class extends Controller {
            public function go(string $target): void
            {
                $this->redirect($target);
            }
        };

        $this->expectException(\InvalidArgumentException::class);
        $controller->go('//evil.example.com/phish');
    }

    public function testRedirectRejectsHeaderInjection(): void
    {
        $controller = new class extends Controller {
            public function go(string $target): void
            {
                $this->redirect($target);
            }
        };

        $this->expectException(\InvalidArgumentException::class);
        $controller->go("/home\r\nSet-Cookie: evil=1");
    }

    public function testRedirectRejectsBackslashesAndInvalidStatusCodes(): void
    {
        $controller = new class extends Controller {
            public function go(string $target, int $status = 302): void
            {
                $this->redirect($target, $status);
            }
        };

        try {
            $controller->go('\\\\evil.example');
            $this->fail('A backslash redirect target should be rejected.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(\InvalidArgumentException::class);
        $controller->go('/home', 200);
    }

    public function testValidateHelperReturnsErrorsForInvalidData(): void
    {
        $controller = new class extends Controller {
            /**
             * @param array<string, mixed> $input
             * @return array<string, string>
             */
            public function check(array $input): array
            {
                return $this->validate($input, [
                    'email' => Validator::rule()->email(),
                ]);
            }
        };

        $this->assertSame([], $controller->check(['email' => 'user@example.com']));
        $errors = $controller->check(['email' => 'not-an-email']);
        $this->assertArrayHasKey('email', $errors);
    }
}
