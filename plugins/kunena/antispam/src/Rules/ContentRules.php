<?php

/**
 * @package     Kunena.plg_kunena_antispam
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Antispam\Rules;

\defined('_JEXEC') or die;

/**
 * The checks of the text of a post: its links and its banned words. No database, no network: plain functions of the text.
 */
final class ContentRules
{
    /** The most banned words or phrases which are read from the list. */
    private const MAX_WORDS = 500;

    /**
     * The links of a text (BBCode or plain), each one once, without those to an allowed domain.
     *
     * Counted: http, https and ftp addresses, addresses which start with www., and the targets of [url=...] and [img]...[/img]
     * (also without a scheme). The same address written twice ([url=x]x[/url]) is one link.
     *
     * @param   string    $text     The text of the post (BBCode).
     * @param   string[]  $allowed  The allowed domains, lower case: a link to one of them or to a subdomain is not counted.
     *
     * @return  string[]  The links which count, lower case.
     */
    public static function links(string $text, array $allowed = []): array
    {
        $found = [];

        if (preg_match_all('~\b(?:https?|ftp)://[^\s\[\]<>"\']+|(?<![\w.@/-])www\.[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+[^\s\[\]<>"\']*~iu', $text, $matches)) {
            $found = $matches[0];
        }

        // Targets of [url=...] and [img]...[/img] which have no scheme (example.com/page).
        if (preg_match_all('~\[url=["\']?([^\]"\'\s]+)~iu', $text, $matches)) {
            $found = array_merge($found, $matches[1]);
        }

        if (preg_match_all('~\[(?:url|img)(?:\s[^\]]*)?\]\s*([^\[\s]+)\s*\[/(?:url|img)\]~iu', $text, $matches)) {
            $found = array_merge($found, $matches[1]);
        }

        $links = [];

        foreach ($found as $link) {
            $link = mb_strtolower(rtrim($link, '.,;:!?)\'"'));

            if ($link === '' || str_starts_with($link, 'mailto:') || str_starts_with($link, '#') || str_starts_with($link, '/')) {
                continue;
            }

            $withScheme = preg_match('~^[a-z][a-z0-9+.-]*://~', $link) ? $link : 'http://' . $link;
            $host       = (string) parse_url($withScheme, PHP_URL_HOST);

            // Not an address (a word between [url] tags without a dot).
            if ($host === '' || !str_contains($host, '.')) {
                continue;
            }

            if (self::isAllowedHost($host, $allowed)) {
                continue;
            }

            $links[preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $link)] = true;
        }

        return array_keys($links);
    }

    /**
     * Whether a host is one of the allowed domains or a subdomain of one.
     *
     * @param   string    $host     The host, lower case.
     * @param   string[]  $allowed  The allowed domains, lower case.
     *
     * @return  bool
     */
    public static function isAllowedHost(string $host, array $allowed): bool
    {
        $host = preg_replace('~^www\.~', '', rtrim($host, '.'));

        foreach ($allowed as $domain) {
            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.' . $domain))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The domains of the allow-list option: one per line or separated by commas, without scheme, path or www.
     *
     * @param   string  $list  The option.
     *
     * @return  string[]
     */
    public static function domains(string $list): array
    {
        $domains = [];

        foreach (preg_split('~[\s,]+~', mb_strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $domain) {
            $domain = preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $domain);
            $domain = preg_replace('~^www\.~', '', explode('/', $domain)[0]);
            $domain = trim($domain, '.');

            if ($domain !== '') {
                $domains[$domain] = true;
            }
        }

        return array_keys($domains);
    }

    /**
     * The banned words and phrases of the option: one per line, empty lines skipped.
     *
     * @param   string  $list  The option.
     *
     * @return  string[]
     */
    public static function words(string $list): array
    {
        $words = [];

        foreach (preg_split('~\R~u', $list) as $line) {
            $line = trim(preg_replace('~\s+~u', ' ', $line));

            if ($line !== '') {
                $words[mb_strtolower($line)] = true;
            }
        }

        return \array_slice(array_keys($words), 0, self::MAX_WORDS);
    }

    /**
     * The banned words or phrases which a text holds, as whole words: "spam" is found in "Spam!" but not in "spammer". The case and
     * the spaces between the words of a phrase do not matter.
     *
     * @param   string    $text   The subject and the text of the post.
     * @param   string[]  $words  The banned words and phrases (from words()).
     *
     * @return  string[]  The words found.
     */
    public static function bannedWords(string $text, array $words): array
    {
        $found = [];

        foreach ($words as $word) {
            $pattern = str_replace(' ', '\s+', preg_quote($word, '~'));

            if (preg_match('~(?<![\p{L}\p{N}])' . $pattern . '(?![\p{L}\p{N}])~iu', $text)) {
                $found[] = $word;
            }
        }

        return $found;
    }
}
