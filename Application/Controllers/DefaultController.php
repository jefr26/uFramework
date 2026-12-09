<?php

/**
 * uFramework - Simple and Minimal PHP framework
 *
 * @package uFramework
 * @author Jonathan Esquivel
 * @link https://github.com/jefr26/uFramework/
 * @license https://choosealicense.com/licenses/mpl-2.0/ Mozilla Public License 2.0
 */

declare(strict_types=1);

namespace Application\Controllers;

use Core\Controller;
use Core\HttpMethod;
use Core\Session;

/** Controller serving the framework's default home page. */
class DefaultController extends Controller
{
    /** Render the home page with a heading and the running PHP version. */
    #[HttpMethod(['GET', 'HEAD'])]
    public function index(): void
    {
        Session::start();

        $this->view('home/index', [
            'heading' => 'Hello World!',
            'php_version' => PHP_VERSION,
            'server' => $_SERVER,
            'session' => $_SESSION,
        ]);
    }
}
