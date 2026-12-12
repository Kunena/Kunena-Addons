<?php

/**
 * @package     Kunena.plg_kunena_webhooks
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Webhooks;

\defined('_JEXEC') or die;

/**
 * The body of a webhook in the format of its chat: Discord, Slack, Microsoft Teams (a workflow "When a Teams webhook request
 * is received", an Adaptive Card), Matrix (the generic webhooks of matrix-hookshot: text and html) or a generic JSON.
 *
 * A notification is an array: event, template (the sentence, with %1$s the name, %2$s the subject, %3$s the category),
 * name, subject, category, category_id, topic_id, message_id, url, link (the text of the link), excerpt, reason, site,
 * site_url, time. Each value written by a user is escaped for the format: no markup, no link and no mention of a chat
 * comes from the forum.
 */
final class Formatter
{
    public const FORMATS = ['discord', 'slack', 'teams', 'matrix', 'json'];

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * The body and the headers of a notification for a format.
     *
     * @param   string  $format  discord, slack, teams, matrix or json.
     * @param   array   $n       The notification.
     * @param   string  $secret  The secret of a generic JSON target: its body is signed with it.
     *
     * @return  array{body: string, headers: string[]}
     */
    public static function build(string $format, array $n, string $secret = '', ?int $timestamp = null): array
    {
        $headers = ['Content-Type: application/json; charset=utf-8'];

        switch ($format) {
            case 'discord':
                $body = self::discord($n);
                break;

            case 'slack':
                $body = self::slack($n);
                break;

            case 'teams':
                $body = self::teams($n);
                break;

            case 'matrix':
                $body = self::matrix($n);
                break;

            default:
                $body      = self::json($n);
                $timestamp ??= time();
                $headers[] = 'X-Kunena-Event: ' . $n['event'];

                if ($secret !== '') {
                    $headers[] = 'X-Kunena-Timestamp: ' . $timestamp;
                    $headers[] = 'X-Kunena-Signature: sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
                }
        }

        return ['body' => $body, 'headers' => $headers];
    }

    /**
     * The sentence of a notification in plain text.
     */
    public static function plain(array $n): string
    {
        return self::sentence($n, static fn (string $value): string => $value);
    }

    private static function discord(array $n): string
    {
        $escape = static fn (string $value): string => preg_replace('/([\\\\*_~`|>\[\]()<])/u', '\\\\$1', $value);
        $text   = self::sentence($n, $escape);

        if (($n['reason'] ?? '') !== '') {
            $text .= "\n" . $escape($n['reason']);
        }

        if (($n['excerpt'] ?? '') !== '') {
            $text .= "\n> " . str_replace("\n", "\n> ", $escape($n['excerpt']));
        }

        // The address in <>: Discord shows no preview of the page.
        $text = self::cut($text, 1900) . "\n<" . $n['url'] . '>';

        return json_encode(['content' => $text, 'allowed_mentions' => ['parse' => []]], self::JSON_FLAGS);
    }

    private static function slack(array $n): string
    {
        $escape = static fn (string $value): string => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
        $text   = self::sentence($n, $escape);

        if (($n['reason'] ?? '') !== '') {
            $text .= "\n" . $escape($n['reason']);
        }

        if (($n['excerpt'] ?? '') !== '') {
            $text .= "\n>" . str_replace("\n", "\n>", $escape($n['excerpt']));
        }

        $text = self::cut($text, 3500) . "\n<" . str_replace(['<', '>', '|'], ['%3C', '%3E', '%7C'], $n['url']) . '|' . $escape($n['link']) . '>';

        return json_encode(['text' => $text, 'unfurl_links' => false, 'unfurl_media' => false], self::JSON_FLAGS);
    }

    private static function teams(array $n): string
    {
        $escape = static fn (string $value): string => preg_replace('/([\\\\*_\[\]])/u', '\\\\$1', $value);
        $body   = [
            ['type' => 'TextBlock', 'text' => self::sentence($n, $escape), 'wrap' => true],
        ];

        if (($n['reason'] ?? '') !== '') {
            $body[] = ['type' => 'TextBlock', 'text' => $escape($n['reason']), 'wrap' => true];
        }

        if (($n['excerpt'] ?? '') !== '') {
            $body[] = ['type' => 'TextBlock', 'text' => $escape($n['excerpt']), 'wrap' => true, 'isSubtle' => true];
        }

        $card = [
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'type'    => 'AdaptiveCard',
            'version' => '1.4',
            'body'    => $body,
            'actions' => [['type' => 'Action.OpenUrl', 'title' => $n['link'], 'url' => $n['url']]],
        ];

        return json_encode([
            'type'        => 'message',
            'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive', 'contentUrl' => null, 'content' => $card]],
        ], self::JSON_FLAGS);
    }

    private static function matrix(array $n): string
    {
        $html  = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $plain = self::plain($n);
        $rich  = '<p>' . self::sentence($n, $html) . '</p>';

        if (($n['reason'] ?? '') !== '') {
            $plain .= "\n" . $n['reason'];
            $rich .= '<p>' . $html($n['reason']) . '</p>';
        }

        if (($n['excerpt'] ?? '') !== '') {
            $plain .= "\n" . $n['excerpt'];
            $rich .= '<blockquote>' . nl2br($html($n['excerpt']), false) . '</blockquote>';
        }

        $plain .= "\n" . $n['url'];
        $rich .= '<p><a href="' . $html($n['url']) . '">' . $html($n['link']) . '</a></p>';

        return json_encode(['text' => $plain, 'html' => $rich], self::JSON_FLAGS);
    }

    private static function json(array $n): string
    {
        $data = [
            'event'    => $n['event'],
            'text'     => self::plain($n),
            'site'     => ['name' => $n['site'], 'url' => $n['site_url']],
            'author'   => ['name' => $n['name']],
            'topic'    => ['id' => (int) $n['topic_id'], 'subject' => $n['subject']],
            'category' => ['id' => (int) $n['category_id'], 'name' => $n['category']],
            'post'     => ['id' => (int) $n['message_id'], 'url' => $n['url']],
            'time'     => gmdate('c', (int) ($n['time'] ?? time())),
        ];

        if (($n['excerpt'] ?? '') !== '') {
            $data['post']['excerpt'] = $n['excerpt'];
        }

        if (($n['reason'] ?? '') !== '') {
            $data['reason'] = $n['reason'];
        }

        return json_encode($data, self::JSON_FLAGS);
    }

    private static function sentence(array $n, callable $escape): string
    {
        // The template is a text of the plugin: a % in a value cannot reach it.
        return \sprintf($n['template'], $escape($n['name']), $escape($n['subject']), $escape($n['category']));
    }

    private static function cut(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }
}
