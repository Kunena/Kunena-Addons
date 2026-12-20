# Kunena JomSocial

This plugin connects the Kunena forum to JomSocial: the login, the avatars, the profiles and the user list, the private messages, the points and the activity stream of JomSocial, and forum categories which are only for the members of a group of JomSocial. Each part has its own option in the plugin.

Up to Kunena 7.1 this plugin came with Kunena. Since Kunena 8.0 it is an add-on which is installed on its own.

Requirements: Joomla 6.2.2, Kunena Forum 8.0, PHP 8.4.1, JomSocial.

## Update from Kunena 7.1

Update Kunena first, then install this plugin over the one of Kunena 7.1: it has the same name (`plg_kunena_community`), so its
options and its state (on or off) stay as they are. The update of Kunena leaves the old plugin on a site with JomSocial, and
removes it on a site without.

## Points of JomSocial

JomSocial looks for the rules of the points (`jomsocial_rule.xml`) in the folders of the components. The plugin brings the file
and copies it to `components/com_kunena` when it is installed or updated; uninstalling the plugin removes that copy.

## Build

`phing -f build/phing/build.xml` writes `plg_kunena_community_v<version>_<date>.zip` in `../package`.
