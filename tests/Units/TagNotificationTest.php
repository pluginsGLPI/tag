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

use Change;
use CommonITILObject;
use GlpiPlugin\Tag\Tests\TagTestCase;
use NotificationTarget;
use NotificationTemplate;
use NotificationTemplateTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PluginTagTag;
use PluginTagTagItem;
use Problem;
use QueuedNotification;
use Ticket;

final class TagNotificationTest extends TagTestCase
{
    public static function itilItemtypesProvider(): iterable
    {
        yield 'ticket' => [Ticket::class];
        yield 'change' => [Change::class];
        yield 'problem' => [Problem::class];
    }

    /**
     * @param class-string<CommonITILObject> $itemtype
     */
    #[DataProvider('itilItemtypesProvider')]
    public function testNotificationDataContainsItemTags(string $itemtype): void
    {
        $this->login();

        $zeta  = $this->createTag('Zeta', [$itemtype]);
        $alpha = $this->createItem(PluginTagTag::class, [
            'name'      => 'Alpha',
            'is_active' => 1,
            'color'     => '#ff0000',
            'type_menu' => [$itemtype],
        ], ['type_menu'])->getID();
        $other = $this->createTag('Other', [$itemtype]);

        $item = $this->createItem($itemtype, ['name' => 'Tagged item', 'content' => 'Content']);
        $other_item = $this->createItem($itemtype, ['name' => 'Other item', 'content' => 'Content']);
        foreach ([[$item, $zeta], [$item, $alpha], [$other_item, $other]] as [$tagged_item, $tag]) {
            $this->createItem(PluginTagTagItem::class, [
                'plugin_tag_tags_id' => $tag,
                'itemtype'           => $itemtype,
                'items_id'           => $tagged_item->getID(),
            ]);
        }

        $data = $this->getNotificationData($item);

        $this->assertSame('Alpha, Zeta', $data['##tag.names##']);
        $this->assertSame([
            ['##tag.name##' => 'Alpha', '##tag.color##' => '#ff0000'],
            ['##tag.name##' => 'Zeta', '##tag.color##' => ''],
        ], $data['tags']);
        $this->assertArrayHasKey('##lang.tag.names##', $data);

        $this->assertSame(
            'Alpha, Zeta | Alpha(#ff0000);Zeta();',
            NotificationTemplate::process(
                '##tag.names## | ##FOREACHtags####tag.name##(##tag.color##);##ENDFOREACHtags##',
                $data,
            ),
        );
    }

    public function testNewTicketNotificationContainsTagsSentOnCreation(): void
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        $this->login();
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;

        $translation = new NotificationTemplateTranslation();
        $this->assertTrue($translation->getFromDBByCrit([
            'notificationtemplates_id' => getItemByTypeName(NotificationTemplate::class, 'Tickets', true),
        ]));
        $this->updateItem(NotificationTemplateTranslation::class, $translation->getID(), [
            'subject'      => 'Tags: ##tag.names##',
            'content_text' => $translation->fields['content_text'],
            'content_html' => $translation->fields['content_html'],
        ], ['content_html']);

        $zeta  = $this->createTag('Zeta');
        $alpha = $this->createTag('Alpha');

        $ticket = $this->createItem(Ticket::class, [
            'name'    => 'Tagged ticket',
            'content' => 'Content',
            '_plugin_tag_tag_process_form' => 1,
            '_plugin_tag_tag_values' => [$zeta, $alpha],
        ]);
        $this->isItemTagged($ticket, $zeta);

        $queued = (new QueuedNotification())->find([
            'itemtype' => Ticket::class,
            'items_id' => $ticket->getID(),
            'event'    => 'new',
        ]);
        $this->assertNotEmpty($queued);
        foreach ($queued as $notification) {
            $this->assertStringEndsWith('Tags: Alpha, Zeta', $notification['name']);
        }
    }

    public function testNotificationDataWithoutTags(): void
    {
        $this->login();

        $ticket = $this->createItem(Ticket::class, [
            'name'    => 'Untagged ticket',
            'content' => 'Content',
        ]);

        $data = $this->getNotificationData($ticket);

        $this->assertSame('', $data['##tag.names##']);
        $this->assertSame([], $data['tags']);
    }

    private function getNotificationData(CommonITILObject $item): array
    {
        $target = NotificationTarget::getInstance($item, 'new', []);
        $this->assertInstanceOf(NotificationTarget::class, $target);

        return $target->getForTemplate('new', ['additionnaloption' => ['usertype' => NotificationTarget::GLPI_USER]]);
    }
}
