# Kunena Anti-Spam Log

An administrator module which lists the latest posts that the plugin **Kunena - Anti-Spam** (`plugins/kunena/antispam`)
held or refused, with the member (a link to their account), the IP address, the reasons and a "New member" badge for the
members who had no approved post yet. Only the users who may manage Kunena see it.

Publish it in the position `cpanel` (Home Dashboard) or `cpanel-components`. Options: the number of rows, flagged members
only.

Requirements: Joomla 5 or 6, the plugin Kunena - Anti-Spam (its table).

## Build

`phing -f build/phing/build.xml` writes `mod_kunenaantispam_v<version>_<date>.zip` in `../package`.
