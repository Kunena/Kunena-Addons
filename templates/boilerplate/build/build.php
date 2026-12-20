<?php

/**
 * Makes the installable zip of the template: packages/kunena_template_boilerplate-<version>.zip of the add-ons, with the folder of the template at
 * its root (Kunena > Templates > New Template installs it). Run: php build/build.php
 *
 * @copyright  Copyright (C) 2008 - 2026 Kunena Team. All rights reserved.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU/GPL
 */

$root     = \dirname(__DIR__);
$folder   = basename($root);
$manifest = simplexml_load_file($root . '/config/template.xml');
$version  = (string) $manifest->version;
$packages = \dirname($root, 2) . '/packages';
$target   = "{$packages}/kunena_template_{$folder}-{$version}.zip";

if (!is_dir($packages)) {
    mkdir($packages, 0755, true);
}

$zip = new ZipArchive();

if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot write $target\n");
    exit(1);
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));

    // Not the build itself.
    if (str_starts_with($relative, 'build/')) {
        continue;
    }

    $zip->addFile($file->getPathname(), $folder . '/' . $relative);
}

$zip->close();

echo "$target\n";
