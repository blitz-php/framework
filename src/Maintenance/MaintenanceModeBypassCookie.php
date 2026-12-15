<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Maintenance;

use BlitzPHP\Session\Cookie\Cookie;

/**
 * Gère la création et la validation du cookie signé permettant de contourner le mode maintenance.
 */
class MaintenanceModeBypassCookie
{
    /**
     * Nom du cookie de contournement.
     */
    public const COOKIE_NAME = 'blitz_maintenance';

    /**
     * Crée un cookie de contournement signé par HMAC-SHA256.
     */
    public static function create(string $secret, int $ttl = 43200): Cookie
    {
        $expiresAt = time() + max(60, $ttl);
        $payload   = base64_encode(json_encode([
            'expires_at' => $expiresAt,
            'mac'        => hash_hmac('sha256', (string) $expiresAt, $secret),
        ], JSON_THROW_ON_ERROR));

        return Cookie::create(self::COOKIE_NAME, $payload, [
            'expires'  => $expiresAt,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Vérifie si la valeur de cookie fournie est authentique et toujours valide.
     */
    public static function isValid(string $cookieValue, string $secret): bool
    {
        if ($cookieValue === '' || $secret === '') {
            return false;
        }

        $decodedJson = base64_decode($cookieValue, true);
        if (! is_string($decodedJson) || $decodedJson === '') {
            return false;
        }

        $payload = json_decode($decodedJson, true);
        if (! is_array($payload) || ! isset($payload['expires_at'], $payload['mac'])) {
            return false;
        }

        $expiresAt = $payload['expires_at'];
        if (! is_int($expiresAt) && ! ctype_digit((string) $expiresAt)) {
            return false;
        }

        $expiresAt = (int) $expiresAt;
        if ($expiresAt <= time()) {
            return false;
        }

        $expectedMac = hash_hmac('sha256', (string) $expiresAt, $secret);

        return hash_equals($expectedMac, (string) $payload['mac']);
    }
}
