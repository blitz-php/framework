<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Debug\ExceptionManager;
use BlitzPHP\Router\Dispatcher;
use Nette\Schema\Expect;

return Expect::structure([
    'persistent_services' => Expect::listOf('string')->default([
        'autoloader',
        'locator',
        'container',
        'config',
        'event',
        'cache',
        'lock',
        Dispatcher::class,
        ExceptionManager::class,
    ])->mergeDefaults(false),
    'reset_event_listeners'    => Expect::listOf('string')->default([]),
    'force_garbage_collection' => Expect::bool(true),
]);
