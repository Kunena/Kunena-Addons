# Kunena Boilerplate template

A starting point for a Kunena 8 template of your own. It has no layout of its own: every page of the forum comes from **Agora**
(and from Aurelia under it), so the forum looks and works like Agora, with all its options. You add only the files you change.

## Make it yours

1. Rename the folder, for example `mytemplate` (letters, digits, `-` and `_` only).
2. In `config/template.xml`, change `<name>`, `<version>`, `<author>`... `<targetversion version="8.0" />` is the version of Kunena.
3. In `template.php`, rename the class to `KunenaTemplate` + the name of the folder: `KunenaTemplateMytemplate`.
4. Rename `assets/scss/boilerplate.scss` to the name of the folder: `assets/scss/mytemplate.scss`.
5. Zip the folder (the folder itself at the root of the zip) and install it in Kunena > Templates > New Template.

## What goes where

| You want to change | Put it here |
| --- | --- |
| The colours, the radius, the spaces | `assets/scss/boilerplate.scss`: the CSS variables of Agora (`agora/assets/scss/tokens.scss`), e.g. `#kunena.layout.agora { --agora-radius: 4px; }` |
| Any other style | `assets/scss/boilerplate.scss`, after the import of Agora |
| A layout (a part of a page) | Copy it from `agora/layouts`, `aurelia/layouts` or `system/layouts` to `layouts/` here, at the same path, and change the copy |
| A page | Copy it from `agora/pages` or `aurelia/pages` to `pages/` here, at the same path |
| A script | `assets/js/<name>.js` replaces the script of the same name of Agora or Aurelia |
| The options of the backend | `config/config.xml` (the form, a copy of the one of Agora) and `config/params.ini` (the values) |

Kunena looks for a file here first, then in Agora, Aurelia and system (`$default` in `template.php`). Copy only the files you
change: the others keep coming from Agora, and a new version of Kunena then reaches your template at once.

The style sheet is compiled by Kunena to `media/kunena/cache/<folder>/css/kunena.css` when a source of this template or of
Agora changes; you need no build tool. `assets/scss/custom.scss` is for the styles of the site owner: Kunena keeps it, the
images and the options when the template is updated. Leave it empty in your template: an empty file adds no style sheet to
the page.

## Build

`php build/build.php` makes `packages/kunena_template_boilerplate-<version>.zip` (at the root of the add-ons) from the files of this folder.
