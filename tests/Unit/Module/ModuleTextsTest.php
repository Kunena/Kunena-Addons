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

namespace Kunena\Addons\Tests\Unit\Module;

use FilesystemIterator;
use Kunena\Addons\Tests\Support\Addons;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The texts of the forum which the modules use are in its language files: the lock of a closed topic had the name of the key
 * (COM_KUNENA_GEN_LOCKED_TOPIC) as its title.
 */
class ModuleTextsTest extends TestCase
{
    public function testTheTextsOfTheForumExist(): void
    {
        $kunena = rtrim((string) getenv('KUNENA_CHECKOUT'), '/\\') ?: \dirname(Addons::path('.'), 2) . '/kunena';
        $known  = '';

        foreach (['src/site/language/en-GB', 'src/admin/language/en-GB'] as $folder) {
            foreach (glob("$kunena/$folder/*.ini") as $file) {
                $known .= "\n" . file_get_contents($file);
            }
        }

        $this->assertStringContainsString("\nCOM_KUNENA_", $known, 'The language files of the forum.');
        $missing = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Addons::path('modules'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/Text::(?:_|sprintf|plural)\(\s*'(COM_KUNENA_[A-Z0-9_]*[A-Z0-9])'/", (string) file_get_contents((string) $file), $keys);

            foreach ($keys[1] as $key) {
                if (!preg_match('/^' . $key . '(_\d+|_MORE|_OTHER)?\s*=/m', $known)) {
                    $missing[$key] = $key . ' (' . $file->getFilename() . ')';
                }
            }
        }

        $this->assertSame([], array_values($missing));
    }
}
