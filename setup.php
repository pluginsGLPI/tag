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

use Glpi\Application\ImportMapGenerator;
use Glpi\Form\Destination\AbstractCommonITILFormDestination;
use Glpi\Form\Destination\FormDestinationManager;
use Glpi\Form\Form;
use Glpi\Form\Migration\TypesConversionMapper;
use Glpi\Form\QuestionType\QuestionTypesManager;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Webapplications\Webapplication;

use function Safe\define;

define('PLUGIN_TAG_VERSION', '2.14.9');

// Minimal GLPI version, inclusive
define("PLUGIN_TAG_MIN_GLPI", "11.0.1");
// Maximum GLPI version, exclusive
define("PLUGIN_TAG_MAX_GLPI", "11.0.99");

/**
 * Init hooks of the plugin.
 * REQUIRED
 *
 * @return void
 */
function plugin_init_tag()
{
    /**
     * @var array $PLUGIN_HOOKS
     * @var array $UNINSTALL_TYPES
     * @var array $CFG_GLPI
     */
    global $PLUGIN_HOOKS, $UNINSTALL_TYPES, $CFG_GLPI;

    $PLUGIN_HOOKS['csrf_compliant']['tag'] = true;

    if (plugin_tag_is_plugin_active("tag")) {
        // define list of itemtype which can be associated with tags
        $CFG_GLPI['plugin_tag_itemtypes'] = [
            __s('Assets')         => [
                'Computer', 'Monitor', 'Software', 'NetworkEquipment',
                'Peripheral', 'Printer', 'CartridgeItem', 'ConsumableItem',
                'Phone', 'Enclosure', 'PDU', 'PassiveDCEquipment',
            ],
            __s('Assistance')     => [
                'Ticket', 'Problem', 'Change', 'TicketRecurrent',
                'TicketTemplate', 'PlanningExternalEvent',
            ],
            __s('Management')     => [
                'Budget', 'Supplier', 'Contact', 'Contract', 'Document',
                'Line', 'Certificate', 'Appliance', 'Cluster', 'Domain',
            ],
            __s('Tools')          => ['Project', 'Reminder', 'RSSFeed', 'KnowbaseItem', 'ProjectTask'],
            __s('Administration') => ['User', 'Group', 'Entity', 'Profile', Form::class],
            __s('Setup')          => ['SLA', 'SlaLevel', 'Link'],
        ];

        if (class_exists('Webhook')) {
            $CFG_GLPI['plugin_tag_itemtypes'][__s('Setup')][] = 'Webhook';
        }

        if (plugin_tag_is_plugin_active('appliances')) {
            $CFG_GLPI['plugin_tag_itemtypes'][__s('Assets')][] = 'PluginAppliancesAppliance';
        }

        // Plugin Webapplication
        if (plugin_tag_is_plugin_active('webapplications') && class_exists(Webapplication::class)) {
            $CFG_GLPI['plugin_tag_itemtypes'][__s('Assets')][] = Webapplication::class;
        }

        // Plugin fusioninventory
        if (plugin_tag_is_plugin_active('fusioninventory')) {
            $CFG_GLPI['plugin_tag_itemtypes'][__s('FusionInventory')][] = 'PluginFusioninventoryTask';
        }

        // add link on plugin name in Configuration > Plugin
        $PLUGIN_HOOKS['config_page']['tag'] = "front/tag.php";

        // Wait all plugins are loaded to find the itemtype matching the current URL
        $PLUGIN_HOOKS['post_init']['tag'] = 'plugin_tag_post_init';

        // Plugin use specific massive actions
        $PLUGIN_HOOKS['use_massive_action']['tag'] = true;

        // Plugin uninstall : after uninstall action
        if (plugin_tag_is_plugin_active("uninstall")) {
            //to prevent null global variable load plugin if needed
            if ($UNINSTALL_TYPES == null) {
                Plugin::load('uninstall');
            }

            foreach ($UNINSTALL_TYPES as $u_itemtype) {
                $PLUGIN_HOOKS['plugin_uninstall_after']['tag'][$u_itemtype] = 'plugin_uninstall_after_tag';
            }
        }

        // insert tag dropdown into all possible itemtypes, at the top or at the bottom of the form:
        // the configured location is read only when a form is displayed, not on every request
        $PLUGIN_HOOKS['pre_item_form']['tag']  = ['PluginTagTag', 'showForItemAtTop'];
        $PLUGIN_HOOKS['post_item_form']['tag'] = ['PluginTagTag', 'showForItemAtBottom'];

        $PLUGIN_HOOKS['pre_kanban_content']['tag'] = ['PluginTagTag', 'preKanbanContent'];
        $common_kanban_filters = [
            'tag' => [
                'description' => _x('filters', 'If the item has a tag', 'tag'),
                'supported_prefixes' => ['!'],
            ],
            'tagged' => [
                'description' => _x('filters', 'If the item is tagged', 'tag'),
                'supported_prefixes' => ['!'],
            ],
        ];
        $PLUGIN_HOOKS[Hooks::KANBAN_FILTERS]['tag'] = [
            'Project' => $common_kanban_filters,
            'Ticket' => $common_kanban_filters,
            'Problem' => $common_kanban_filters,
            'Change' => $common_kanban_filters,
        ];
        $PLUGIN_HOOKS[Hooks::KANBAN_ITEM_METADATA]['tag'] = ['PluginTagTag', 'kanbanItemMetadata'];

        // plugin datainjection
        $PLUGIN_HOOKS['plugin_datainjection_populate']['tag'] = "plugin_datainjection_populate_tag";

        // add needed javascript & css files
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['tag'][] = 'js/common.js';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['tag'][] = 'js/kanban.js';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['tag'][] = 'js/dropdown.js';
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['tag'][]        = 'css/tag.css';
        if (Session::isMultiEntitiesMode() && Session::haveRight(PluginTagTag::$rightname, READ)) {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['tag'][] = 'js/entity.js';
        }

        ImportMapGenerator::getInstance()->registerModulesPath('tag', '/public/js/modules');

        Plugin::registerClass('PluginTagProfile', ['addtabon' => ['Profile']]);
        Plugin::registerClass('PluginTagConfig', ['addtabon' => 'Config']);

        $PLUGIN_HOOKS['use_rules']['tag']      = ['RuleTicket'];

        // Tags of the item in ticket, change and problem notifications
        foreach ([Ticket::class, Change::class, Problem::class] as $itemtype) {
            $PLUGIN_HOOKS[Hooks::ITEM_GET_DATA]['tag'][NotificationTarget::getInstanceClass($itemtype)] = 'plugin_tag_getNotificationData';
        }

        // Register tag question type
        plugin_tag_register_plugin_types();
    }
}

/**
 * Get the name and the version of the plugin
 * REQUIRED
 *
 * @return array
 */
function plugin_version_tag()
{
    return [
        'name'       => __('Tag Management', 'tag'),
        'version'        => PLUGIN_TAG_VERSION,
        'author'         => '<a href="http://www.teclib.com">Teclib\'</a> - Infotel conseil',
        'homepage'       => 'https://github.com/pluginsGLPI/tag',
        'license'        => '<a href="' . plugin_tag_geturl() . '/LICENSE" target="_blank">GPLv2+</a>',
        'csp_compliant' => true,
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_TAG_MIN_GLPI,
                'max' => PLUGIN_TAG_MAX_GLPI,
                'dev' => true, //Required to allow 9.2-dev
            ],
        ],
    ];
}


function idealTextColor($hexTripletColor)
{
    $nThreshold      = 105;
    $hexTripletColor = str_replace('#', '', $hexTripletColor);
    $components      = [
        'R' => hexdec(substr($hexTripletColor, 0, 2)),
        'G' => hexdec(substr($hexTripletColor, 2, 2)),
        'B' => hexdec(substr($hexTripletColor, 4, 2)),
    ];
    $bgDelta = ($components['R'] * 0.299)
            + ($components['G'] * 0.587)
            + ($components['B'] * 0.114);
    return (((255 - $bgDelta) < $nThreshold) ? "#000000" : "#ffffff");
}

/**
 * Check whether a plugin is active, without querying the database once GLPI has booted its plugins.
 *
 * While plugins initialize, `Plugin::isPluginActive()` reads `glpi_plugins` on each call (2 queries).
 * `Plugin::getPlugins()` holds the plugins booted in the ACTIVATED state, already filtered with
 * `Plugin::isLoadable()`, and core removes a plugin from it when it is unloaded: it is the state
 * `isPluginActive()` reads from the database. When no plugin has been booted (contexts that load
 * plugins without booting them), fall back to `Plugin::isPluginActive()`.
 */
function plugin_tag_is_plugin_active(string $plugin_key): bool
{
    $activated_plugins = Plugin::getPlugins();
    if ($activated_plugins === []) {
        return Plugin::isPluginActive($plugin_key);
    }

    return in_array(strtolower($plugin_key), array_map(strtolower(...), $activated_plugins), true);
}

function plugin_tag_geturl(): string
{
    /** @var array $CFG_GLPI */
    global $CFG_GLPI;
    return sprintf('%s/plugins/tag', $CFG_GLPI['url_base']);
}

function plugin_tag_register_plugin_types(): void
{
    $types = QuestionTypesManager::getInstance();
    $type_mapper = TypesConversionMapper::getInstance();
    $destination_manager = FormDestinationManager::getInstance();

    // Register question type category
    $types->registerPluginCategory(new PluginTagQuestionTypeCategory());

    // Register question type
    $types->registerPluginQuestionType(new PluginTagQuestionType());

    // Register question type itil fields
    $destination_manager->registerPluginCommonITILConfigField(
        AbstractCommonITILFormDestination::class,
        new PluginTagDestinationField(),
    );

    // Register mapper for legacy question type
    $type_mapper->registerPluginQuestionTypeConverter('tag', new PluginTagQuestionType());
}
