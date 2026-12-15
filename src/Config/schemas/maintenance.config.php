<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Maintenance\Handlers\CacheHandler;
use BlitzPHP\Maintenance\Handlers\FileHandler;
use Nette\Schema\Expect;

return Expect::structure([
    'handler'        => Expect::string(env('maintenance.handler', 'file')),
    'path'           => Expect::string(FRAMEWORK_STORAGE_PATH . 'down'),
    'cache_key'      => Expect::string('blitz_framework_maintenance_mode'),
    'except'         => Expect::listOf('string')->default([])->mergeDefaults(false),
    'valid_handlers' => Expect::arrayOf('string', 'string')->default([
        'file'  => FileHandler::class,
        'cache' => CacheHandler::class,
    ]),
]);
