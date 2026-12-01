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

namespace GlpiPlugin\Tag\Tests\Units;

use CommonITILObject;
use Computer;
use DBmysql;
use Entity;
use GlpiPlugin\Tag\Tests\TagTestCase;
use Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PluginTagTag;
use PluginTagTagItem;
use Search;
use Symfony\Component\DomCrawler\Crawler;
use Ticket;

use function Safe\ob_get_clean;
use function Safe\ob_start;

final class TagTest extends TagTestCase
{
    public function testCheckColorFieldAcceptsValidOrEmptyColor(): void
    {
        $tag = new PluginTagTag();

        $this->assertTrue($tag->checkColorField(['color' => '#FFAA00']));
        $this->assertTrue($tag->checkColorField(['color' => '']));
        $this->assertTrue($tag->checkColorField([]));
    }

    public function testCheckColorFieldRejectsInvalidColor(): void
    {
        $tag = new PluginTagTag();

        $this->assertFalse($tag->checkColorField(['color' => 'red']));
        $this->assertFalse($tag->checkColorField(['color' => '#FFF']));
        $this->assertFalse($tag->checkColorField(['color' => '"><script>alert(1)</script>']));

        $this->hasSessionMessages(ERROR, ['Invalid color format']);
    }

    public function testGetSpecificValueToDisplayEscapesColor(): void
    {
        $malicious = '"><script>alert(1)</script>';

        $output = PluginTagTag::getSpecificValueToDisplay('color', ['color' => $malicious]);

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringContainsString(htmlspecialchars($malicious, ENT_QUOTES, 'UTF-8'), $output);
    }

    public function testAddWhereEscapesValue(): void
    {
        /** @var DBmysql $DB */
        global $DB;

        $val = '" OR "1"="1';

        $where = plugin_tag_addWhere('AND', false, 'PluginTagTag', 6, $val, 'equals');

        $this->assertSame(
            sprintf("`glpi_plugin_tag_tags`.`type_menu` LIKE %s", $DB->quote('%"' . $val . '"%')),
            $where,
        );
    }

    public function testAddHavingEscapesValue(): void
    {
        /** @var DBmysql $DB */
        global $DB;

        $val = 'Ticket" OR "1"="1';

        $having = plugin_tag_addHaving('AND', false, 'PluginTagTag', 6, $val, 0);

        $this->assertSame(
            sprintf("AND `ITEM_0` LIKE %s", $DB->quote('%' . $val . '%')),
            $having,
        );
    }

    public function testGiveItemRendersColorFromSearchDataWithoutDbLookup(): void
    {
        // Tag ids intentionally do not exist in DB: if plugin_tag_giveItem()
        // ever falls back to a getFromDB() call per tag, this fails because
        // the lookup returns nothing and the fallback color/empty name show up instead.
        $data = [
            0 => [
                'count' => 2,
                0 => [
                    'id'    => 999998,
                    'name'  => 'First tag',
                    'color' => '#123456',
                ],
                1 => [
                    'id'    => 999999,
                    'name'  => 'Second tag',
                    'color' => '#abcdef',
                ],
            ],
        ];

        $out = plugin_tag_giveItem('Ticket', PluginTagTag::S_OPTION, $data, 0);

        $this->assertStringContainsString('#123456', $out);
        $this->assertStringContainsString('First tag', $out);
        $this->assertStringContainsString('#abcdef', $out);
        $this->assertStringContainsString('Second tag', $out);
    }

    public function testUpdateAcceptsScalarTypeMenu(): void
    {
        $tag = $this->createItem(
            PluginTagTag::class,
            [
                'name' => 'Massive update test',
                'is_active' => 1,
                'type_menu' => ['Ticket', 'Problem'],
            ],
            ['type_menu'],
        );

        $tag = $this->updateItem(
            PluginTagTag::class,
            $tag->getID(),
            ['type_menu' => 'Ticket'],
            ['type_menu'],
        );

        $this->assertSame('["Ticket"]', $tag->fields['type_menu']);
    }

    public function testSaveButtonOnClosedTicketTargetsTagDropdown(): void
    {
        $this->loginAs(['login' => 'glpi', 'pass' => 'glpi']);

        $ticket = $this->createItem(Ticket::class, [
            'name'        => 'Closed ticket',
            'content'     => 'Closed ticket',
            'entities_id' => $this->getTestRootEntity(true),
        ]);
        $ticket = $this->updateItem(Ticket::class, $ticket->getID(), ['status' => CommonITILObject::CLOSED]);

        ob_start();
        PluginTagTag::showTagDropdown([
            'itemtype' => Ticket::class,
            'id'       => $ticket->getID(),
        ]);
        $html = ob_get_clean();

        $crawler = new Crawler($html);
        $this->assertCount(1, $crawler->filter('#save_tag'));

        // The save button JS reads the values from the tags select matching its dropdown uuid
        $uuid = $crawler->filter('#save_tag')->attr('data-tag-dropdown-uuid');
        $select = $crawler->filter('select[data-glpi-plugin-tag-dropdown-uuid="' . $uuid . '"]');
        $this->assertCount(1, $select);
        $this->assertSame('_plugin_tag_tag_values[]', $select->attr('name'));
    }

    public static function searchOnTagIgnoresOtherItemtypesProvider(): iterable
    {
        yield 'equals' => ['equals', true, ['tagged']];
        yield 'notequals' => ['notequals', true, ['untagged']];
        yield 'contains' => ['contains', false, ['tagged']];
    }

    #[DataProvider('searchOnTagIgnoresOtherItemtypesProvider')]
    public function testSearchOnTagIgnoresOtherItemtypes(string $searchtype, bool $by_id, array $expected): void
    {
        /** @var DBmysql $DB */
        global $DB;

        $this->loginAs(['login' => 'glpi', 'pass' => 'glpi']);
        $entity = $this->getTestRootEntity(true);
        $tag_id = $this->createTag('Search itemtype tag', ['Computer']);

        $prefix = uniqid('tagsearch-');
        $tagged = $this->createItem(Computer::class, ['name' => $prefix . ' tagged', 'entities_id' => $entity]);
        $untagged = $this->createItem(Computer::class, ['name' => $prefix . ' untagged', 'entities_id' => $entity]);
        $links = [
            [Computer::class, $tagged->getID()],
            // Another itemtype sharing the untagged computer ID must not match
            [Phone::class, $untagged->getID()],
        ];
        foreach ($links as [$itemtype, $items_id]) {
            $DB->insert(PluginTagTagItem::getTable(), [
                'plugin_tag_tags_id' => $tag_id,
                'itemtype'           => $itemtype,
                'items_id'           => $items_id,
            ]);
        }

        $data = Search::getDatas(Computer::class, [
            'criteria' => [
                ['field' => 1, 'searchtype' => 'contains', 'value' => $prefix],
                [
                    'link'       => 'AND',
                    'field'      => PluginTagTag::S_OPTION,
                    'searchtype' => $searchtype,
                    'value'      => $by_id ? $tag_id : 'Search itemtype tag',
                ],
            ],
        ], [1]);

        $names = array_column(array_column($data['data']['rows'], 'raw'), 'ITEM_Computer_1');
        $this->assertSame(array_map(fn($name) => sprintf('%s %s', $prefix, $name), $expected), $names);
    }

    public function testTagIsMovedWhenItsEntityIsReplaced(): void
    {
        $this->login();
        $root_id = getItemByTypeName(Entity::class, '_test_root_entity', true);

        $entity = $this->createItem(Entity::class, [
            'name'        => __FUNCTION__,
            'entities_id' => $root_id,
        ]);
        $tag = $this->createItem(PluginTagTag::class, [
            'name'        => __FUNCTION__,
            'entities_id' => $entity->getID(),
        ]);

        $this->assertTrue($entity->isUsed());

        $this->assertTrue($entity->delete(['id' => $entity->getID(), '_replace_by' => $root_id], true));
        $this->assertTrue($tag->getFromDB($tag->getID()));
        $this->assertSame($root_id, $tag->fields['entities_id']);
    }

    public function testShowForItemDisplaysTheTagsFieldOncePerItem(): void
    {
        $this->loginAs(['login' => 'glpi', 'pass' => 'glpi']);
        $this->createTag('OncePerItemTag');

        $ticket = $this->createItem(Ticket::class, [
            'name'        => 'Ticket with a form hook called twice',
            'content'     => 'Ticket with a form hook called twice',
            'entities_id' => $this->getTestRootEntity(true),
        ]);
        $other_ticket = Ticket::getById($ticket->getID());

        ob_start();
        PluginTagTag::showForItem(['item' => $ticket]);
        PluginTagTag::showForItem(['item' => $ticket]);
        $same_item_html = ob_get_clean();

        ob_start();
        PluginTagTag::showForItem(['item' => $other_ticket]);
        $other_item_html = ob_get_clean();

        $this->assertCount(1, (new Crawler($same_item_html))->filter('select[name="_plugin_tag_tag_values[]"]'));
        $this->assertCount(1, (new Crawler($other_item_html))->filter('select[name="_plugin_tag_tag_values[]"]'));
    }
}
