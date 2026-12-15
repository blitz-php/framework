<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Lock\Handlers\ArrayHandler;
use BlitzPHP\Lock\Handlers\FileHandler;
use BlitzPHP\Lock\Handlers\MemcachedHandler;
use BlitzPHP\Lock\Handlers\NullHandler;
use BlitzPHP\Lock\Handlers\RedisHandler;
use Nette\Schema\Expect;

return Expect::structure([
    'handler'          => Expect::string(env('lock.handler', 'file')),
    'fallback_handler' => Expect::string('null'),
    'prefix'           => Expect::string(env('lock.prefix', config('app.name', 'blitz_app') . '_lock_')),
    'ttl'              => Expect::int(env('lock.ttl', 300)),

    'file' => Expect::structure([
        'path' => Expect::string(storage_path('framework/locks')),
        'mode' => Expect::int(0640),
    ]),

    'memcached' => Expect::structure([
        'host'       => Expect::string((string) env('memcached.host', '127.0.0.1')),
        'port'       => Expect::int((int) env('memcached.port', 11211)),
        'servers'    => Expect::listOf(Expect::array())->default([]),
        'persistent' => Expect::anyOf(Expect::string(), Expect::bool())->default(false),
    ]),

    'redis' => Expect::structure([
        'host'        => Expect::string((string) env('redis.host', '127.0.0.1')),
        'password'    => Expect::anyOf(Expect::string(), Expect::bool(), Expect::null())->default(env('redis.password', false)),
        'port'        => Expect::int((int) env('redis.port', 6379)),
        'timeout'     => Expect::anyOf(Expect::int(), Expect::float())->default(0),
        'readTimeout' => Expect::anyOf(Expect::int(), Expect::float())->default(0),
        'database'    => Expect::int((int) env('redis.database', 0)),
        'persistent'  => Expect::bool(true),
        'nodes'       => Expect::listOf('string')->default([]),
        'clusterName' => Expect::string()->nullable()->default(null),
        'failover'    => Expect::anyOf(Expect::string(), Expect::int(), Expect::null())->default(null),
        'tls'         => Expect::bool(false),
    ]),

    'valid_handlers' => Expect::arrayOf('string', 'string')->default([
        'array'     => ArrayHandler::class,
        'file'      => FileHandler::class,
        'memcached' => MemcachedHandler::class,
        'null'      => NullHandler::class,
        'redis'     => RedisHandler::class,
    ]),
]);
