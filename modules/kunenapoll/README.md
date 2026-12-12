# Kunena Forum Poll

A site module which shows a poll of the forum with its options and the results (a bar and the number of votes and the
percentage written for each option). A member who may vote votes right in the module.

- Options: the newest open poll of chosen categories (with or without their subcategories; none chosen: every category),
  or the poll of one topic (shown also when it has ended); the results before the vote; a link to the topic.
- The vote follows the rules of Kunena: the form token, the access to the category and the topic, no ban, the topic not
  locked, the poll not ended, one vote or the time between two votes as the configuration of the forum says, then
  KunenaPoll::saveVote(). With JavaScript the form is sent to com_ajax
  (`index.php?option=com_ajax&module=kunenapoll&method=vote&format=json`) and the poll is shown again with the new
  results; without it the form posts to the vote of Kunena itself (`task=vote` of the topic), which goes to the topic.
- Guests see the results and a hint to log in. The colours follow the light or dark theme of the page.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1.

## Build

`phing -f build/phing/build.xml` writes `mod_kunenapoll_v<version>_<date>.zip` in `../package`.
