# Kunena Moderation Queue

An administrator module for the control panel (position cpanel): what waits for the moderators of the forum, with the
counts and the newest items.

- Posts waiting for approval, in the categories where the user may approve posts; each links to the post on the site,
  and a link leads to the list of Kunena with all of them.
- Reported posts (Kunena 8.0 with the plugin Kunena - Reports, which keeps the reports in `#__kunena_reports`): a report
  waits until a moderator locks or deletes its topic, or the reported post is deleted. Each links to the topic of the
  report and to the reported post.
- Recent bans (the last days of the options), for the global moderators and the administrators: each links to the user
  in the administrator of Kunena when the user may manage it, else to the profile on the site.
- Shown only to the administrators and the moderators of Kunena; nothing waits: one line which says so.
- Options: the number of items of each list (1 to 20), each part shown or hidden, the period of the bans.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `mod_kunenamoderation_v<version>_<date>.zip` in `../package`.
