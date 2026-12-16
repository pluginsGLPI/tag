<?php

/**
 * -------------------------------------------------------------------------
 * Tag plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Tag.
 *
 * Tag is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * Tag is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Tag. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2014-2023 by Teclib'.
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/pluginsGLPI/tag
 * -------------------------------------------------------------------------
 */

use Glpi\Application\View\TemplateRenderer;

class PluginTagConfig extends CommonDBTM
{
    protected static bool $notable = true;

    /**
     * Configured location of the tags field, memoized for the current request.
     */
    private static ?string $tags_location = null;

    /**
     * Get the configured location of the tags field in item forms.
     *
     * @return string '1' for the bottom of the form, '0' for the top (default)
     */
    public static function getTagsLocation(): string
    {
        return self::$tags_location ??= (string) (Config::getConfigurationValues('plugin:Tag', ['tags_location'])['tags_location'] ?? '0');
    }

    /**
     * Forget the memoized location.
     */
    public static function resetTagsLocation(): void
    {
        self::$tags_location = null;
    }

    /**
     * Called by core when the configuration form of the plugin is saved (`config_class` input).
     *
     * @param array $input submitted configuration values
     * @return array
     */
    public static function configUpdate($input)
    {
        self::resetTagsLocation();
        return $input;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {

        if (!$withtemplate && $item::class === 'Config') {
            return self::createTabEntry(__('Tag Management', 'tag'), 0, $item::class, PluginTagTag::getIcon());
        }

        return '';
    }

    public function showConfigForm()
    {
        if (!Session::haveRight(Config::$rightname, UPDATE)) {
            return false;
        }

        $config = Config::getConfigurationValues('plugin:Tag');

        TemplateRenderer::getInstance()->display('@tag/forms/config.html.twig', [
            'canedit'        => true,
            'config_class'   => self::class,
            'config_context' => 'plugin:Tag',
            'tags_location'  => (int) ($config['tags_location'] ?? 0),
        ]);

        return true;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item::class == 'Config') {
            $config = new self();
            $config->showConfigForm();
        }

        return true;
    }

    public static function uninstall()
    {
        $config = Config::getConfigurationValues('plugin:Tag');
        Config::deleteConfigurationValues('plugin:Tag', array_keys($config));
        self::resetTagsLocation();
        return true;
    }
}
