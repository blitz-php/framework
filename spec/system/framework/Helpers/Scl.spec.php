<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use function Kahlan\expect;

describe('Helpers / scl.php', function (): void {
    beforeAll(function (): void {
        helper('scl');
    });

    it('Gère scl_generateKeys avec tous les types', function (): void {
        expect(strlen(scl_generateKeys(12, 0)))->toBe(12);
        expect(scl_generateKeys(10, 1))->toMatch('/^[a-z]{10}$/');
        expect(scl_generateKeys(10, 2))->toMatch('/^[A-Z]{10}$/');
        expect(scl_generateKeys(10, 3))->toMatch('/^[0-9]{10}$/');
        expect(scl_generateKeys(10, 4))->toMatch('/^[a-zA-Z]{10}$/');
        expect(scl_generateKeys(10, 5))->toMatch('/^[0-9a-z]{10}$/');
        expect(scl_generateKeys(10, 6))->toMatch('/^[0-9A-Z]{10}$/');
        expect(strlen(scl_generateKeys(1, 0)))->toBe(8);
    });

    it('Gère scl_date et scl_translate_date', function (): void {
        expect(scl_date('2020-05-10 12:00:00', 'Y-m-d', false))->toBe('2020-05-10');
        expect(scl_date('2020-05-10 12:00:00', 'D, d M Y', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 5), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 30), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 300), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 7200), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 86400), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() - 172800), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() + 600), 'Y-m-d', true))->toBeA('string');
        expect(scl_date(date('Y-m-d H:i:s', time() + 7200), 'Y-m-d', true))->toBeA('string');

        expect(scl_translate_date('Now', 'fr'))->toBe('Maintenant');
        expect(scl_translate_date('There is 5 days', 'fr'))->toContain('Il y a 5 jours');
        expect(scl_translate_date('Yesterday at 10h', 'fr'))->toContain('Hier à');
        expect(scl_translate_date('In 2 hours', 'fr'))->toContain('Dans 2 heures');
        expect(scl_translate_date('Monday January Tuesday February', 'fr'))->toContain('Lundi');
        expect(scl_translate_date('Wednesday Thursday Friday Saturday Sunday', 'fr'))->toContain('Dimanche');
        expect(scl_translate_date('March April May June July August September October November December', 'fr'))->toContain('Décembre');
        expect(scl_translate_date('Now', 'en'))->toBe('Now');
    });

    it('Gère scl_hash, scl_cypher et scl_crypt', function (): void {
        expect(strlen(scl_hash('secret')))->toBe(128);
        expect(strlen(scl_hash('secret', 10)))->toBe(50);
        expect(strlen(scl_hash('secret', 500)))->toBe(200);

        $enc = scl_cypher('Hello123!', 'encrypt');
        expect($enc)->not->toBe('Hello123!');
        expect(scl_cypher($enc, 'decrypt'))->toBe('Hello123!');
        expect(scl_cypher('abc', 'encrypt', 2))->toBeA('string');

        $crypted = scl_crypt('secret message', 'mykey', 'encrypt');
        expect($crypted)->not->toBe('secret message');
        expect(scl_crypt($crypted, 'mykey', 'decrypt'))->toBe('secret message');
    });

    it('Gère scl_truncate, scl_shortenStr, scl_cleaner, scl_byte2size', function (): void {
        expect(scl_truncate('Hello World', 5, true))->toBe('Hello...');
        expect(scl_truncate('Hello', 10, true))->toBe('Hello');
        expect(scl_shortenStr("J'aime le PHP et j'ose croire que cette fonction vous sera utile", 24))->toContain('...');
        expect(scl_shortenStr('short', 10))->toBe('short');

        $str = '  <b>hi</b>  ';
        expect(scl_cleaner($str))->toBe('&lt;b&gt;hi&lt;/b&gt;');
        $arr = ['a' => '  x  ', 'b' => ['c' => '  y  ']];
        expect(scl_cleaner($arr))->toBe(['a' => 'x', 'b' => ['c' => 'y']]);

        expect(scl_byte2size(1024))->toBe('1 KB');
        expect(scl_byte2size(1048576))->toBe('1 MB');
    });

    it('Gère scl_moveSpecialChar, scl_moveDuplicateChar, scl_splitInt, scl_getTags, scl_int2letter, scl_include et scl_debug', function (): void {
        expect(scl_moveSpecialChar('Café & Thé!!'))->toBe('cafe-the');
        expect(scl_moveSpecialChar('Café', true, false))->toBe('Cafe');
        expect(scl_moveDuplicateChar('helloooo!!!'))->toBe('hello!!!');
        expect(scl_splitInt(1234567))->toBe('1 234 567');
        expect(scl_splitInt(12345.67, 3, ','))->toBe('12,345.67');
        expect(scl_splitInt('abc'))->toBeNull();
        expect(scl_int2letter(0))->toBeA('string');
        expect(scl_int2letter(1))->toBeA('string');
        expect(scl_int2letter(15))->toBeA('string');
        expect(scl_int2letter(42))->toBeA('string');
        expect(scl_int2letter(75))->toBeA('string');
        expect(scl_int2letter(91))->toBeA('string');
        expect(scl_int2letter(123))->toBeA('string');
        expect(scl_int2letter(1500))->toBeA('string');
        expect(scl_int2letter(2000000))->toBeA('string');
        expect(scl_int2letter(12.34))->toBeA('string');

        $banFile = tempnam(sys_get_temp_dir(), 'scl_ban_');
        file_put_contents($banFile, "le\nla\n");
        $tags = scl_getTags('PHP framework PHP BlitzPHP framework rapid development PHP BlitzPHP', 5, false, $banFile);
        $tagsRelief = scl_getTags('PHP framework PHP BlitzPHP framework rapid development PHP BlitzPHP', 5, true, $banFile);
        @unlink($banFile);
        expect($tags)->toBeA('string');
        expect($tagsRelief)->toContain('<span');

        $tmp = tempnam(sys_get_temp_dir(), 'scl_');
        file_put_contents($tmp, '<?php echo "inc:" . ($val ?? "");');
        ob_start();
        scl_include($tmp, ['val' => 'ok']);
        $incOut = ob_get_clean();
        @unlink($tmp);
        expect($incOut)->toBe('inc:ok');

        ob_start();
        scl_debug('abc', false);
        scl_debug(['k' => 'v', 'b' => true, 'n' => null, 'nested' => ['x' => 1]], true);
        $dbgOut = ob_get_clean();
        expect($dbgOut)->toContain('String');
    });
});
