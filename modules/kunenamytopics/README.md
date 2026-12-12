# Kunena My Topics

A site module for the members who are logged in: the forum topics they subscribed to, posted in, or both, the newest
activity first, with the number of the replies they have not read. The title of a topic with new replies links to the
first of them, the others to their last post.

- Options: the topics (subscribed, posted in, or both), the number of topics (1 to 50), only the topics with unread
  replies, and what a guest sees (a hint to log in, or nothing: the module is hidden).
- The read state is the one of Kunena (KunenaTopicHelper::fetchNewStatus(), the option Show New of the forum: when it is
  off, no count is shown).
- Only the topics which the member may still read are listed. A link leads to the list of Kunena with all of them.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `mod_kunenamytopics_v<version>_<date>.zip` in `../package`.
