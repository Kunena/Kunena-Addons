<?php

/**
 * Kunena Add-ons
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Addons\Tests\Support;

use RuntimeException;

/**
 * The files of the add-ons which the tests load or read.
 */
abstract class Addons
{
    public static function path(string $relative): string
    {
        return \dirname(__DIR__, 2) . '/' . ltrim($relative, '/');
    }

    public static function read(string $relative): string
    {
        $content = file_get_contents(self::path($relative));

        if ($content === false) {
            throw new RuntimeException('No file ' . $relative);
        }

        return str_replace("\r\n", "\n", $content);
    }
}
