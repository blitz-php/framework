<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

// Format language settings
return [
    'invalidFormatter'      => '"{0}" is not a valid Formatter class.',
    'invalidJSON'           => 'Failed to parse json string, error: "{0}".',
    'invalidXml'            => 'Failed to parse xml string, error: "{0}".',
    'invalidCsv'            => 'Failed to parse csv string, error: "{0}".',
    'invalidMime'           => 'No Formatter defined for mime type: "{0}".',
    'missingExtension'      => 'The SimpleXML extension is required to format XML.',
    'missingExtensionNamed' => 'The "{0}" extension is required for this formatter.',
    'circularReference'     => 'Circular reference detected while normalizing "{0}".',
    'maxDepthExceeded'      => 'Maximum normalization depth of {0} exceeded.',
    'unsupportedType'       => 'Cannot normalize unsupported type "{0}".',
    'encodingFailed'        => 'Failed to encode data as "{0}", error: "{1}".',
];
