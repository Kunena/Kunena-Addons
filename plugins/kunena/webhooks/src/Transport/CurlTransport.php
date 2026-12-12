<?php

/**
 * @package     Kunena.plg_kunena_webhooks
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Webhooks\Transport;

use RuntimeException;

\defined('_JEXEC') or die;

/**
 * Sends a webhook with cURL: to the checked address only (CURLOPT_RESOLVE), without following a redirect, with a short
 * timeout, and reading at most 64 KB of the answer.
 */
final class CurlTransport implements TransportInterface
{
    private const MAX_ANSWER = 65536;

    public function post(string $url, string $body, array $headers, array $target, int $timeout): int
    {
        if (!\function_exists('curl_init')) {
            throw new RuntimeException('cURL is not available');
        }

        $curl     = curl_init($url);
        $received = 0;
        $protocol = $target['scheme'] === 'http' ? 'http' : 'https';
        $ip       = str_contains($target['ip'], ':') ? '[' . $target['ip'] . ']' : $target['ip'];

        $options = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(2, max(1, $timeout)),
            CURLOPT_TIMEOUT        => max(1, $timeout),
            CURLOPT_NOSIGNAL       => true,
            CURLOPT_USERAGENT      => 'Kunena-Webhooks/1.0',
            CURLOPT_RESOLVE        => [$target['host'] . ':' . $target['port'] . ':' . $ip],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION  => static function ($handle, string $data) use (&$received): int {
                $received += \strlen($data);

                // Stop reading a long answer: only its status is used.
                return $received > self::MAX_ANSWER ? 0 : \strlen($data);
            },
        ];

        if (\defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = $protocol;
        } else {
            $options[CURLOPT_PROTOCOLS] = $protocol === 'http' ? CURLPROTO_HTTP : CURLPROTO_HTTPS;
        }

        curl_setopt_array($curl, $options);
        curl_exec($curl);

        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error  = curl_errno($curl);
        $text   = curl_error($curl);

        // A write stopped by the limit above is an answer all the same.
        if ($status === 0 || ($error !== 0 && $error !== CURLE_WRITE_ERROR)) {
            throw new RuntimeException($text !== '' ? $text : 'no answer');
        }

        return $status;
    }
}
