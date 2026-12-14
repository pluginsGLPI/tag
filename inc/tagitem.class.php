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

use Glpi\DBAL\QueryExpression;

use function Safe\json_decode;
use function Safe\preg_split;
use function Safe\strtotime;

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

class PluginTagTagItem extends CommonDBRelation
{
    // From CommonDBRelation
    public static $itemtype_1    = 'PluginTagTag';

    public static $items_id_1    = 'plugin_tag_tags_id';

    public static $take_entity_1 = true;

    public static $itemtype_2    = 'itemtype';

    public static $items_id_2    = 'items_id';

    public static $take_entity_2 = false;


    public static function getTypeName($nb = 1)
    {
        return PluginTagTag::getTypeName($nb);
    }

    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = getTableForItemType(self::class);

        if (!$DB->tableExists($table)) {
            $query = <<<SQL
                CREATE TABLE IF NOT EXISTS `{$table}` (
                    `id` INT {$default_key_sign} NOT NULL AUTO_INCREMENT,
                    `plugin_tag_tags_id` INT {$default_key_sign} NOT NULL DEFAULT '0',
                    `items_id` INT {$default_key_sign} NOT NULL DEFAULT '1',
                    `itemtype` VARCHAR(255) NOT NULL DEFAULT '',
                    PRIMARY KEY (`id`),
                    UNIQUE INDEX `unicity` (`itemtype`, `items_id`, `plugin_tag_tags_id`),
                    KEY `plugin_tag_tags_id` (`plugin_tag_tags_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;
SQL;
            $DB->doQuery($query);
        }

        // fix indexes
        $migration->dropKey($table, 'name');
        $migration->addKey(
            $table,
            ['items_id', 'itemtype', 'plugin_tag_tags_id'],
            'unicity',
            'UNIQUE INDEX',
        );
        // lookups by tag (associated items, tab counter, tag purge) must not scan the whole table
        $migration->addKey($table, 'plugin_tag_tags_id');
        $migration->migrationOneTable($table);

        self::updateRuleActionTable($migration);

        return true;
    }

    public static function updateRuleActionTable(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = getTableForItemType(RuleAction::class);

        $DB->update(
            $table,
            [
                'field' => '_plugin_tag_tag_from_rules',
            ],
            [
                'field' => '_plugin_tag_tag_values',
            ],
        );

        return true;
    }

    public static function uninstall()
    {
        $migration = new Migration(PLUGIN_TAG_VERSION);
        $migration->dropTable(getTableForItemType(self::class));
    }

    /**
     * Display the list of available itemtype
     *
     * @return boolean
     */
    public static function showForTag(PluginTagTag $tag)
    {
        /**
         * @var DBmysql $DB
         * @var array $CFG_GLPI
         */
        global $DB, $CFG_GLPI;

        $instID = $tag->fields['id'];
        if (!$tag->can($instID, READ)) {
            return false;
        }

        $canedit = $tag->can($instID, UPDATE);
        $table  = getTableForItemType(self::class);

        $it = $DB->request([
            'SELECT' => ['itemtype'],
            'DISTINCT' => true,
            'FROM'   => $table,
            'WHERE'  => ['plugin_tag_tags_id' => $instID],
        ]);
        $result = [];
        foreach ($it as $data) {
            $result[] = $data;
        }

        $number       = count($result);
        $rand         = mt_rand();
        $entity_names = [];

        if ($canedit) {
            echo "<div class='firstbloc'>";
            echo "<form name='tagitem_form{$rand}' id='tagitem_form{$rand}' method='post'
               action='" . Toolbox::getItemTypeFormURL('PluginTagTagItem') . "'>";

            echo "<table class='tab_cadre_fixe'>";
            echo "<tr class='tab_bg_2'><th colspan='2'>" . __s('Add an item') . "</th></tr>";

            if (!empty($tag->fields['type_menu'])) {
                $itemtypes_to_show = json_decode((string) $tag->fields['type_menu']);
            } else {
                $itemtypes_to_show = [];
                foreach ($CFG_GLPI['plugin_tag_itemtypes'] as $menu_entry) {
                    foreach ($menu_entry as $default_itemtype) {
                        $itemtypes_to_show[] = $default_itemtype;
                    }
                }
            }

            echo "<tr class='tab_bg_1'><td>";
            Dropdown::showSelectItemFromItemtypes([
                'itemtypes' => $itemtypes_to_show,
                'entity_restrict' => $tag->fields['is_recursive']
                    ? getSonsOf('glpi_entities', $tag->fields['entities_id'])
                    : $tag->fields['entities_id'],
                'checkright' => true,
            ]);
            echo "</td><td width='20%'>";
            echo sprintf("<input type='hidden' name='plugin_tag_tags_id' value='%s'>", $instID);
            echo "<input type='submit' name='associate' value=\"" . _sx('button', 'Add') . "\" class='btn btn-primary'>";
            echo "</td></tr>";

            echo "</table>";
            Html::closeForm();
            echo "</div>";
        }

        echo "<div class='spaced'>";
        if ($canedit && $number) {
            Html::openMassiveActionsForm('mass' . self::class . $rand);

            $massiveactionparams['specific_actions'] = [
                'MassiveAction:purge' => _x('button', 'Delete permanently the relation with selected elements'),
            ];

            Html::showMassiveActions($massiveactionparams);
        }

        echo "<table class='tab_cadre_fixehov'>";
        echo "<tr>";

        if ($canedit && $number) {
            echo "<th width='10'>" . Html::getCheckAllAsCheckbox('mass' . self::class . $rand) . "</th>";
        }

        echo  "<th>" . __s('Type') . "</th>";
        echo  "<th>" . __s('Name') . "</th>";
        echo  "<th>" . __s('Entity') . "</th>";
        echo  "<th>" . __s('Serial number') . "</th>";
        echo  "<th>" . __s('Inventory number') . "</th>";
        echo "</tr>";

        for ($i = 0; $i < $number; $i++) {
            $itemtype = $result[$i]['itemtype'];
            if (!($item = getItemForItemtype($itemtype))) {
                continue;
            }

            if ($item->canView()) {
                $column = (stripos((string) $itemtype, 'item_device') !== false)
                ? ''
                : ((stripos((string) $itemtype, 'device') === 0) ? 'designation' : 'name');

                // For rules itemtypes (example : ruledictionnaryphonemodel)
                if (strtolower(substr((string) $itemtype, 0, 4)) === 'rule' || $itemtype == "PluginResourcesRulechecklist") {
                    $itemtable = getTableForItemType('Rule');
                } else {
                    $itemtable = getTableForItemType($itemtype);
                }

                $criteria = [
                    'SELECT'     => [
                        $itemtable . '.*',
                        'glpi_plugin_tag_tagitems.id AS IDD',
                    ],
                    'FROM'       => 'glpi_plugin_tag_tagitems',
                    'INNER JOIN' => [
                        $itemtable => [
                            'ON' => [
                                $itemtable                 => 'id',
                                'glpi_plugin_tag_tagitems' => 'items_id',
                                [
                                    'AND' => [
                                        'glpi_plugin_tag_tagitems.itemtype' => $itemtype,
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'WHERE'      => [
                        'glpi_plugin_tag_tagitems.plugin_tag_tags_id' => $instID,
                    ] + getEntitiesRestrictCriteria($itemtable, '', '', $item->maybeRecursive()),
                    'ORDERBY'    => [
                    ],
                ];

                if ($column !== '') {
                    $criteria['ORDERBY'] = [
                        $itemtable . '.' . $column,
                    ];
                }

                if ($item->maybeTemplate()) {
                    $criteria['WHERE'][$itemtable . '.is_template'] = 0;
                }

                switch ($itemtype) {
                    case 'KnowbaseItem':
                        $criteria['SELECT'][] = new QueryExpression('-1 AS ' . $DB::quoteName('entity'));
                        $visibility_crit = KnowbaseItem::getVisibilityCriteria();
                        if (
                            array_key_exists('LEFT JOIN', $visibility_crit)
                            && !empty($visibility_crit['LEFT JOIN'])
                        ) {
                            $criteria['LEFT JOIN'] = $visibility_crit['LEFT JOIN'];
                        }

                        break;
                    case 'Profile':
                    case 'RSSFeed':
                    case 'Reminder':
                    case 'Entity':
                        //Possible to add (in code) condition to visibility :
                        $criteria['SELECT'][] = new QueryExpression('-1 AS ' . $DB::quoteName('entity'));
                        break;
                    default:
                        if (is_a($itemtype, CommonDBTM::class, true)) {
                            // Read the entity from the item table when it has one, instead of loading an item
                            if ($DB->fieldExists($itemtable, 'entities_id')) {
                                $criteria['SELECT'][] = 'glpi_entities.id AS entity';
                                $criteria['LEFT JOIN'] = [
                                    'glpi_entities' => [
                                        'ON' => [
                                            'glpi_entities' => 'id',
                                            $itemtable      => 'entities_id',
                                        ],
                                    ],
                                ];
                                array_unshift($criteria['ORDERBY'], 'glpi_entities.completename');
                            } else {
                                $criteria['SELECT'][] = new QueryExpression('-1 AS ' . $DB::quoteName('entity'));
                            }
                        }

                        break;
                }

                $linked_iterator = $DB->request($criteria);

                // Type label, the same for every row of this itemtype, computed on the first displayed row
                $type_label = null;

                foreach ($linked_iterator as $data) {
                    if ($type_label === null) {
                        // Show plugin name (is to delete remove any ambiguity)
                        $type_label = '';
                        $pieces = preg_split('/(?=[A-Z])/', (string) $itemtype);
                        if ($pieces[1] == 'Plugin') {
                            $plugin_name = $pieces[2];
                            if (function_exists("plugin_version_" . $plugin_name)) { // For security
                                $tab = call_user_func("plugin_version_" . $plugin_name);
                                $type_label = $tab["name"] . " : ";
                            }
                        }

                        $type_label .= $item->getTypeName(1);
                    }

                    if ($itemtype == 'Softwarelicense') {
                        $soft = new Software();
                        $soft->getFromDB($data['softwares_id']);
                        $data["name"] .= ' - ' . $soft->getName(); //This add name of software
                    } elseif ($itemtype == "PluginResourcesResource") {
                        $data["name"] = formatUserName(
                            $data["id"],
                            "",
                            $data["name"],
                            $data["firstname"],
                        );
                    }

                    $linkname = htmlescape($data[$column] ?? "");

                    if ($_SESSION["glpiis_ids_visible"] || empty($data[$column])) {
                        $linkname = sprintf(__s('%1$s (%2$s)'), $linkname, $data["id"]);
                    }

                    $name = '<a href="' . Toolbox::getItemTypeFormURL($itemtype) . "?id=" . $data["id"] . '">' . $linkname . "</a>";

                    if (
                        $itemtype == 'PluginProjetProjet'
                        || $itemtype == 'PluginResourcesResource'
                    ) {
                        $pieces = preg_split('/(?=[A-Z])/', (string) $itemtype);
                        $plugin_name = $pieces[2];

                        $datas = ["entities_id" => $data["entity"],
                            "ITEM_0"      => $data["name"],
                            "ITEM_0_2"    => $data["id"],
                            "id"          => $data["id"],
                            "META_0"      => $data["name"],
                        ]; //for PluginResourcesResource

                        if (isset($data["is_recursive"])) {
                            $datas["is_recursive"] = $data["is_recursive"];
                        }

                        Plugin::load(strtolower((string) $plugin_name), true);
                        $function_giveitem = 'plugin_' . strtolower((string) $plugin_name) . '_giveItem';
                        if (function_exists($function_giveitem)) { // For security
                            $name = call_user_func($function_giveitem, $itemtype, 1, $datas, 0);
                        }
                    }

                    echo "<tr class='tab_bg_1'>";

                    if ($canedit) {
                        echo "<td width='10'>";
                        if ($item->canUpdate()) {
                            Html::showMassiveActionCheckBox(self::class, $data["IDD"]);
                        }

                        echo "</td>";
                    }

                    echo "<td class='center'>" . $type_label . "</td>";
                    echo "<td " . (isset($data['is_deleted']) && $data['is_deleted'] ? "class='tab_bg_2_2'" : "") . ">" . $name . "</td>";
                    echo "<td class='center'>";

                    $entity = $data['entity'];

                    // Rows selected with "-1 AS entity": the row already holds the item columns ($itemtable.*),
                    // read entities_id from it instead of loading the item
                    if ($entity == -1 && isset($data['entities_id'])) {
                        $entity = $data['entities_id'];
                    }

                    // Many linked items share a few entities: resolve each entity name once
                    $entity_names[$entity] ??= Dropdown::getDropdownName("glpi_entities", $entity);
                    echo htmlescape($entity_names[$entity]);

                    echo "</td>";
                    echo "<td class='center'>" . (isset($data["serial"]) ? htmlescape($data["serial"]) : "-") . "</td>";
                    echo "<td class='center'>" . (isset($data["otherserial"]) ? htmlescape($data["otherserial"]) : "-") . "</td>";
                    echo "</tr>";
                }
            }
        }

        echo "</table>";
        if ($canedit && $number) {
            $massiveactionparams['ontop'] = false;
            Html::showMassiveActions($massiveactionparams);
            Html::closeForm();
        }

        echo "</div>";

        return true;
    }

    /**
     * Add tags to an item
     *
     *
     * @return boolean
     */
    public static function updateItem(CommonDBTM $item, bool $delete_existing_tags = true)
    {
        /** @var DBmysql $DB */
        global $DB;

        if (
            $item->getID()
            && !isset($item->input["_plugin_tag_tag_process_form"])
            && !isset($item->input["_plugin_tag_tag_from_rules"])
            && !isset($item->input["_additional_tags_from_rules"])
            // 'date_creation' is nullable (legacy tickets), empty means not just created
            && ($item::getType() != Ticket::getType() || empty($item->fields['date_creation']) || abs(strtotime((string) $item->fields['date_creation']) - strtotime((string) $_SESSION['glpi_currenttime'])) >= 5)
        ) {
            return true;
        }

        // instanciate needed objects
        $tag      = new PluginTagTag();
        $tag_item = new self();

        // Be careful to not check right if the change is coming from the cron
        if (
            !Session::isCron()
            && !$tag::canUpdate()
            && !isset($item->input["_plugin_tag_tag_from_rules"])
            && !isset($item->input["_additional_tags_from_rules"])
            && !isset($item->input["_plugin_tag_tag_process_form"])
        ) {
            return true;
        }

        if (
            empty($item->input["_plugin_tag_tag_values"])
            && empty($item->input["_plugin_tag_tag_from_rules"])
            && empty($item->input["_additional_tags_from_rules"])
            && empty($item->input["_plugin_tag_tag_process_form"])
        ) {
            return true;
        }

        // Tags coming only from rules ("assign" or "append") are added to existing ones, like actors in core
        if (
            !isset($item->input["_plugin_tag_tag_process_form"])
            && !isset($item->input["_plugin_tag_tag_values"])
        ) {
            $delete_existing_tags = false;
        }

        // create new values
        $tag_values = self::getTagValuesFromInput($item);

        foreach ($tag_values as &$tag_value) {
            if (str_contains((string) $tag_value, "newtag_")) {
                $tag_value = str_replace("newtag_", "", $tag_value);
                $tag_value = $tag->add([
                    'name' => $tag_value,
                ]);
            }
        }

        // process actions
        $existing_tags_ids = [];
        $existing_iterator = $DB->request([
            'SELECT' => ['plugin_tag_tags_id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['items_id' => $item->getID(), 'itemtype' => $item->getType()],
        ]);
        foreach ($existing_iterator as $existing_tag) {
            $existing_tags_ids[] = $existing_tag['plugin_tag_tags_id'];
        }

        $added_tags_ids   = array_diff($tag_values, $existing_tags_ids);
        $removed_tags_ids = $delete_existing_tags ? array_diff($existing_tags_ids, $tag_values) : [];
        if (!Session::isCron()) {
            $removed_tags_ids = self::keepVisibleTags($removed_tags_ids);
        }

        // link tags with the current item
        foreach ($added_tags_ids as $tag_id) {
            $tag_item->add([
                'plugin_tag_tags_id' => $tag_id,
                'items_id' => $item->getID(),
                'itemtype' => $item->getType(),
            ]);
        }

        // unlink all the removed tags with one lookup
        if ($removed_tags_ids !== []) {
            $tag_item->deleteByCriteria([
                'plugin_tag_tags_id' => array_values($removed_tags_ids),
                "items_id" => $item->getID(),
                "itemtype" => $item->getType(),
            ]);
        }

        return true;
    }

    /**
     * Discard tag ids the current user is not allowed to see (entity scope, rights)
     *
     *
     */
    /**
     * Tag values sent with the item: the form values the user can see, then the rules values.
     * Values prefixed with "newtag_" are tags still to be created.
     */
    public static function getTagValuesFromInput(CommonDBTM $item): array
    {
        $tag_values = empty($item->input["_plugin_tag_tag_values"])
         ? []
         : $item->input["_plugin_tag_tag_values"];
        $tag_from_rules = empty($item->input["_plugin_tag_tag_from_rules"])
         ? []
         : [$item->input["_plugin_tag_tag_from_rules"]];
        $additional_tags_from_rules = empty($item->input["_additional_tags_from_rules"])
        ? []
        : $item->input["_additional_tags_from_rules"];
        if (!is_array($tag_values)) {
            // Business rule engine will add value as a unique string that must be converted to array.
            $tag_values = [$tag_values];
        }

        if (!Session::isCron()) {
            $tag_values = self::keepVisibleTags($tag_values);
        }

        return array_merge($tag_values, $tag_from_rules, $additional_tags_from_rules);
    }

    private static function keepVisibleTags(array $tag_values): array
    {
        $tag = new PluginTagTag();

        // Values prefixed with "newtag_" are not persisted yet and are created in the current entity.
        return array_values(array_filter(
            $tag_values,
            static fn($tag_value): bool => !is_numeric($tag_value) || $tag->can((int) $tag_value, READ),
        ));
    }

    /**
     * Delete all tags associated to an item
     *
     * @return boolean
     */
    public static function purgeItem(CommonDBTM $item)
    {
        $tagitem = new self();
        return $tagitem->deleteByCriteria([
            "items_id" => $item->getID(),
            "itemtype" => $item->getType(),
        ]);
    }

    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {

        $itemtypes = array_keys($ma->getItems());
        $itemtype = array_shift($itemtypes);

        switch ($ma->getAction()) {
            case 'addTag':
            case 'removeTag':
                PluginTagTag::showTagDropdown(['itemtype' => $itemtype, 'items_ids' => array_keys($ma->getItems()[$itemtype])]);
                echo Html::submit(_sx('button', 'Save'));
                return true;
        }

        return parent::showMassiveActionsSubForm($ma);
    }

    public static function processMassiveActionsForOneItemtype(
        MassiveAction $ma,
        CommonDBTM $item,
        array $ids,
    ) {
        $input = $ma->getInput();
        switch ($ma->getAction()) {
            case "addTag":
                foreach ($ma->getItems() as $itemtype => $items) {
                    if (is_a($itemtype, CommonDBTM::class, true)) {
                        $object = new $itemtype();
                        foreach ($items as $items_id) {
                            $object->fields['id'] = $items_id;
                            $object->input        = $input;
                            if (self::updateItem($object, false)) {
                                $ma->itemDone($item->getType(), $items_id, MassiveAction::ACTION_OK);
                            } else {
                                $ma->itemDone($item->getType(), $items_id, MassiveAction::ACTION_KO);
                                $ma->addMessage($item->getErrorMessage(ERROR_ON_ACTION));
                            }
                        }
                    }
                }

                break;
            case "removeTag":
                $tagitem = new self();
                foreach ($ma->getItems() as $itemtype => $items) {
                    foreach ($items as $items_id) {
                        if (
                            $tagitem->deleteByCriteria([
                                'items_id'           => $items_id,
                                'itemtype'           => $itemtype,
                                'plugin_tag_tags_id' => $input['_plugin_tag_tag_values'],
                            ])
                        ) {
                            $ma->itemDone($item->getType(), $items_id, MassiveAction::ACTION_OK);
                        } else {
                            $ma->itemDone($item->getType(), $items_id, MassiveAction::ACTION_KO);
                            $ma->addMessage($item->getErrorMessage(ERROR_ON_ACTION));
                        }
                    }
                }

                break;
        }
    }
}
