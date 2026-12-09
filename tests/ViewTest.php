<?php

declare(strict_types=1);

namespace Tests;

use Core\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testRenderEscapesXssPayloads(): void
    {
        $view = new View('home/index', [
            'heading' => '<script>alert("xss")</script>',
            'php_version' => '8.5.0',
        ]);

        $output = $this->captureOutput(static fn () => $view->render());

        $this->assertStringNotContainsString('<script>alert("xss")</script>', $output);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $output);
        $this->assertMatchesRegularExpression('/<style nonce="[A-Za-z0-9_-]+">/', $output);
    }

    public function testRenderExceptionDoesNotLeaveOutputBuffersOpen(): void
    {
        $view = new View();
        $initialBufferLevel = ob_get_level();
        ob_start();

        try {
            $view->render('missing/template');
            $this->fail('Rendering a missing template should throw an exception.');
        } catch (\Twig\Error\LoaderError) {
            $this->assertSame($initialBufferLevel + 1, ob_get_level());
        } finally {
            while (ob_get_level() > $initialBufferLevel) {
                ob_end_clean();
            }
        }

        $this->assertSame($initialBufferLevel, ob_get_level());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidViewNamesProvider(): array
    {
        return [
            'empty' => [''],
            'parent traversal' => ['../config/database'],
            'nested traversal' => ['home/../../secret'],
            'leading slash' => ['/etc/passwd'],
            'leading backslash' => ['\\etc\\passwd'],
            'null byte' => ["home/index\0"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidViewNamesProvider')]
    public function testRenderRejectsInvalidViewNames(string $viewName): void
    {
        $view = new View();

        $this->expectException(\InvalidArgumentException::class);
        $view->render($viewName);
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
