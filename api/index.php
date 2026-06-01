<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/*
 * Front controller for the vercel-community/php (vercel-php) serverless runtime.
 *
 * It mirrors the regular Symfony front controller in public/index.php, but lives
 * in the "api/" directory expected by Vercel. All HTTP requests that are not
 * served as static assets are routed to this file (see vercel.json).
 */

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
