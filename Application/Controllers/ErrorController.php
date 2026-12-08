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

/**
 * Error controller
 */
class ErrorController extends Controller
{
    public function index(): void
    {
        $this->_404();
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps, PSR2.Methods.MethodDeclaration.Underscore
    public function _404(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $this->view('errors/404');
    }
}
