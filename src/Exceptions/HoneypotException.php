<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Exceptions;

class HoneypotException extends ConfigException
{
    /**
     * Thrown when the template value of config is empty.
     */
    public static function noTemplate(): static
    {
        return new static(lang('Honeypot.noTemplate'), 500);
    }

    /**
     * Thrown when the name value of config is empty.
     */
    public static function noNameField(): static
    {
        return new static(lang('Honeypot.noNameField'), 500);
    }

    /**
     * Thrown when there are no data in the request of honeypot field.
     */
    public static function isBot(): static
    {
        return new static(lang('Honeypot.theClientIsABot'), 403);
    }
}
