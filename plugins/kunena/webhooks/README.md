# Kunena Webhooks

This Kunena plugin posts a short message to chat channels when something happens in the forum.

- Chats: Discord, Slack, Microsoft Teams (a workflow "When a Teams webhook request is received": an Adaptive Card is
  posted), Matrix (a generic webhook of matrix-hookshot) or a generic JSON webhook (optionally signed with HMAC-SHA256:
  headers `X-Kunena-Timestamp` and `X-Kunena-Signature: sha256=<hmac of "timestamp.body">`).
- Events, chosen per channel: new topic, new reply, post waiting for approval, reported post (Kunena 8.0). A post which
  waited for approval is announced as a new topic or reply when it is approved.
- Each channel has its forum categories (none: every category, a chosen category includes its subcategories).
- The message: the name of the poster as the post shows it, what happened, the subject of the topic, the category and
  the address of the post. Optionally the start of the text, only for a category which guests can read and without the
  hidden, confidential and quoted parts.
- A channel which is not marked "Staff channel" never gets anything of a category which guests cannot read, nor the
  posts waiting for approval and the reports.

## Sending

The messages of a request are sent at its end (a shutdown function: Kunena ends a post with a redirect, so
`onAfterRespond` does not run). Under PHP-FPM the page goes to the poster first (`fastcgi_finish_request()`), so the
poster does not wait. Otherwise each message has a short timeout (option, 3 seconds by default) and one request sends at
most 10 messages, for three times the timeout at most. A post which is gone or no longer in the same state at the end of
the request is not announced. Failures go to the log file `administrator/logs/kunena_webhooks.php` (the name of the
channel and the host, never the address of the webhook, which is a secret), never to the screen.

## Addresses

Only https, without a user name or password, and never a local, private or reserved address (localhost, 10.x, 127.x,
169.254.x, 192.168.x, fc00::/7, ...), checked when the options are saved and again before each send, for every address
the name resolves to. The send goes to the checked address (no redirect is followed), so a name which changes its
address in between cannot lead the forum into the local network. The option "Allow local addresses" allows them, and
http for them, for a chat server of your own network or for tests.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0 (reported posts: 8.0), PHP 8.1 with cURL.

## Build

`phing -f build/phing/build.xml` writes `plg_kunena_webhooks_v<version>_<date>.zip` in `../package`.
