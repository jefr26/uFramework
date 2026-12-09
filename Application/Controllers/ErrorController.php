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

/** Controller for application error pages. */
class ErrorController extends Controller
{
    /** Route the error controller's root path to its not-found page. */
    #[HttpMethod(['GET', 'HEAD'])]
    public function index(): void
    {
        $this->_404();
    }

    /** Set the 404 response status and render the not-found template. */
    #[HttpMethod(['GET', 'HEAD'])]
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps, PSR2.Methods.MethodDeclaration.Underscore
    public function _404(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $this->view('errors/404');
    }
}
