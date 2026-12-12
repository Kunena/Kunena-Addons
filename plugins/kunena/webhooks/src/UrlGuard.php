<?php

/**
 * @package     Kunena.plg_kunena_webhooks
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Webhooks;

use InvalidArgumentException;

\defined('_JEXEC') or die;

/**
 * The check of the address of a webhook: https only, no user or password in it, and no local, private or reserved address,
 * unless the option of the plugin allows those (then also http, for those addresses only).
 *
 * The check of the form (syntax()) reads the address only. The check before a send (resolve()) also resolves the name and
 * checks every address it has; the send then goes to the address which was checked (CURLOPT_RESOLVE), so a name which
 * changes its address in the meantime (DNS rebinding) cannot lead it into the local network.
 */
final class UrlGuard
{
    /** The names which are local by their name. */
    private const LOCAL_SUFFIXES = ['.localhost', '.local', '.internal', '.lan', '.home.arpa', '.intranet', '.corp'];

    /** The ranges which are no public internet address, besides those of PHP's filter (private and reserved ranges). */
    private const BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
        '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /**
     * The error of an address, read without resolving it, or null when it is good.
     *
     * @param   string  $url           The address.
     * @param   bool    $allowPrivate  Local and private addresses are allowed (and http for them).
     *
     * @return  string|null  The error: scheme, credentials, host, private; null when good.
     */
    public static function syntax(string $url, bool $allowPrivate): ?string
    {
        $parts = self::parse($url);

        if ($parts === null) {
            return 'host';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'credentials';
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host   = $parts['host'];
        $local  = self::isLocalName($host) || (self::isIp($host) && !self::isPublicIp($host));

        if ($scheme !== 'https' && !($scheme === 'http' && $allowPrivate)) {
            return 'scheme';
        }

        if ($local && !$allowPrivate) {
            return 'private';
        }

        // http only for an address which is local by itself: a name of the internet could be anywhere.
        if ($scheme === 'http' && !$local && self::isIp($host)) {
            return 'scheme';
        }

        return null;
    }

    /**
     * Checks an address before a send and gives what the send needs: the host, the port and the address to connect to.
     *
     * @param   string         $url           The address.
     * @param   bool           $allowPrivate  Local and private addresses are allowed (and http for them).
     * @param   callable|null  $resolver      fn (string $host): string[] the addresses of a name (the tests).
     *
     * @return  array{scheme: string, host: string, port: int, ip: string}
     *
     * @throws  InvalidArgumentException  The address is refused: the message says why (scheme, credentials, host, resolve,
     *                                     private).
     */
    public static function resolve(string $url, bool $allowPrivate, ?callable $resolver = null): array
    {
        $error = self::syntax($url, $allowPrivate);

        if ($error !== null) {
            throw new InvalidArgumentException($error);
        }

        $parts  = self::parse($url);
        $scheme = strtolower($parts['scheme']);
        $host   = $parts['host'];
        $port   = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $ips = self::isIp($host) ? [$host] : ($resolver ?? [self::class, 'lookup'])($host);
        $ips = array_values(array_filter(array_map('strval', (array) $ips), [self::class, 'isIp']));

        if (!$ips) {
            throw new InvalidArgumentException('resolve');
        }

        foreach ($ips as $ip) {
            $public = self::isPublicIp($ip);

            if (!$public && !$allowPrivate) {
                throw new InvalidArgumentException('private');
            }

            // http goes to a local address only.
            if ($public && $scheme === 'http') {
                throw new InvalidArgumentException('scheme');
            }
        }

        return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    /**
     * Whether an IP address is a public internet address.
     */
    public static function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $binary = inet_pton($ip);

        if ($binary === false) {
            return false;
        }

        // An IPv4 address inside IPv6 (mapped, NAT64, 6to4) counts as that IPv4 address as well.
        if (\strlen($binary) === 16) {
            $prefix = substr($binary, 0, 12);

            if ($prefix === str_repeat("\0", 10) . "\xff\xff" || $prefix === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
                return false;
            }
        }

        foreach (self::BLOCKED_RANGES as $range) {
            if (self::inRange($binary, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The addresses of a name (IPv4 and IPv6).
     *
     * @return  string[]
     */
    public static function lookup(string $host): array
    {
        $ips = @gethostbynamel($host) ?: [];

        if (\function_exists('dns_get_record')) {
            foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }

    private static function parse(string $url): ?array
    {
        $url = trim($url);

        if ($url === '' || \strlen($url) > 2048 || preg_match('/[\s\x00-\x1f\x7f\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (!\is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $parts['host'] = strtolower(rtrim(trim($parts['host'], '[]'), '.'));

        if ($parts['host'] === '' || (!self::isIp($parts['host']) && !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $parts['host']))) {
            return null;
        }

        return $parts;
    }

    private static function isIp(string $host): bool
    {
        return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
    }

    private static function isLocalName(string $host): bool
    {
        if ($host === 'localhost' || !str_contains($host, '.') && !self::isIp($host)) {
            return true;
        }

        foreach (self::LOCAL_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private static function inRange(string $binary, string $range): bool
    {
        [$subnet, $bits] = explode('/', $range);
        $subnet          = inet_pton($subnet);

        if ($subnet === false || \strlen($subnet) !== \strlen($binary)) {
            return false;
        }

        $bits  = (int) $bits;
        $bytes = intdiv($bits, 8);

        if (strncmp($binary, $subnet, $bytes) !== 0) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xff << (8 - $rest)) & 0xff;

        return (\ord($binary[$bytes]) & $mask) === (\ord($subnet[$bytes]) & $mask);
    }
}
