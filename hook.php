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

use Glpi\Cache\CacheManager;
use Glpi\DBAL\QuerySubQuery;
use Glpi\Form\Form;
use Glpi\Plugin\Hooks;

use function Safe\glob;
use function Safe\preg_match;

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

// Plugin hook after *Uninstall*
function plugin_uninstall_after_tag($item)
{
    $tagitem = new PluginTagTagItem();
    $tagitem->deleteByCriteria([
        'itemtype' => $item->getType(),
        'items_id' => $item->getID(),
    ]);
}

function plugin_datainjection_populate_tag()
{
    /** @var array $INJECTABLE_TYPES */
    global $INJECTABLE_TYPES;

    $INJECTABLE_TYPES['PluginTagTagInjection'] = 'tag';
}

function plugin_tag_getAddSearchOptionsNew($itemtype)
{
    if (!class_exists(PluginTagTag::class) || !PluginTagTag::canView() || !PluginTagTag::canItemtype($itemtype)) {
        return [];
    }

    $glpiVersion = new Plugin();
    $glpiVersion = $glpiVersion->getGlpiVersion();

    $so_param = [
        'id'            => PluginTagTag::S_OPTION,
        'table'         => PluginTagTag::getTable(),
        'field'         => 'name',
        'name'          => PluginTagTag::getTypeName(2),
        'datatype'      => 'dropdown',
        'searchtype'    => ['equals','notequals','contains'],
        'massiveaction' => false,
        'forcegroupby'  => true,
        // Fetch the color alongside the name in the same grouped query,
        // avoiding a getFromDB() call per tag per row in plugin_tag_giveItem().
        'additionalfields' => ['color'],
        'joinparams'    =>  [
            'beforejoin' => [
                'table'      => 'glpi_plugin_tag_tagitems',
                'joinparams' => [
                    'jointype' => 'itemtype_item',
                    'specific_itemtype' => $itemtype,
                    // Also applied by the core in the `use_subquery` WHERE clause, which ignores `specific_itemtype`
                    'condition' => ['NEWTABLE.itemtype' => $itemtype],
                    'beforejoin' => [
                        'table' => getTableForItemType($itemtype),
                    ],
                ],
            ],
        ],
    ];

    if (version_compare($glpiVersion, "10.0.19", '>=')) {
        $so_param['use_subquery'] = true;
        $so_param['joinparams']['beforejoin']['joinparams']['field'] = 'items_id';
    }

    $options[] = [
        'id'        => 'tag',
        'name'      =>  __('Tag Management', 'tag'),
    ];
    $options[] = $so_param;

    if (!is_a($itemtype, AllAssets::class, true) && is_a($itemtype, CommonDBTM::class, true)) {
        $item = new $itemtype();
        if ($item->isEntityAssign()) {
            $options [] = [
                'id'            => (PluginTagTag::S_OPTION + 1),
                'table'         => PluginTagTag::getTable(),
                'field'         => 'name',
                'name'          => PluginTagTag::getTypeName(2) . " - " . __s("Entity"),
                'datatype'      => 'string',
                'searchtype'    => 'contains',
                'massiveaction' => false,
                'forcegroupby'  => true,
                'usehaving'     => true,
                'additionalfields' => ['color'],
                'joinparams'    =>  [
                    'condition'  => "AND 1=1", // to force distinct complex id than the previous option
                    'beforejoin' => [
                        'table'      => 'glpi_plugin_tag_tagitems',
                        'joinparams' => [
                            'jointype'          => 'itemtype_item',
                            'specific_itemtype' => 'Entity',
                            'beforejoin' => [
                                'table' => 'glpi_entities',
                            ],
                        ],
                    ],
                ],
            ];
        }
    }

    return $options;
}

function plugin_tag_giveItem($type, $field, $data, $num, $linkfield = "")
{
    switch ($field) {
        case PluginTagTag::S_OPTION:
        case PluginTagTag::S_OPTION + 1:
            $out = '<div class="tag_select select2-container" style="width: 100%;">
                 <div class="select2-choices no-negative-margin">';
            $separator = '';
            foreach ($data[$num] as $tag) {
                if (isset($tag['id']) && isset($tag['name'])) {
                    $color = $tag['color'] ?: '#DDDDDD';
                    $textcolor = idealTextColor($color);
                    $out .= sprintf(
                        "<span class='select2-search-choice tag_choice' style='padding-left:5px;background-color: %s; color: %s'>%s%s</span>",
                        htmlentities((string) $color, ENT_QUOTES, "UTF-8"),
                        $textcolor,
                        $separator,
                        htmlentities((string) $tag['name'], ENT_QUOTES, "UTF-8"),
                    );
                    //For export (CSV, PDF) of GLPI core
                    $separator = '<span style="display:none">, </span>';
                }
            }

            return $out . '</div></div>';
    }

    return "";
}


function plugin_tag_addHaving($link, $nott, $itemtype, $id, $val, $num)
{
    /** @var DBmysql $DB */
    global $DB;

    $searchopt = Search::getOptions($itemtype);
    $table     = $searchopt[$id]["table"];
    $field     = $searchopt[$id]["field"];

    if ($table . "." . $field === "glpi_plugin_tag_tags.type_menu") {
        $values = explode(",", (string) $val);
        $first  = array_shift($values);
        $where  = sprintf("%s `ITEM_%s` LIKE %s", $link, $num, $DB->quote('%' . $first . '%'));
        foreach ($values as $value) {
            $value = trim($value);
            $where .= sprintf(" OR `ITEM_%s` LIKE %s", $num, $DB->quote('%' . $value . '%'));
        }

        return $where;
    }

    return null;
}

function plugin_tag_addWhere($link, $nott, $itemtype, $id, $val, $searchtype)
{
    /** @var DBmysql $DB */
    global $DB;

    $searchopt = Search::getOptions($itemtype);
    $table     = $searchopt[$id]["table"];
    $field     = $searchopt[$id]["field"];

    if ($table . "." . $field === "glpi_plugin_tag_tags.type_menu") {
        switch ($searchtype) {
            case 'equals':
                return sprintf("`glpi_plugin_tag_tags`.`type_menu` LIKE %s", $DB->quote('%"' . $val . '"%'));

            case 'notequals':
                return sprintf("`glpi_plugin_tag_tags`.`type_menu` NOT LIKE %s", $DB->quote('%"' . $val . '"%'));
        }
    }

    return "";
}


/**
 * Define Dropdown managed in GLPI
 *
 * @return  array the list of dropdowns (label => class)
 */
function plugin_tag_getDropdown()
{
    return ['PluginTagTag' => PluginTagTag::getTypeName(2)];
}

/**
 * Declare foreign keys to core tables, so that core usage checks and replacements take them into account
 *
 * @return array
 */
function plugin_tag_getDatabaseRelations()
{
    return [
        'glpi_entities' => [
            'glpi_plugin_tag_tags' => 'entities_id',
        ],
    ];
}

/**
 * Define massive actions for other itemtype
 *
 * @param  string $itemtype
 * @return array the massive action list
 */
function plugin_tag_MassiveActions($itemtype = '')
{
    if (PluginTagTag::canItemtype($itemtype) && is_a($itemtype, CommonDBTM::class, true) && $itemtype::canUpdate()) {
        return [
            'PluginTagTagItem' . MassiveAction::CLASS_ACTION_SEPARATOR . 'addTag'
               => __s("Add tags", 'tag'),
            'PluginTagTagItem' . MassiveAction::CLASS_ACTION_SEPARATOR . 'removeTag'
               => __s("Remove tags", 'tag'),
        ];
    }

    return [];
}

/**
 * Plugin install process
 *
 * @return boolean
 */
function plugin_tag_install()
{
    $version   = plugin_version_tag();
    $migration = new Migration($version['version']);

    // Parse inc directory
    foreach (glob(__DIR__ . '/inc/*') as $filepath) {
        // Load *.class.php files and get the class name
        if (preg_match("/inc.(.+)\.class.php/", $filepath, $matches) !== 0) {
            $classname = 'PluginTag' . ucfirst($matches[1]);

            // Don't load Datainjection mapping lass (no install + bug if datainjection is not installed and activated)
            if ($classname === 'PluginTagTaginjection') {
                continue;
            }

            include_once($filepath);
            // If the install method exists, load it
            if (method_exists($classname, 'install')) {
                $classname::install($migration);
            }
        }
    }

    if (version_compare(GLPI_VERSION, '11.0.9', '<')) {
        (new CacheManager())->resetAllCaches();
    }

    return true;
}

/**
 * Plugin uninstall process
 *
 * @return boolean
 */
function plugin_tag_uninstall()
{
    // Parse inc directory
    foreach (glob(__DIR__ . '/inc/*') as $filepath) {
        // Load *.class.php files and get the class name
        if (preg_match("/inc.(.+)\.class.php/", $filepath, $matches) !== 0) {
            $classname = 'PluginTag' . ucfirst($matches[1]);

            // Don't load Datainjection mapping lass (no uninstall + bug if datainjection is not installed and activated)
            if ($classname === 'PluginTagTaginjection') {
                continue;
            }

            include_once($filepath);
            // If the uninstall method exists, load it
            if (method_exists($classname, 'uninstall')) {
                $classname::uninstall();
            }
        }
    }

    return true;
}

function plugin_tag_post_init()
{
    /** @var array $PLUGIN_HOOKS */
    global $PLUGIN_HOOKS;

    // hook on object changes
    if (($itemtype = PluginTagTag::getCurrentItemtype()) && PluginTagTag::canItemtype($itemtype)) {
        $PLUGIN_HOOKS[Hooks::ITEM_ADD]['tag'][$itemtype]        = ['PluginTagTagItem', 'updateItem'];
        $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['tag'][$itemtype]     = ['PluginTagTagItem', 'updateItem'];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['tag'][$itemtype]     = ['PluginTagTagItem', 'updateItem'];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['tag'][$itemtype]  = ['PluginTagTagItem', 'purgeItem'];
    }

    // Always define hook for tickets
    // Needed for rules to function properly when a ticket is created from a mail
    // collector
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['tag'][Ticket::getType()]        = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['tag'][Ticket::getType()]     = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['tag'][Ticket::getType()]     = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['tag'][Ticket::getType()]  = ['PluginTagTagItem', 'purgeItem'];

    // Always define hook for Form (GLPI 11 namespace class)
    // Needed because getCurrentItemtype() doesn't handle namespaces correctly
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['tag'][Form::class]        = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['tag'][Form::class]     = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['tag'][Form::class]     = ['PluginTagTagItem', 'updateItem'];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['tag'][Form::class]  = ['PluginTagTagItem', 'purgeItem'];

    $PLUGIN_HOOKS['rule_matched']['tag'] = 'plugin_tag_rule_matched';
}

function plugin_tag_rule_matched($params = [])
{
    // Ensure tags are added when only actors are updated, as actor updates are processed in post_add
    if (
        $params['sub_type'] == RuleTicket::class
        && !empty($params['output'])
        && isset($params['output']['id'])
        && (
            isset($params['output']["_plugin_tag_tag_from_rules"])
            || isset($params['output']["_additional_tags_from_rules"])
        )
    ) {
        $ticket = new Ticket();
        if ($ticket->getFromDB($params['output']['id'])) {
            $ticket->input = array_merge($ticket->input, $params['output']);
            PluginTagTagItem::updateItem($ticket);
        }
    }
}

/**
 * Add the tags of the notified item to the notification template data:
 * ##tag.names## (comma separated) and ##FOREACHtags## ##tag.name## ##tag.color## ##ENDFOREACHtags##.
 */
function plugin_tag_getNotificationData(NotificationTarget $target): void
{
    /** @var DBmysql $DB */
    global $DB;

    $item = $target->obj;
    if (!$item instanceof CommonDBTM || $item->isNewItem()) {
        return;
    }

    $tags_criteria = [
        'id' => new QuerySubQuery([
            'SELECT' => 'plugin_tag_tags_id',
            'FROM'   => PluginTagTagItem::getTable(),
            'WHERE'  => ['itemtype' => $item::class, 'items_id' => $item->getID()],
        ]),
    ];
    // On creation, the "new" notification is raised before the tags of the item are saved (item_add hook)
    // shortcut: tags typed as new ("newtag_") are created after the notification and are not listed
    $pending_tags_ids = array_values(array_filter(PluginTagTagItem::getTagValuesFromInput($item), is_numeric(...)));
    if ($pending_tags_ids !== []) {
        $tags_criteria = ['OR' => [$tags_criteria, ['id' => $pending_tags_ids]]];
    }

    $tags = [];
    $iterator = $DB->request([
        'SELECT' => ['name', 'color'],
        'FROM'   => PluginTagTag::getTable(),
        'WHERE'  => $tags_criteria,
        'ORDER'  => 'name',
    ]);
    foreach ($iterator as $row) {
        $tags[] = [
            '##tag.name##'  => $row['name'],
            '##tag.color##' => $row['color'],
        ];
    }

    $target->data['##lang.tag.names##'] = PluginTagTag::getTypeName(Session::getPluralNumber());
    $target->data['##lang.tag.name##']  = __('Name');
    $target->data['##lang.tag.color##'] = __('Color');
    $target->data['##tag.names##']      = implode(', ', array_column($tags, '##tag.name##'));
    // @phpstan-ignore assign.propertyType (core declares $data without the lists used by FOREACH blocks)
    $target->data['tags']               = $tags;
}

function plugin_tag_getRuleActions($params = [])
{
    $actions = [];

    if ($params['rule_itemtype'] === "RuleTicket") {
        $actions['_plugin_tag_tag_from_rules'] = [
            'name'  => __s("Add tags", 'tag'),
            'type'  => 'dropdown',
            'table' => PluginTagTag::getTable(),
            'force_actions' => ['assign', 'append'],
            'appendto' => '_additional_tags_from_rules',
            'condition' => ['type_menu' => ['LIKE', '%\"Ticket\"%']],
        ];
    }

    return $actions;
}

/**
 * Display plugin-specific fields for the update massive action.
 *
 * @param array $params Massive action field parameters
 *
 */
function plugin_tag_MassiveActionsFieldsDisplay(array $params): bool
{
    if (
        ($params['itemtype'] ?? null) !== PluginTagTag::class
        || ($params['options']['field'] ?? null) !== 'type_menu'
    ) {
        return false;
    }

    echo PluginTagTag::getSpecificValueToSelect(
        'type_menu',
        'type_menu',
        ['type_menu' => []],
        ['multiple' => true],
    );

    return true;
}
