# Kunena Action Log

This action log plugin writes the moderation of the Kunena forum to Users: User Actions Log of Joomla, with links to the
topic, the post, the user or the category.

- Topics: approved, sent back to approval, deleted, restored, deleted for good, locked, unlocked, sticky, no longer
  sticky, moved to another category (with or without a shadow), merged into another topic.
- Posts: approved, sent back to approval, deleted, restored, deleted for good, edited when the post is of someone else,
  moved into another topic or split into a new topic (alone or with the posts after it).
- Bans: users banned or blocked (until a date or for life), bans changed or ended, IP bans (the IP address itself is not
  written).
- Forum categories, in the administrator: created, changed (with the names of the settings), published, unpublished,
  archived, trashed, deleted.

Users who delete or restore their own posts are not moderators: that is only written when the option "Own posts" is on.

Kunena must be one of the "Events To Log" in the options of the User Actions Log (the plugin adds Kunena to that list
on install, as Kunena 8.0 does itself).

## How it finds the actions

Kunena has no event per moderation action. The plugin compares the row of a topic, a post or a category before and after
each save (`onKunenaBeforeSave`, `onKunenaAfterSave`), and reads `onKunenaBeforeDelete` and `onKunenaAfterDelete`.
Bans have no event: at the end of a request to Kunena which sent a form, the bans which the user created or changed in
that request are read. The entries of a request are written at its end, so that one action which saves several rows (a
post approved, then its topic) gives one entry.

## Kunena 8.0

Kunena 8.0 can copy its own moderation log to the User Actions Log (configuration, Moderators: "Define if you want to
log action or moderation" and "Copy moderation actions to the User Actions Log"). When both are on, this plugin leaves
the moderation of the frontend to Kunena and writes only what Kunena does not: the moderation in the administrator (the
forum categories, the bans made there, the moderation queue of the tools).

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `plg_actionlog_kunena_v<version>_<date>.zip` in `../package`.
