# Kunena Hot Topics

A site module which lists the hot topics of the forum: the topics with the most replies written in the last days, or
the most viewed topics which had a post in the last days, from the categories which the visitor may read.

- Options: hot by replies or views, the period (1 to 365 days), the number of topics (1 to 50), the categories (with or
  without their subcategories; none chosen: every category), the category of each topic, a bar for each count.
- The count and the period are always written; the bars are only a picture of the counts (hidden from screen readers).
- Only the topics which the visitor may read are listed (the access of Kunena, also the categories where the users only
  see their own topics). The colours follow the light or dark theme of the page (Bootstrap 5 variables).
- Views: Kunena keeps the views of a topic as one number, not by day, so "views" lists the most viewed topics which were
  active in the period.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `mod_kunenahottopics_v<version>_<date>.zip` in `../package`.
