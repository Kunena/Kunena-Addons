# Kunena Topic Embed

This content plugin shows a topic of the forum, or a list of its latest topics, in an article (or in any content which
Joomla prepares with the content plugins, such as a Custom module with "Prepare Content").

- `{kunena topic=123}` shows the topic 123: its subject, the first post rendered with the BBCode of Kunena, the author,
  the date, the number of replies and a "Read the discussion" link. `posts=3` adds the last three replies,
  `length=300` shortens the posts to 300 characters.
- `{kunena latest category=5 limit=5}` shows the latest topics of the category 5 (several: `category=5,8`; none: every
  category). `subcategories=0` leaves out the subcategories, `order=new` lists the newest topics instead of those with
  the latest reply.

The options of the plugin give the defaults of `posts`, `length`, `limit`, `subcategories` and `order`, and how long
the topics are cached for guests when the cache of the site is on.

Only what the visitor may read in the forum is shown: a topic which does not exist, is not published, or is in a
category which the visitor may not read shows nothing, and the list only has the topics the visitor may read. The
tags are removed, not rendered, outside the HTML pages of the site: in the index of Smart Search, in feeds, on the
command line and in the posts of the forum.

The block is a Bootstrap 5 card, in the light or dark theme of the page. A template can override its layouts in
`templates/<template>/html/plg_content_kunenaembed/topic.php` and `latest.php`.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `plg_content_kunenaembed_v<version>_<date>.zip` in `../package`.
