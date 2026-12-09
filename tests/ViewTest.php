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

        ob_start();
        $view->render();
        $output = (string) ob_get_clean();

        $this->assertStringNotContainsString('<script>alert("xss")</script>', $output);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $output);
        $this->assertMatchesRegularExpression('/<style nonce="[A-Za-z0-9_-]+">/', $output);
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
}
