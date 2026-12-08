<?php

declare(strict_types=1);

namespace Core;

use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Class for rendering views using Twig
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */
class View
{
    /**
     * Create cache dir if it does not exist
     *
     * @param array<string, mixed> $data
     */
    public function __construct(
        private string $view = '',
        private array $data = []
    ) {
        $cacheDir = ROOT . 'cache';
        if (!is_dir($cacheDir) && !mkdir($cacheDir, 0755, true) && !is_dir($cacheDir)) {
            throw new \RuntimeException('Failed to create cache directory.');
        }
    }

    /**
     * Render the view with the data
     *
     * @param string|null               $view View route
     * @param array<string, mixed>|null $data Array with the data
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

        // Load application views
        $loader = new FilesystemLoader(APP . 'Views');
        $twig = new Environment(
            $loader,
            [
                'cache' => ROOT . 'cache',
                'debug' => $isDev,
                'auto_reload' => $isDev,
                'strict_variables' => true,
            ]
        );

        $twig->addFunction(new TwigFunction('csrf_token', [Csrf::class, 'token']));

        if ($isDev) {
            $twig->addExtension(new DebugExtension());
        }

        echo $twig->render($targetView . '.twig', $viewData);
    }
}
