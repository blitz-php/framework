<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Contracts\Lock;

use RuntimeException;

/**
 * Exception levée lorsqu'aucun emplacement du limiteur de concurrence n'a pu être obtenu à temps.
 */
class LimiterTimeoutException extends RuntimeException
{
}
