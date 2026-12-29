<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Formatter\Formatter;
use Nette\Schema\Expect;

return Expect::structure([
    'default'    => Expect::string('json'),
    'formatters' => Expect::array()->default(Formatter::DEFAULT_FORMATTERS),
    'options'    => Expect::array()->default([]),
])->otherItems();
