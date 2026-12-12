# Kunena Anti-Spam

A Kunena plugin which checks the first posts of new members, and the posts of guests, before they are saved:

- **Links**: a post with more links than allowed (by default: any link) is held for a moderator or refused. Links to the
  site itself and to the allowed domains (and their subdomains) are not counted.
- **Banned words**: a list of words and phrases, found as whole words whatever the case.
- **StopForumSpam** (off by default): the IP address of the poster and, if chosen, the MD5 hash of their e-mail address are
  looked up at api.stopforumspam.org. Nothing of the post is sent. A post is caught above a confidence threshold. The
  answers are kept for a day (under a SHA-256 of the value, in `#__kunena_antispam_sfs`). A lookup which fails or times out
  lets the post through and is logged.

Who is checked: guests (option) and members with fewer approved posts than the option (default 3), who are not moderators
and not in a trusted group.

What happens: each check holds the post (Kunena's unapproved state: it waits in the moderation of the forum) or refuses it
with a clear message; the strictest one wins. Nothing is done to the accounts: a post of a member with no approved post yet
is only flagged in the log.

The log: the table `#__kunena_antispam_log` (kept 90 days by default) and the Joomla log file `plg_kunena_antispam.php`.
The administrator module **Kunena Anti-Spam Log** (`modules/kunenaantispam`) lists the latest rows on the dashboard.

Kunena 8.0: the plugin answers the event `onKunenaCheckSpam` (new topics and replies posted in the forum) and can hold or
refuse. Kunena 7.1 has no such event: the plugin listens to `onKunenaBeforeSave` of a new message on the site and can only
hold, so a post which should be refused waits for a moderator.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1, MySQL or MariaDB.

## Build

`phing -f build/phing/build.xml` writes `plg_kunena_antispam_v<version>_<date>.zip` in `../package`.
