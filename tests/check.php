<?php

/**
 * The checks of the add-ons. They need only PHP, no Composer and no Joomla: php tests/check.php
 *
 * - every PHP file can be compiled and every XML file can be read,
 * - the manifest of an add-on names exactly the files which are there,
 * - every language has the texts of the English files, with the same values (%s), variables ({name}) and closed tags,
 * - every text which the code of an add-on uses is in its English files.
 *
 * @package         Kunena.Addons
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

$root   = str_replace('\\', '/', $argv[1] ?? \dirname(__DIR__));
$errors    = [];
$languages = [];
$counts = ['add-ons' => 0, 'PHP files' => 0, 'XML files' => 0, 'language files' => 0, 'texts' => 0];
$error  = static function (string $file, string $message) use (&$errors, $root): void {
    $errors[] = str_replace($root . '/', '', $file) . ': ' . $message;
};

$files = static function (string $folder): array {
    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $found[] = str_replace('\\', '/', (string) $file);
    }

    sort($found);

    return $found;
};

$placeholders = static function (string $text): array {
    preg_match_all('/%(?:(\d+)\$)?[-+0]*\d*(?:\.\d+)?([a-zA-Z%])/', $text, $matches, PREG_SET_ORDER);
    $found = [];
    $next  = 0;

    foreach ($matches as [, $number, $type]) {
        if ($type !== '%') {
            $found[$number === '' ? ++$next : (int) $number] = $type;
        }
    }

    ksort($found);

    return $found;
};

$variables = static function (string $text): array {
    preg_match_all('/\{[^{}\s][^{}]*\}/u', $text, $matches);
    $found = array_unique($matches[0]);
    sort($found);

    return $found;
};

$tagsClosed = static function (string $text): bool {
    preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9]*)(?=[\s>/])#', $text, $matches, PREG_SET_ORDER);
    $open = [];

    foreach ($matches as [, $close, $tag]) {
        if (!\in_array(strtolower($tag), ['br', 'hr', 'img', 'input'], true)) {
            $open[strtolower($tag)] = ($open[strtolower($tag)] ?? 0) + ($close === '' ? 1 : -1);
        }
    }

    return array_filter($open) === [] && !preg_match('#</(?![a-zA-Z][a-zA-Z0-9]*>)#', $text);
};

// The texts of a language file by key. A line which Joomla cannot read breaks the whole file, so each line is checked on its own.
$texts = static function (string $file) use ($error, &$counts): array {
    $counts['language files']++;
    $content = (string) file_get_contents($file);
    $found   = [];

    if (str_contains($content, "\r")) {
        $error($file, 'Windows line endings');
    }

    if (!mb_check_encoding($content, 'UTF-8') || str_starts_with($content, "\u{FEFF}")) {
        $error($file, 'not UTF-8 without a byte order mark');
    }

    foreach (explode("\n", $content) as $number => $line) {
        if (preg_match('/^\s*(;.*)?$/', $line)) {
            continue;
        }

        if (!preg_match('/^\s*([A-Z][A-Z0-9_.\-]*)\s*=\s*"((?:[^"\\\\]|\\\\.)*)"\s*$/', $line, $m)) {
            $error($file . ':' . ($number + 1), 'no readable text: ' . trim($line));
        } elseif (isset($found[$m[1]])) {
            $error($file . ':' . ($number + 1), $m[1] . ' is there twice');
        } elseif (str_contains($m[2], '_QQ_')) {
            $error($file . ':' . ($number + 1), $m[1] . ' uses "_QQ_": Joomla 6 shows it');
        } else {
            $found[$m[1]] = $m[2];
        }
    }

    return $found;
};

$addons = array_merge(glob($root . '/modules/*', GLOB_ONLYDIR), glob($root . '/plugins/*/*', GLOB_ONLYDIR));

foreach ($addons as $addon) {
    $counts['add-ons']++;
    $name     = basename($addon);
    $manifest = $addon . (str_contains($addon, '/modules/') ? '/mod_' : '/') . $name . '.xml';
    $code     = '';

    foreach ($files($addon) as $file) {
        if (str_starts_with($file, $addon . '/build/')) {
            continue;
        }

        if (str_ends_with($file, '.php')) {
            $counts['PHP files']++;
            $source = (string) file_get_contents($file);
            $code  .= $source;

            try {
                token_get_all($source, TOKEN_PARSE);
            } catch (ParseError $e) {
                $error($file . ':' . $e->getLine(), $e->getMessage());
            }
        } elseif (str_ends_with($file, '.xml')) {
            $counts['XML files']++;
            $code .= file_get_contents($file);
            libxml_use_internal_errors(true);

            if (simplexml_load_file($file) === false) {
                $error($file, trim(libxml_get_last_error()->message ?? 'not readable'));
                libxml_clear_errors();
            }
        }
    }

    if (!is_file($manifest)) {
        $error($addon, 'no manifest ' . basename($manifest));
        continue;
    }

    // The files which the manifest names, and the files which it forgets.
    $xml = simplexml_load_file($manifest);

    if ($xml === false) {
        continue;
    }

    $named = [];

    foreach ($xml->xpath('/extension/files | /extension/media | /extension/languages | /extension/administration/languages') as $list) {
        $folder = trim((string) $list['folder']);

        foreach ($list->xpath('filename | folder | file | language') as $item) {
            $path    = ($folder === '' ? '' : $folder . '/') . trim((string) $item);
            $named[] = $path;

            if (!file_exists($addon . '/' . $path)) {
                $error($manifest, 'names ' . $path . ', which is not there');
            }
        }
    }

    foreach ($files($addon) as $file) {
        $path = substr($file, \strlen($addon) + 1);

        if (str_starts_with($path, 'build/') || $file === $manifest || preg_match('/^(README|COPYRIGHT|LICENSE|CHANGELOG)/i', $path)) {
            continue;
        }

        foreach ($named as $item) {
            if ($path === $item || str_starts_with($path, $item . '/')) {
                continue 2;
            }
        }

        if ($path !== trim((string) $xml->scriptfile)) {
            $error($manifest, 'does not name ' . $path);
        }
    }

    // The languages.
    $known             = [];
    $languages[$addon] = array_map('basename', glob($addon . '/language/*', GLOB_ONLYDIR));

    foreach (glob($addon . '/language/en-GB/*.ini') as $englishFile) {
        $english = $texts($englishFile);
        $known  += $english;

        foreach (glob($addon . '/language/*', GLOB_ONLYDIR) as $folder) {
            $language = basename($folder);

            if ($language === 'en-GB') {
                continue;
            }

            $file = $folder . '/' . str_replace('en-GB', $language, basename($englishFile));

            if (!is_file($file)) {
                $error($file, 'missing');
                continue;
            }

            $translation = $texts($file);

            foreach (array_keys(array_diff_key($translation, $english)) as $key) {
                $error($file, $key . ' is not in the English file');
            }

            foreach ($english as $key => $text) {
                $counts['texts']++;

                if (!isset($translation[$key])) {
                    $error($file, $key . ' is missing');
                    continue;
                }

                $from = $placeholders($text);
                $to   = $placeholders($translation[$key]);

                if (str_ends_with($key, '_1')) {
                    // The text for one may leave the number out ("a reply"), or have it where English does not: Russian uses it for 21 too.
                    foreach (preg_grep('/^' . substr($key, 0, -1) . '(\d+|MORE|OTHER)$|^' . substr($key, 0, -2) . '$/', array_keys($english)) as $plural) {
                        $from += $placeholders($english[$plural]);
                    }

                    $to += $from;
                    ksort($from);
                    ksort($to);
                }

                if ($from !== $to) {
                    $error($file, $key . ' does not have the values of the English text');
                }

                if ($variables($text) !== $variables($translation[$key])) {
                    $error($file, $key . ' does not have the variables of the English text');
                }

                if (!$tagsClosed($translation[$key])) {
                    $error($file, $key . ' has a tag which is not closed');
                }
            }
        }
    }

    // The texts of the code.
    $prefix = strtoupper(str_contains($addon, '/modules/') ? 'MOD_' . $name : 'PLG_' . basename(\dirname($addon)) . '_' . $name);
    preg_match_all('/(?<=[\'">])' . $prefix . '_[A-Z0-9_]+(?=[\'"<])/', $code, $matches);

    foreach (array_unique($matches[0]) as $key) {
        // The start of a key is fine: a plural gets its number behind it, a task _TITLE and _DESC.
        if (!isset($known[$key]) && preg_grep('/^' . rtrim($key, '_') . '_/', array_keys($known)) === []) {
            $error($addon, $key . ' is used in the code, but is in no English file');
        }
    }
}

// All add-ons have the same languages.
$all = array_unique(array_merge(...array_values($languages)));

foreach ($languages as $addon => $own) {
    foreach (array_diff($all, $own) as $language) {
        $error($addon, 'has no ' . $language . ', which another add-on has');
    }
}

foreach ($errors as $message) {
    echo $message, "\n";
}

$summary = implode(', ', array_map(static fn (string $what, int $count): string => $count . ' ' . $what, array_keys($counts), $counts));
echo $summary, ': ', $errors === [] ? 'no errors' : \count($errors) . ' errors', "\n";

// A wrong folder must not look like a success.
exit($errors === [] && $counts['texts'] > 1000 ? 0 : 1);
