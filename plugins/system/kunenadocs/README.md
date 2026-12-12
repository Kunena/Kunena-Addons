# Kunena Help Suggestions

While someone writes the subject of a new topic, this system plugin shows the help pages of the site which may
already answer the question, right under the subject field.

- The pages come from Smart Search: documentation, articles or any other content type chosen in the options
  (none chosen: Documentation if the site has it, else Article).
- The suggestions are shown in the chosen forum categories and their subcategories (none chosen: every category).
- Only the pages which the visitor may see are suggested. The subject is not stored.

Requirements: Joomla 5 or 6, Kunena Forum 7.1 or 8.0, PHP 8.1, Smart Search enabled and the site indexed.

## Build

`phing -f build/phing/build.xml` writes `plg_system_kunenadocs_v<version>_<date>.zip` in `../package`.
