<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\Security\Encryption\Handlers;

use BlitzPHP\Exceptions\EncryptionException;
use SensitiveParameter;
use SodiumException;

/**
 * Gestionnaire de chiffrement basé sur la librairie Sodium
 *
 * @property-read int         $blockSize
 * @property-read string|null $key
 *
 * @see https://github.com/jedisct1/libsodium/issues/392
 * @credit <a href="http://www.codeigniter.com">CodeIgniter 4.4 - \CodeIgniter\Encryption\Handlers\SodiumHandler</a>
 */
class SodiumHandler extends BaseHandler
{
    /**
     * Taille du bloc pour le message de remplissage.
     */
    protected int $blockSize = 16;

    /**
     * {@inheritDoc}
     */
    public function encrypt(#[SensitiveParameter] string $data, #[SensitiveParameter] array|string|null $params = null): string
    {
        $key       = $this->key;
        $blockSize = $this->blockSize;

        if ($params !== null) {
            if (is_array($params)) {
                $key       = $params['key'] ?? $key;
                $blockSize = $params['blockSize'] ?? $params['block_size'] ?? $blockSize;
            } else {
                $key = $params;
            }
        }

        if (! is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw EncryptionException::needsStarterKey();
        }
        
        if ($blockSize <= 0) {
            throw EncryptionException::encryptionFailed();
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $data  = sodium_pad($data, $blockSize);

        $ciphertext = $nonce . sodium_crypto_secretbox($data, $nonce, $key);

        sodium_memzero($data);
        sodium_memzero($key);

        return $ciphertext;
    }

    /**
     * {@inheritDoc}
     */
    public function decrypt(string $data, #[SensitiveParameter] array|string|null $params = null): string
    {
        $key       = $this->key;
        $blockSize = $this->blockSize;

        if ($params !== null) {
            if (is_array($params)) {
                $key       = $params['key'] ?? $key;
                $blockSize = $params['blockSize'] ?? $params['block_size'] ?? $blockSize;
            } else {
                $key = $params;
            }
        }

        if (! is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw EncryptionException::needsStarterKey();
        }

        if (mb_strlen($data, '8bit') < (SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES)) {
            throw EncryptionException::authenticationFailed();
        }

        $nonce      = self::substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = self::substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $data = sodium_crypto_secretbox_open($ciphertext, $nonce, $key);

        if ($data === false || $blockSize <= 0) {
            throw EncryptionException::authenticationFailed();
        }

        try {
            $data = sodium_unpad($data, $blockSize);
        } catch (SodiumException) {
            throw EncryptionException::authenticationFailed();
        }

        sodium_memzero($ciphertext);
        sodium_memzero($key);

        return $data;
    }
}
