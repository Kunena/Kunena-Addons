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
 * Sends one webhook. The tests give the plugin a fake one.
 */
interface TransportInterface
{
    /**
     * Posts a body to an address which was checked already.
     *
     * @param   string    $url      The address.
     * @param   string    $body     The body (JSON).
     * @param   string[]  $headers  The headers, as "Name: value".
     * @param   array     $target   The checked address: scheme, host, port and the ip to connect to (UrlGuard::resolve()).
     * @param   int       $timeout  The most seconds the send may take.
     *
     * @return  int  The HTTP status of the answer.
     *
     * @throws  RuntimeException  No answer (timeout, refused connection, TLS error).
     */
    public function post(string $url, string $body, array $headers, array $target, int $timeout): int;
}
