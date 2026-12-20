
[![Kunena Add-ons](https://www.kunena.org/images/logo.png)](https://www.kunena.org)



## ABOUT

*Kunena* is a native Joomla forum and communications component written in PHP. *Kunena* enables forums, bulletin board, support forums, discussions and comments for a Joomla! base website.

This repository contains Kunena Add-ons.

## INTEGRATIONS WITH OTHER EXTENSIONS

These plugins came with Kunena up to 7.1. Since Kunena 8.0 they are add-ons, in `plugins/kunena`:

| Folder | Plugin | Connects the forum to |
| --- | --- | --- |
| `comprofiler` | `plg_kunena_comprofiler` | Community Builder |
| `community` | `plg_kunena_community` | JomSocial |
| `easyblog` | `plg_kunena_easyblog` | EasyBlog |
| `easysocial` | `plg_kunena_easysocial` | EasySocial |
| `uddeim` | `plg_kunena_uddeim` | UddeIM |

## TEMPLATES

`templates/boilerplate` is a starting point for a Kunena 8 template of your own, on top of Agora: its [README](templates/boilerplate/README.md)
says how to make it yours.

## TRANSLATIONS

Kunena is on Crowdin - Help us to translate : https://crowdin.com/project/kunena-addons/

## CHECKS

GitHub runs these on every push and pull request (`.github/workflows/checks.yml`). Run them before a commit:

```bash
php tests/check.php
```

It needs only PHP. It checks the syntax, the files named in the manifests, and the texts of all languages.

The integrations have PHPUnit tests too. They need a checkout of Kunena 8.0 with its `vendor` folder (`../kunena`, or the one in
`KUNENA_CHECKOUT`) and the files of a Joomla (`KUNENA_TEST_JOOMLA`):

```bash
KUNENA_TEST_JOOMLA=/path/to/joomla ../kunena/vendor/bin/phpunit -c phpunit.xml.dist
```

The `Integration` suite uses the test database of Kunena (`tests/README.md` there): do not run it together with Kunena's own.
