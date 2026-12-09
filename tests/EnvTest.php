<?php

declare(strict_types=1);

namespace Tests;

use Core\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    private string $tempFile;

    protected function setUp(): void
    {
        $this->tempFile = sys_get_temp_dir() . '/uframework_env_' . uniqid('', true) . '.env';
    }

    protected function tearDown(): void
    {
        @unlink($this->tempFile);
        foreach (['UFW_TEST_KEY', 'UFW_TEST_QUOTED', 'UFW_TEST_INT', 'UFW_TEST_BOOL', 'UFW_TEST_EXISTING'] as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
        }
    }

    public function testLoadsVariablesWithCommentsQuotesAndExport(): void
    {
        file_put_contents(
            $this->tempFile,
            <<<ENV
# Comment line
UFW_TEST_KEY=hello # inline comment
export UFW_TEST_QUOTED="world \"test\""
UFW_TEST_INT=3306
UFW_TEST_BOOL=true
ENV
        );

        $_ENV['UFW_TEST_EXISTING'] = 'keep_me';
        file_put_contents(
            $this->tempFile,
            "\nUFW_TEST_EXISTING=overwrite_attempt\nUFW_TEST_EXPANDED=\"\${UFW_TEST_KEY}/expanded\"\n",
            FILE_APPEND
        );

        Env::load($this->tempFile);

        $this->assertSame('hello', Env::get('UFW_TEST_KEY'));
        $this->assertSame('world "test"', Env::get('UFW_TEST_QUOTED'));
        $this->assertSame(3306, Env::getInt('UFW_TEST_INT'));
        $this->assertTrue(Env::getBool('UFW_TEST_BOOL'));
        $this->assertSame('keep_me', Env::get('UFW_TEST_EXISTING'));
        $this->assertSame('hello/expanded', Env::get('UFW_TEST_EXPANDED'));

        unset($_ENV['UFW_TEST_EXPANDED'], $_SERVER['UFW_TEST_EXPANDED']);
    }

    public function testIgnoresMissingFileAndReturnsDefaults(): void
    {
        Env::load('/nonexistent/path/.env');
        Env::boot('/nonexistent/path/.env');

        $this->assertSame('fallback', Env::get('UFW_MISSING_KEY', 'fallback'));
        $this->assertSame(42, Env::getInt('UFW_MISSING_INT', 42));
        $this->assertFalse(Env::getBool('UFW_MISSING_BOOL', false));
    }

    public function testBootDefaultsToProduction(): void
    {
        $parameter = (new \ReflectionMethod(Env::class, 'boot'))->getParameters()[1];

        $this->assertSame('production', $parameter->getDefaultValue());
    }
}
