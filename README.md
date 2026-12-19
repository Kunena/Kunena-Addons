
[![Kunena Add-ons](https://www.kunena.org/images/logo.png)](https://www.kunena.org)



## ABOUT

*Kunena* is a native Joomla forum and communications component written in PHP. *Kunena* enables forums, bulletin board, support forums, discussions and comments for a Joomla! base website.

This repository contains Kunena Add-ons.

## TRANSLATIONS

Kunena is on Crowdin - Help us to translate : https://crowdin.com/project/kunena-addons/

## CHECKS

GitHub runs these on every push and pull request (`.github/workflows/checks.yml`). Run them before a commit:

```bash
php tests/check.php
```

It needs only PHP. It checks the syntax, the files named in the manifests, and the texts of all languages.
