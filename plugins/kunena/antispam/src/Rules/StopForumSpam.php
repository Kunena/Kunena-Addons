<?php

/**
 * @package     Kunena.plg_kunena_antispam
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Antispam\Rules;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Http\Http;
use Throwable;

\defined('_JEXEC') or die;

/**
 * The lookup of an IP address and of the MD5 hash of an e-mail address in the StopForumSpam database.
 *
 * Only the IP address and the hash are sent (https://www.stopforumspam.com/usage). The answers are kept for a day in the table
 * #__kunena_antispam_sfs, under a SHA-256 of the value: neither the address nor the hash is stored. A lookup which fails (no
 * answer within the timeout, an error, an answer which cannot be read) gives null, is not cached, and its cause is in error().
 */
final class StopForumSpam
{
    /** The address of the API. */
    public const URL = 'https://api.stopforumspam.org/api';

    /** How long an answer is kept, in seconds. */
    public const CACHE_TIME = 86400;

    private string $error = '';

    /**
     * @param   DatabaseInterface  $db       The database, for the cache.
     * @param   Http               $http     The HTTP client (a fake transport in the tests).
     * @param   int                $timeout  The most seconds to wait for the answer.
     */
    public function __construct(private DatabaseInterface $db, private Http $http, private int $timeout = 3)
    {
    }

    /**
     * The highest confidence (0 to 100) that the IP address or the e-mail address is a spam source.
     *
     * @param   string  $ip     The IP address, or '' to not send it. A private or reserved address is not sent.
     * @param   string  $email  The e-mail address, or '' to not send it. Only its MD5 hash is sent.
     *
     * @return  float|null  0 when neither is listed (or nothing could be sent), null when the lookup failed.
     */
    public function confidence(string $ip, string $email): ?float
    {
        $this->error = '';
        $values      = [];

        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $values['ip'] = $ip;
        }

        $email = mb_strtolower(trim($email));

        if ($email !== '' && str_contains($email, '@')) {
            $values['emailhash'] = md5($email);
        }

        if (!$values) {
            return 0.0;
        }

        $confidence = 0.0;
        $missing    = [];

        foreach ($values as $type => $value) {
            $cached = $this->cached($type, $value);

            if ($cached === null) {
                $missing[$type] = $value;
            } else {
                $confidence = max($confidence, $cached);
            }
        }

        if (!$missing) {
            return $confidence;
        }

        $answers = $this->lookup($missing);

        if ($answers === null) {
            return null;
        }

        foreach ($answers as $type => $answer) {
            $this->store($type, $missing[$type], $answer);
            $confidence = max($confidence, $answer);
        }

        return $confidence;
    }

    /**
     * Why the last lookup failed, or ''.
     *
     * @return  string
     */
    public function error(): string
    {
        return $this->error;
    }

    /**
     * Ask the API.
     *
     * @param   array<string, string>  $values  'ip' and/or 'emailhash'.
     *
     * @return  array<string, float>|null  The confidence of each value, null when the lookup failed.
     */
    private function lookup(array $values): ?array
    {
        $url = self::URL . '?json&' . http_build_query($values);

        try {
            $response = $this->http->get($url, ['Accept' => 'application/json'], $this->timeout);
            $code     = (int) $response->getStatusCode();
            $body     = (string) $response->getBody();
        } catch (Throwable $e) {
            $this->error = 'request failed: ' . $e->getMessage();

            return null;
        }

        if ($code !== 200) {
            $this->error = 'HTTP status ' . $code;

            return null;
        }

        $data = json_decode($body, true);

        if (!\is_array($data) || (int) ($data['success'] ?? 0) !== 1) {
            $this->error = 'unexpected answer: ' . mb_substr(\is_array($data) ? (string) ($data['error'] ?? 'no success') : 'not JSON', 0, 100);

            return null;
        }

        $answers = [];

        foreach (array_keys($values) as $type) {
            $item = $data[$type] ?? null;

            if (!\is_array($item)) {
                $this->error = 'unexpected answer: no ' . $type;

                return null;
            }

            $answers[$type] = (int) ($item['appears'] ?? 0) > 0 ? min(100.0, max(0.0, (float) ($item['confidence'] ?? 0))) : 0.0;
        }

        return $answers;
    }

    /**
     * The key of a value in the cache: neither the address nor the hash is stored.
     */
    private static function key(string $type, string $value): string
    {
        return hash('sha256', $type . ':' . $value);
    }

    /**
     * The answer kept for a value, if it is younger than a day.
     */
    private function cached(string $type, string $value): ?float
    {
        $key   = self::key($type, $value);
        $since = time() - self::CACHE_TIME;
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('confidence'))
            ->from($this->db->quoteName('#__kunena_antispam_sfs'))
            ->where($this->db->quoteName('lookup') . ' = :lookup')
            ->where($this->db->quoteName('checked') . ' > :since')
            ->bind(':lookup', $key)
            ->bind(':since', $since, ParameterType::INTEGER);

        try {
            $result = $this->db->setQuery($query)->loadResult();
        } catch (Throwable $e) {
            return null;
        }

        return $result === null ? null : (float) $result;
    }

    /**
     * Keep an answer for a day, and forget those older than a day.
     */
    private function store(string $type, string $value, float $confidence): void
    {
        $key   = self::key($type, $value);
        $now   = time();
        $since = $now - self::CACHE_TIME;

        try {
            $delete = $this->db->createQuery()
                ->delete($this->db->quoteName('#__kunena_antispam_sfs'))
                ->where('(' . $this->db->quoteName('lookup') . ' = :lookup OR ' . $this->db->quoteName('checked') . ' <= :since)')
                ->bind(':lookup', $key)
                ->bind(':since', $since, ParameterType::INTEGER);
            $this->db->setQuery($delete)->execute();

            $row = (object) ['lookup' => $key, 'confidence' => $confidence, 'checked' => $now];
            $this->db->insertObject('#__kunena_antispam_sfs', $row);
        } catch (Throwable $e) {
            // A cache which cannot be written only costs another lookup.
        }
    }
}
