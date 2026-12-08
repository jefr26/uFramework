<?php

declare(strict_types=1);

define('ROOT', dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('CORE', ROOT . 'Core' . DIRECTORY_SEPARATOR);
define('APP', ROOT . 'Application' . DIRECTORY_SEPARATOR);
define('ENVIRONMENT', 'testing');
define('URL_PUBLIC_FOLDER', 'public');
define('URL_PROTOCOL', 'http://');
define('URL_DOMAIN', 'localhost');
define('URL_SUB_FOLDER', '/');
define('URL', 'http://localhost/');
define('DEFAULT_CONTROLLER', 'DefaultController');

require ROOT . 'vendor/autoload.php';
