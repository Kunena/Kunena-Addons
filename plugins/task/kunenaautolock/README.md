# Kunena Auto-lock

This task plugin adds the scheduled task **Kunena - Lock old topics** (System > Scheduled Tasks > New Task). It locks
the topics of the forum which had no new post for some months, so that nobody replies to an old discussion.

The options of the task:

- **Months without a post**: a topic is locked when its last post is older than this.
- **Categories**: the categories whose old topics are locked, with their subcategories if **With the subcategories**
  is on. None chosen: every category.
- **Skip the sticky topics**: the sticky topics stay open (Kunena has no other kind of announcement topic).
- **Topics per run**: the most topics locked in one run, the oldest first; the next runs lock the others.
- **Reason**: shown with the lock in Kunena 8.0 (Kunena 7.1 has no reason).
- **Dry run**: only counts, in the log of the task, the topics which would be locked.

Only published topics which are not locked yet are locked (not the shadows of moved topics, not the topics held for
review or deleted). A topic is locked by Kunena itself, as a moderator locks it in the forum: the topic is saved and its
category updated. No e-mail is sent: a lock notifies nobody. The log of the task says how many topics were locked.

Kunena 8.0 can also close the topics for new replies after some days without a post (Configuration, and per category:
"Close inactive topics after (days)"), without locking them. This task locks them, which also works in Kunena 7.1 and shows
the lock in the lists of topics.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `plg_task_kunenaautolock_v<version>_<date>.zip` in `../package`.
