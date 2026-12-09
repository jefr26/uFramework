<?php

declare(strict_types=1);

namespace Core;

use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * Render application view templates using Twig.
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */
class View
{
    /**
     * Configure the view name and data and ensure the Twig cache directory exists and is safe to use.
     *
     * See `prepareCacheDirectory()` for the checks applied to `ROOT/cache`.
     *
     * @param string              $view View name relative to `Application/Views`, without `.twig`.
     * @param array<string, mixed> $data Values made available to the template.
     * @throws \RuntimeException If the cache directory cannot be created or is insecure.
     */
    public function __construct(
        private string $view = '',
        private array $data = []
    ) {
        self::prepareCacheDirectory(ROOT . 'cache');
    }

    /**
     * Create the template cache directory with `0755` permissions and reject insecure existing paths.
     *
     * Compiled templates are executable PHP, so a symlinked or world-writable cache directory is refused.
     * Existing directories are not chmod-ed, so deployments where another user owns `cache/` keep working;
     * new directories are created with mode `0755` filtered by the process umask.
     *
     * @param string $cacheDir Absolute cache directory path.
     * @throws \RuntimeException If the directory cannot be created, is a symlink, or is world-writable.
     */
    private static function prepareCacheDirectory(string $cacheDir): void
    {
        if (is_link($cacheDir)) {
            throw new \RuntimeException('Cache directory must not be a symbolic link.');
        }
        if (!is_dir($cacheDir) && !mkdir($cacheDir, 0755, true) && !is_dir($cacheDir)) {
            throw new \RuntimeException('Failed to create cache directory.');
        }

        clearstatcache(true, $cacheDir);
        $permissions = fileperms($cacheDir);
        if ($permissions === false || ($permissions & 0o002) !== 0) {
            throw new \RuntimeException('Cache directory must not be world-writable.');
        }
    }

    /**
     * Render and output a Twig template.
     *
     * If arguments are omitted, the view name and data supplied to the constructor are used.
     * The template receives the canonical `url` value and the framework's CSRF and CSP Twig functions.
     *
     * @param string|null               $view View name relative to `Application/Views`, without `.twig`.
     * @param array<string, mixed>|null $data Values made available to the template.
     * @throws \InvalidArgumentException If the resolved view name is empty or contains an unsafe path.
     * @throws \Twig\Error\Error If Twig cannot load or render the template.
     */
    public function render(?string $view = null, ?array $data = null): void
    {
        $targetView = $view ?? $this->view;
        $viewData = $data ?? $this->data;

        if (
            $targetView === ''
            || str_contains($targetView, "\0")
            || str_contains($targetView, '..')
            || str_starts_with($targetView, '/')
            || str_starts_with($targetView, '\\')
        ) {
            throw new \InvalidArgumentException('Invalid view name.');
        }

        // Public URL
        $viewData['url'] = defined('URL') ? URL : '/';

        $isDev = defined('ENVIRONMENT') && (ENVIRONMENT === 'development' || ENVIRONMENT === 'dev');
        $isTesting = defined('ENVIRONMENT') && ENVIRONMENT === 'testing';

        // Load application views
        $loader = new FilesystemLoader(APP . 'Views');
        $twig = new Environment(
            $loader,
            [
                'cache' => $isTesting ? false : ROOT . 'cache',
                'debug' => $isDev,
                'auto_reload' => $isDev,
                'strict_variables' => true,
            ]
        );

        $twig->addFunction(new TwigFunction('csrf_token', [Csrf::class, 'token']));
        $twig->addFunction(new TwigFunction('csrf_field', static fn (): Markup => new Markup(
            '<input type="hidden" name="_token" value="'
            . htmlspecialchars(Csrf::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '">',
            'UTF-8'
        )));
        $twig->addFunction(new TwigFunction('csp_nonce', [SecurityHeaders::class, 'nonce']));

        if ($isDev) {
            $twig->addExtension(new DebugExtension());
        }

        echo $twig->render($targetView . '.twig', $viewData);
    }
}
