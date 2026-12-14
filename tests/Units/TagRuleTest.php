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

use Glpi\Tests\RuleBuilder;
use GlpiPlugin\Tag\Tests\TagTestCase;
use Change;
use CommonITILObject;
use Group;
use Group_User;
use PHPUnit\Framework\Attributes\DataProvider;
use Problem;
use Rule;
use RuleAction;
use RuleChange;
use RuleCriteria;
use RuleProblem;
use RuleTicket;
use Ticket;

use function Safe\strtotime;

final class TagRuleTest extends TagTestCase
{
    private const SELF_SERVICE_USER = ['login' => 'post-only', 'pass' => 'postonly'];

    private const TECH_USER = ['login' => 'tech', 'pass' => 'tech'];

    public function testRuleApplyingTagSelfServiceUser(): void
    {
        $user_id = $this->loginAs(self::SELF_SERVICE_USER);
        $tagID = $this->createTag('TicketTag');
        $this->createTagRule($tagID);
        $ticket = $this->createTicket(
            [
                'name' => 'Ticket add Tag',
                'content' => 'Ticket Add Tag',
                '_users_id_assign'   => $user_id,
            ],
        );
        $this->isItemTagged($ticket, $tagID);
    }

    public function testRuleApplyingTagTechnicianUser(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);
        $tagID = $this->createTag('TicketTag');
        $this->createTagRule($tagID);
        $ticket = $this->createTicket(
            [
                'name' => 'Ticket add Tag',
                'content' => 'Ticket Add Tag',
                '_users_id_assign'   => $user_id,
            ],
        );
        $this->isItemTagged($ticket, $tagID);
    }

    public function testManualTagAndRuleBasedTag(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);
        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');
        $this->createTagRule($tagID1);
        $ticket = $this->createTicket(
            [
                'name' => 'Ticket add Tag',
                'content' => 'Ticket Add Tag',
                '_users_id_assign'   => $user_id,
                '_plugin_tag_tag_values' => [$tagID2],
            ],
        );
        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID2);
    }

    public function testMultipleRulesAppendingTags(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');

        $this->createTagRule($tagID1, 'content', 'Tag1', 'assign');

        $this->createTagRule($tagID2, 'content', 'Tag2', 'append');

        $ticket = $this->createTicket(
            [
                'name' => 'Ticket add Tag',
                'content' => 'Add Tag1 & Tag2',
                '_users_id_assign' => $user_id,
            ],
        );

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID2);
    }

    public function testAssignTagOnTicketCreation(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');

        $this->createTagRule($tagID1, 'name', 'Add Tag', 'assign', RuleTicket::ONADD);

        $ticket = $this->createTicket([
            'name' => 'Ticket add Tag',
            'content' => 'Test Content',
            '_users_id_assign' => $user_id,
            '_plugin_tag_tag_values' => [$tagID2],
        ]);

        $this->isItemTagged($ticket, $tagID1);

        $this->isItemTagged($ticket, $tagID2);
    }

    public function testAppendTagOnTicketCreation(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');

        $this->createTagRule($tagID1, 'name', 'Add Tag', 'append', RuleTicket::ONADD);

        $ticket = $this->createTicket([
            'name' => 'Ticket add Tag',
            'content' => 'Test Content',
            '_users_id_assign' => $user_id,
            '_plugin_tag_tag_values' => [$tagID2],
        ]);

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID2);
    }

    public function testAssignOverridesPreviousTags(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');
        $tagID3 = $this->createTag('TicketTag3');

        $ticket = $this->createTicket([
            'name' => 'Ticket Test',
            'content' => 'Initial content',
            '_users_id_assign' => $user_id,
            '_plugin_tag_tag_values' => [$tagID2],
        ]);

        $this->isItemTagged($ticket, $tagID2);

        $this->createTagRule($tagID1, 'content', 'Updated content', 'assign', RuleTicket::ONUPDATE);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated content',
            '_plugin_tag_tag_values' => [$tagID3],
        ]);

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemNotTagged($ticket, $tagID2);
        $this->isItemTagged($ticket, $tagID3);
    }

    public function testAppendPreservesPreviousTags(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('TicketTag1');
        $tagID2 = $this->createTag('TicketTag2');
        $tagID3 = $this->createTag('TicketTag3');

        $ticket = $this->createTicket([
            'name' => 'Ticket Test',
            'content' => 'Initial content',
            '_users_id_assign' => $user_id,
            '_plugin_tag_tag_values' => [$tagID2],
        ]);

        $this->isItemTagged($ticket, $tagID2);

        $this->createTagRule($tagID1, 'content', 'Updated content', 'append', RuleTicket::ONUPDATE);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated content',
            '_plugin_tag_tag_values' => [$tagID2, $tagID3],
        ]);

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID2);
        $this->isItemTagged($ticket, $tagID3);
    }

    public function testMultipleRulesWithDifferentActions(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('RuleTag1');
        $tagID2 = $this->createTag('RuleTag2');
        $tagID3 = $this->createTag('ManualTag');

        $this->createTagRule($tagID1, 'name', 'Multiple Rules', 'assign', RuleTicket::ONADD);

        $this->createTagRule($tagID2, 'content', 'Updated for multiple rules', 'append', RuleTicket::ONUPDATE);

        $ticket = $this->createTicket([
            'name' => 'Multiple Rules Test',
            'content' => 'Initial content',
            '_users_id_assign' => $user_id,
            '_plugin_tag_tag_values' => [$tagID3],
        ]);

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID3);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated for multiple rules',
            '_plugin_tag_tag_values' => [$tagID1, $tagID3],
        ]);

        $this->isItemTagged($ticket, $tagID1);
        $this->isItemTagged($ticket, $tagID2);
        $this->isItemTagged($ticket, $tagID3);
    }

    public function testUpdateTicketWithOnlyActor(): void
    {
        $user_id = $this->loginAs(self::TECH_USER);

        $tagID1 = $this->createTag('RuleTag1');

        $user_id_2 = getItemByTypeName('User', 'post-only', true);

        $group = new Group();
        $group->add([
            'name' => 'Group for post-only',
        ]);

        $group_user = new Group_User();
        $group_user->add([
            'groups_id' => $group->getID(),
            'users_id' => $user_id_2,
        ]);

        $this->createTagRule(
            $tagID1,
            '_groups_id_of_requester',
            $group->getID(),
            'assign',
            RuleTicket::ONUPDATE,
            Rule::PATTERN_IS,
        );

        $ticket = $this->createTicket([
            'name' => 'Update Ticket with Actor',
            'content' => 'Initial content',
            '_users_id_requester' => $user_id,
        ]);

        $this->isItemNotTagged($ticket, $tagID1);

        $this->updateTicket($ticket->getID(), [
            '_users_id_requester' => $user_id_2,
        ]);

        $this->isItemTagged($ticket, $tagID1);
    }

    public static function tagRuleActionOnUpdateKeepsExistingTagsProvider(): iterable
    {
        yield 'assign' => [
            'action_type' => 'assign',
        ];

        yield 'append' => [
            'action_type' => 'append',
        ];
    }

    #[DataProvider('tagRuleActionOnUpdateKeepsExistingTagsProvider')]
    public function testTagRuleActionOnUpdateKeepsExistingTags(string $action_type): void
    {
        $this->login();

        $tag1 = $this->createTag('Tag1');
        $tag2 = $this->createTag('Tag2');

        $ticket = $this->createTicket([
            'name' => 'Older ticket',
            'content' => 'Initial content',
            '_plugin_tag_tag_values' => [$tag1],
        ]);
        $this->isItemTagged($ticket, $tag1);
        $this->isItemNotTagged($ticket, $tag2);

        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', strtotime($_SESSION['glpi_currenttime']) + 60);

        $this->createTagRule($tag2, 'content', 'Updated content', $action_type, RuleTicket::ONUPDATE);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated content',
        ]);

        $this->isItemTagged($ticket, $tag1);
        $this->isItemTagged($ticket, $tag2);
    }

    public static function multipleTagRuleActionsOnUpdateProvider(): iterable
    {
        yield 'append then append keeps both rule tags' => [
            'first_action_type'      => 'append',
            'second_action_type'     => 'append',
        ];

        yield 'append then assign keeps only the assigned tag' => [
            'first_action_type'      => 'append',
            'second_action_type'     => 'assign',
        ];

        yield 'assign then append keeps both rule tags' => [
            'first_action_type'      => 'assign',
            'second_action_type'     => 'append',
        ];

        yield 'assign then assign keeps only the last assigned tag' => [
            'first_action_type'      => 'assign',
            'second_action_type'     => 'assign',
        ];
    }

    #[DataProvider('multipleTagRuleActionsOnUpdateProvider')]
    public function testMultipleTagRuleActionsOnUpdate(
        string $first_action_type,
        string $second_action_type,
    ): void {
        $this->login();

        $tag1 = $this->createTag('Tag1');
        $tag2 = $this->createTag('Tag2');
        $tag3 = $this->createTag('Tag3');

        $ticket = $this->createTicket([
            'name' => 'Older ticket',
            'content' => 'Initial content',
            '_plugin_tag_tag_values' => [$tag1],
        ]);
        $this->isItemTagged($ticket, $tag1);

        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', strtotime($_SESSION['glpi_currenttime']) + 60);

        // "assign" replaces the tags set by previous rule actions, "append" adds to them
        $rules_id = $this->createTagRule($tag2, 'content', 'Updated content', $first_action_type, RuleTicket::ONUPDATE);
        $this->createItem(RuleAction::class, [
            'rules_id'    => $rules_id,
            'action_type' => $second_action_type,
            'field'       => '_plugin_tag_tag_from_rules',
            'value'       => $tag3,
        ]);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated content',
        ]);

        $this->isItemTagged($ticket, $tag1);
        if ($second_action_type === 'append') {
            $this->isItemTagged($ticket, $tag2);
        } else {
            $this->isItemNotTagged($ticket, $tag2);
        }

        $this->isItemTagged($ticket, $tag3);
    }

    public function testUpdateWithoutTagInputKeepsTags(): void
    {
        $this->login();

        $tag1 = $this->createTag('Tag1');

        $ticket = $this->createTicket([
            'name' => 'Ticket',
            'content' => 'Initial content',
            '_plugin_tag_tag_values' => [$tag1],
        ]);
        $this->isItemTagged($ticket, $tag1);

        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', strtotime($_SESSION['glpi_currenttime']) + 60);

        $this->updateTicket($ticket->getID(), [
            'content' => 'Updated content',
        ]);

        $this->isItemTagged($ticket, $tag1);
    }

    public function testUpdateFromFormRemovesTags(): void
    {
        $this->login();

        $tag1 = $this->createTag('Tag1');
        $tag2 = $this->createTag('Tag2');

        $ticket = $this->createTicket([
            'name' => 'Ticket',
            'content' => 'Initial content',
            '_plugin_tag_tag_values' => [$tag1, $tag2],
        ]);
        $this->isItemTagged($ticket, $tag1);
        $this->isItemTagged($ticket, $tag2);

        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', strtotime($_SESSION['glpi_currenttime']) + 60);

        $this->updateTicket($ticket->getID(), [
            '_plugin_tag_tag_process_form' => 1,
            '_plugin_tag_tag_values' => [$tag2],
        ]);

        $this->isItemNotTagged($ticket, $tag1);
        $this->isItemTagged($ticket, $tag2);
    }

    public function testTagCriterionOnAdd(): void
    {
        $this->login();

        $tag = $this->createTag('CriterionTag');
        $this->createRule(
            (new RuleBuilder('Tag criterion'))
                ->setEntity(0)
                ->setCondtion(RuleTicket::ONADD)
                ->addCriteria('_plugin_tag_tags_id', Rule::PATTERN_IS, $tag)
                ->addAction('assign', 'urgency', 5),
        );

        $tagged = $this->createTicket([
            'name' => 'Tagged ticket',
            'content' => 'Content',
            '_plugin_tag_tag_values' => [$tag],
        ]);
        $this->assertSame(5, (int) $tagged->fields['urgency']);

        $untagged = $this->createTicket([
            'name' => 'Untagged ticket',
            'content' => 'Content',
        ]);
        $this->assertNotSame(5, (int) $untagged->fields['urgency']);
    }

    public function testTagCriterionOnUpdateUsesStoredTags(): void
    {
        $this->login();

        $tag = $this->createTag('CriterionTag');

        $tagged = $this->createTicket([
            'name' => 'Tagged ticket',
            'content' => 'Initial content',
            '_plugin_tag_tag_values' => [$tag],
        ]);
        $untagged = $this->createTicket([
            'name' => 'Untagged ticket',
            'content' => 'Initial content',
        ]);

        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', strtotime($_SESSION['glpi_currenttime']) + 60);

        $this->createRule(
            (new RuleBuilder('Tag criterion on update'))
                ->setEntity(0)
                ->setCondtion(RuleTicket::ONUPDATE)
                ->addCriteria('content', Rule::PATTERN_CONTAIN, 'Updated')
                ->addCriteria('_plugin_tag_tags_id', Rule::PATTERN_IS, $tag)
                ->addAction('assign', 'urgency', 5),
        );

        foreach ([$tagged, $untagged] as $ticket) {
            $this->updateTicket($ticket->getID(), ['content' => 'Updated content']);
            $ticket->getFromDB($ticket->getID());
        }

        $this->assertSame(5, (int) $tagged->fields['urgency']);
        $this->assertNotSame(5, (int) $untagged->fields['urgency']);
        $this->isItemTagged($tagged, $tag);
    }

    public function testTagCriterionIsNot(): void
    {
        $this->login();

        $tag = $this->createTag('CriterionTag');
        $other_tag = $this->createTag('OtherTag');
        $this->createRule(
            (new RuleBuilder('Tag criterion is not'))
                ->setEntity(0)
                ->setCondtion(RuleTicket::ONADD)
                ->addCriteria('_plugin_tag_tags_id', Rule::PATTERN_IS_NOT, $tag)
                ->addAction('assign', 'urgency', 5),
        );

        $tagged = $this->createTicket([
            'name' => 'Tagged ticket',
            'content' => 'Content',
            '_plugin_tag_tag_values' => [$other_tag, $tag],
        ]);
        $this->assertNotSame(5, (int) $tagged->fields['urgency']);

        $other = $this->createTicket([
            'name' => 'Other ticket',
            'content' => 'Content',
            '_plugin_tag_tag_values' => [$other_tag],
        ]);
        $this->assertSame(5, (int) $other->fields['urgency']);
    }

    public static function itilRuleTypesProvider(): iterable
    {
        yield 'change' => [RuleChange::class, Change::class];
        yield 'problem' => [RuleProblem::class, Problem::class];
    }

    /**
     * @param class-string<Rule> $rule_type
     * @param class-string<CommonITILObject> $itemtype
     */
    #[DataProvider('itilRuleTypesProvider')]
    public function testRuleActionAndCriterionOnOtherItilObjects(string $rule_type, string $itemtype): void
    {
        $this->login();

        $rule_tag = $this->createTag('RuleTag', [$itemtype]);
        $criterion_tag = $this->createTag('CriterionTag', [$itemtype]);
        $this->createRule(
            (new RuleBuilder('Tag rule', $rule_type))
                ->setEntity(0)
                ->setCondtion($rule_type::ONADD)
                ->addCriteria('_plugin_tag_tags_id', Rule::PATTERN_IS, $criterion_tag)
                ->addAction('assign', '_plugin_tag_tag_from_rules', $rule_tag),
        );

        $item = $this->createItem($itemtype, [
            'name' => 'Tagged item',
            'content' => 'Content',
            '_plugin_tag_tag_values' => [$criterion_tag],
        ]);
        $this->isItemTagged($item, $criterion_tag);
        $this->isItemTagged($item, $rule_tag);

        $untagged = $this->createItem($itemtype, [
            'name' => 'Untagged item',
            'content' => 'Content',
        ]);
        $this->isItemNotTagged($untagged, $rule_tag);
    }

    private function createTagRule(
        int $tagID,
        string $criteria_field = 'name',
        $criteria_pattern = 'Add Tag',
        string $action_type = 'assign',
        int $condition = RuleTicket::ONADD,
        int $criteria_condition = Rule::PATTERN_CONTAIN,
    ): int {
        $rule       = new Rule();
        $criteria   = new RuleCriteria();
        $action     = new RuleAction();

        $rules_id = $rule->add([
            'name'        => 'Rule for tag ' . $tagID,
            'is_active'   => 1,
            'entities_id' => 0,
            'sub_type'    => 'RuleTicket',
            'match'       => Rule::AND_MATCHING,
            'condition'   => $condition,
            'description' => '',
        ]);
        $this->assertGreaterThan(0, (int) $rules_id);

        $this->assertGreaterThan(
            0,
            (int) $criteria->add([
                'rules_id'  => $rules_id,
                'criteria'  => $criteria_field,
                'condition' => $criteria_condition,
                'pattern'   => $criteria_pattern,
            ]),
        );

        $this->assertGreaterThan(
            0,
            (int) $action->add([
                'rules_id'    => $rules_id,
                'action_type' => $action_type,
                'field'       => '_plugin_tag_tag_from_rules',
                'value'       => $tagID,
            ]),
        );

        $this->assertTrue($rule->getRuleWithCriteriasAndActions($rules_id, true, true));
        $this->assertCount(1, $rule->criterias);
        $this->assertCount(1, $rule->actions);

        return $rules_id;
    }

    private function createTicket(array $data): Ticket
    {
        $ticket = new Ticket();
        $ticket->add($data);
        $this->assertGreaterThan(0, $ticket->getID());

        return $ticket;
    }

    private function updateTicket(int $ticket_id, array $data): void
    {
        $ticket = new Ticket();
        $ticket->getFromDB($ticket_id);
        $data['id'] = $ticket_id;
        $this->assertTrue($ticket->update($data));

        $ticket->getFromDB($ticket_id);
    }
}
