<?php

/**
 * Kunena Boilerplate template
 *
 * @package         Kunena.Template.Boilerplate
 * @subpackage      Template
 *
 * @copyright       Copyright (C) 2008 - 2026 Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

require_once KPATH_SITE . '/template/agora/template.php';

/**
 * The starting point of a template of your own, on top of Agora (which is itself on top of Aurelia).
 *
 * Rename it: the folder, the <name> of config/template.xml, this class (KunenaTemplate + the name of the folder, with a capital) and
 * assets/scss/boilerplate.scss (the name of the folder + .scss). Then put in it only what you change:
 *
 * - a layout or a page: copy it from agora/, aurelia/ or system/ to the same path here (layouts/..., pages/...) and change the copy;
 * - styles: assets/scss/boilerplate.scss, compiled to media/kunena/cache/<folder>/css/kunena.css when a source changes;
 * - a script: assets/js/<name>.js, which replaces the script of the same name of Agora or Aurelia.
 *
 * Every file which is not here is taken from Agora, then Aurelia, then system, so a new feature of Kunena works here at once.
 *
 * @since   1.0.0
 */
class KunenaTemplateBoilerplate extends KunenaTemplateAgora // phpcs:ignore PSR1.Classes.ClassDeclaration.MissingNamespace
{
    /**
     * The templates in which a missing file is searched, in this order.
     *
     * @var array
     * @since   1.0.0
     */
    protected mixed $default = ['agora', 'aurelia'];

    /**
     * A script of assets/js which is not here comes from Agora (agora.js), and from Aurelia when Agora has none: Agora looks only
     * in Aurelia, which has not the scripts of Agora.
     *
     * @param   string  $filename  The script.
     * @param   array   $options   The options of the asset.
     * @param   array   $attribs   The attributes of the tag.
     *
     * @return  mixed
     *
     * @throws  Exception
     * @since   1.0.0
     */
    public function addScript(string $filename, $options = [], $attribs = [])
    {
        if (
            !str_starts_with($filename, 'assets/')
            || is_file(KPATH_SITE . "/template/{$this->name}/{$filename}")
            || !is_file(KPATH_SITE . "/template/agora/{$filename}")
        ) {
            return parent::addScript($filename, $options, $attribs);
        }

        $name       = $this->name;
        $this->name = 'agora';

        try {
            return parent::addScript($filename, $options, $attribs);
        } finally {
            $this->name = $name;
        }
    }

    /**
     * The style sheet is compiled again when a source of Agora changed too (Agora itself watches Aurelia): an update of Kunena then
     * reaches this template.
     *
     * @param   string  $inputFile   The main source.
     * @param   string  $outputPath  The style sheet.
     *
     * @return  boolean
     *
     * @since   1.0.0
     */
    protected function shouldCompileScss(string $inputFile, string $outputPath): bool
    {
        if (parent::shouldCompileScss($inputFile, $outputPath)) {
            return true;
        }

        return $this->getMaxScssMtimeCached(KPATH_SITE . '/template/agora/assets/scss') > $this->getPathStatCached($outputPath)['mtime'];
    }
}
