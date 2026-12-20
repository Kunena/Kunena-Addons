# Kunena EasyBlog

This plugin connects the Kunena forum to EasyBlog: the avatars and the profiles of EasyBlog. Each part has its own option in the plugin.

Up to Kunena 7.1 this plugin came with Kunena. Since Kunena 8.0 it is an add-on which is installed on its own.

Requirements: Joomla 6.2.2, Kunena Forum 8.0, PHP 8.4.1, EasyBlog.

## Update from Kunena 7.1

Update Kunena first, then install this plugin over the one of Kunena 7.1: it has the same name (`plg_kunena_easyblog`), so its
options and its state (on or off) stay as they are. The update of Kunena leaves the old plugin on a site with EasyBlog, and
removes it on a site without.

## Build

`phing -f build/phing/build.xml` writes `plg_kunena_easyblog_v<version>_<date>.zip` in `../package`.
