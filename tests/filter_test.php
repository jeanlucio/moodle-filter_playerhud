<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace filter_playerhud;

use advanced_testcase;
use core_useragent;
use filter_playerhud\output\assets;
use filter_playerhud\output\widget;
use filter_playerhud\privacy\provider;
use filter_playerhud\text_filter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/filter/playerhud/tests/fixtures/wakeup_probe.php');

/**
 * Tests for the PlayerHUD text filter.
 *
 * @package    filter_playerhud
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \filter_playerhud\output\render
 * @covers \filter_playerhud\output\widget
 */
final class filter_test extends advanced_testcase {
    /**
     * Setups a complete Moodle course environment with a logged-in user,
     * a block instance, and basic item structures to satisfy the filter requirements.
     *
     * @return array Array containing the context, instance ID, item ID, and user object.
     */
    protected function setup_environment(): array {
        global $DB, $COURSE;

        // 1. Create Course and Context.
        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course; // Force global COURSE to bypass SITEID security check.
        $coursecontext = \context_course::instance($course->id);

        // 2. Create User and Log in.
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // 3. Create a real block instance.
        $bi = new \stdClass();
        $bi->blockname = 'playerhud';
        $bi->parentcontextid = $coursecontext->id;
        $bi->showinsubcontexts = 0;
        $bi->pagetypepattern = 'course-view-*';
        $bi->subpagepattern = null;
        $bi->defaultregion = 'side-pre';
        $bi->defaultweight = 0;
        $bi->configdata = base64_encode(serialize(new \stdClass()));
        $bi->timecreated = time();
        $bi->timemodified = time();
        $instanceid = $DB->insert_record('block_instances', $bi);

        // 4. Create PlayerHUD user profile (Active gamification).
        $player = new \stdClass();
        $player->blockinstanceid = $instanceid;
        $player->userid = $user->id;
        $player->currentxp = 0;
        $player->enable_gamification = 1;
        $player->ranking_visibility = 1;
        $player->timecreated = time();
        $player->timemodified = time();
        $DB->insert_record('block_playerhud_user', $player);

        // 5. Create a Dummy Item.
        $item = new \stdClass();
        $item->blockinstanceid = $instanceid;
        $item->name = 'Test Item';
        $item->xp = 100;
        $item->image = '';
        $item->description = '';
        $item->enabled = 1;
        $item->secret = 0;
        $item->timecreated = time();
        $item->timemodified = time();
        $itemid = $DB->insert_record('block_playerhud_items', $item);

        return [$coursecontext, $instanceid, $itemid, $user];
    }

    /**
     * Tear down the test environment.
     * Cleans up static caches to prevent data leaking between tests.
     */
    protected function tearDown(): void {
        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();
        parent::tearDown();
    }

    /**
     * Test that shortcodes are properly parsed into HTML.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_parsing(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        // Create a Drop for the shortcode.
        $drop = new \stdClass();
        $drop->blockinstanceid = $instanceid;
        $drop->itemid = $itemid;
        $drop->name = 'Test Drop';
        $drop->maxusage = 1;
        $drop->respawntime = 0;
        $drop->code = 'XPTO123';
        $drop->timecreated = time();
        $drop->timemodified = time();
        $DB->insert_record('block_playerhud_drops', $drop);

        $filter = new text_filter($context, []);
        $inputtext = 'Here is a drop: [PLAYERHUD_DROP code=XPTO123] in the middle.';
        $filteredtext = $filter->filter($inputtext);

        // Assert the shortcode was removed and replaced with the plugin's HTML button.
        $this->assertStringNotContainsString('[PLAYERHUD_DROP code=XPTO123]', $filteredtext);
        $this->assertStringContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * Test filter performance to ensure Zero N+1 Queries (Bulk Fetching).
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_performance_zero_n1(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $codes = ['CODE1', 'CODE2', 'CODE3', 'CODE4', 'CODE5'];
        foreach ($codes as $code) {
            $drop = new \stdClass();
            $drop->blockinstanceid = $instanceid;
            $drop->itemid = $itemid;
            $drop->name = 'Test Drop ' . $code;
            $drop->maxusage = 1;
            $drop->respawntime = 0;
            $drop->code = $code;
            $drop->timecreated = time();
            $drop->timemodified = time();
            $DB->insert_record('block_playerhud_drops', $drop);
        }

        $filter = new text_filter($context, []);
        $inputtext = '
            Drop 1: [PLAYERHUD_DROP code=CODE1]
            Drop 2: [PLAYERHUD_DROP code=CODE2]
            Drop 3: [PLAYERHUD_DROP code=CODE3]
            Drop 4: [PLAYERHUD_DROP code=CODE4]
            Drop 5: [PLAYERHUD_DROP code=CODE5]
        ';

        // 1. WARM UP (Moodle Warmup)
        // Forces Moodle core to fetch and cache all translation strings, Mustache templates, and contexts.
        $filter->filter('Warmup [PLAYERHUD_DROP code=CODE1]');

        // 2. Clear ONLY our plugin's static cache to simulate a new page load (keeping Moodle warm).
        \filter_playerhud\text_filter::reset_caches();
        \filter_playerhud\output\render::reset_caches();

        // 3. Start the Database timer
        $readsbefore = $DB->perf_get_reads();

        // 4. Run the filter for 5 simultaneous drops!
        $filter->filter($inputtext);

        // 5. Calculate total reads
        $readsafter = $DB->perf_get_reads();
        $totalreads = $readsafter - $readsbefore;

        // 6. The Architectural Assertion:
        // A perfect O(1) architecture makes exactly 5 base queries for the entire page:
        // (1 Block + 1 Filter User + 1 Drops Batch + 1 File Storage + 1 Inventory Batch)
        // The render player query is eliminated by populate_player_cache() in text_filter.
        // The RPG class query is skipped because test items have required_class_id = '0'.
        // If they were separate (N+1) queries, it would result in more than 25 reads.
        $this->assertLessThanOrEqual(5, $totalreads, "The filter is making $totalreads DB queries! Possible N+1 issue detected.");
    }

    /**
     * A drop's media, once bulk-loaded by an earlier preload_data() batch in the same request
     * (e.g. two separate text blocks on the same page, like a forum post's intro and its own
     * content), must still be served from cache in a later render — not silently dropped by a
     * second, unrelated batch overwriting the whole media cache instead of merging into it.
     *
     * @covers \filter_playerhud\output\render::preload_data
     */
    public function test_media_cache_survives_a_later_unrelated_preload_batch(): void {
        global $DB, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $course = get_course($context->instanceid);

        $otheritem = new \stdClass();
        $otheritem->blockinstanceid = $instanceid;
        $otheritem->name = 'Other Item';
        $otheritem->xp = 50;
        $otheritem->image = '';
        $otheritem->description = '';
        $otheritem->enabled = 1;
        $otheritem->secret = 0;
        $otheritem->timecreated = time();
        $otheritem->timemodified = time();
        $otheritemid = $DB->insert_record('block_playerhud_items', $otheritem);

        $drop = new \stdClass();
        $drop->blockinstanceid = $instanceid;
        $drop->itemid = $itemid;
        $drop->name = 'First batch drop';
        $drop->maxusage = 1;
        $drop->respawntime = 0;
        $drop->code = 'FIRSTBATCH';
        $drop->timecreated = time();
        $drop->timemodified = time();
        $DB->insert_record('block_playerhud_drops', $drop);

        $otherdrop = new \stdClass();
        $otherdrop->blockinstanceid = $instanceid;
        $otherdrop->itemid = $otheritemid;
        $otherdrop->name = 'Second batch drop';
        $otherdrop->maxusage = 1;
        $otherdrop->respawntime = 0;
        $otherdrop->code = 'SECONDBATCH';
        $otherdrop->timecreated = time();
        $otherdrop->timemodified = time();
        $DB->insert_record('block_playerhud_drops', $otherdrop);

        $filter = new text_filter($context, []);

        // Warm up Moodle core caches, then reset only this plugin's static state.
        $filter->filter('Warmup [PLAYERHUD_DROP code=FIRSTBATCH]');
        \filter_playerhud\text_filter::reset_caches();
        \filter_playerhud\output\render::reset_caches();

        // A successful render's asset-injection branch (js_call_amd()/strings_for_js()) leaves
        // $COURSE pointing back at the site course as a side effect of $PAGE's own lazy init in
        // this bare PHPUnit context — restore it before every subsequent call, matching what a
        // real page render keeps stable throughout a single request.
        $COURSE = $course;

        // Batch 1: preloads FIRSTBATCH's drop and its item's media.
        $filter->filter('[PLAYERHUD_DROP code=FIRSTBATCH]');
        $COURSE = $course;

        // Batch 2: a completely unrelated code, in a separate filter() call — simulating a
        // second text block on the same page. With the bug, this call's media preload
        // (self::$dropmediacache = ...) wipes out FIRSTBATCH's item media collected above.
        $filter->filter('[PLAYERHUD_DROP code=SECONDBATCH]');
        $COURSE = $course;

        // Batch 3: FIRSTBATCH's code again (e.g. the same drop referenced twice on the page).
        // The idempotency guard skips re-querying its drop row, so this render must be served
        // entirely from cache — including its media. The single expected read is
        // text_filter::filter()'s own player-status lookup, which is not cached across separate
        // filter() calls by design (it re-checks gamification status on every call) and is
        // unrelated to the media-cache bug this test targets; a second read here would mean the
        // media fallback fired, i.e. self::$dropmediacache lost FIRSTBATCH's item media.
        $readsbefore = $DB->perf_get_reads();
        $filteredtext = $filter->filter('[PLAYERHUD_DROP code=FIRSTBATCH]');
        $readsafter = $DB->perf_get_reads();

        $this->assertStringContainsString('ph-action-collect', $filteredtext);
        $this->assertSame(
            1,
            $readsafter - $readsbefore,
            'Re-rendering an already-preloaded drop must not query the file storage again — ' .
            'its media should still be in self::$dropmediacache from batch 1.'
        );
    }

    /**
     * Test Security: Shortcode must disappear if gamification is paused.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_visibility_paused(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();

        $drop = new \stdClass();
        $drop->blockinstanceid = $instanceid;
        $drop->itemid = $itemid;
        $drop->name = 'Test Drop';
        $drop->maxusage = 1;
        $drop->respawntime = 0;
        $drop->code = 'HIDE123';
        $drop->timecreated = time();
        $drop->timemodified = time();
        $DB->insert_record('block_playerhud_drops', $drop);

        // Disable gamification for this specific user.
        $player = $DB->get_record('block_playerhud_user', ['blockinstanceid' => $instanceid, 'userid' => $user->id]);
        $player->enable_gamification = 0;
        $DB->update_record('block_playerhud_user', $player);

        $filter = new text_filter($context, []);
        $inputtext = 'Here is a drop: [PLAYERHUD_DROP code=HIDE123] hidden.';
        $filteredtext = $filter->filter($inputtext);

        // Because gamification is paused, it should strip the shortcode and NOT render the button.
        $this->assertStringNotContainsString('[PLAYERHUD_DROP code=HIDE123]', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
        $this->assertEquals('Here is a drop:  hidden.', $filteredtext);
    }

    /**
     * Helper to insert a drop row for a given item.
     *
     * @param int $instanceid The block instance ID.
     * @param int $itemid The item ID the drop yields.
     * @param string $code The drop collection code.
     * @param int $maxusage Maximum number of collections (0 = unlimited).
     * @param int $respawntime Cooldown in seconds before recollection (0 = none).
     * @param int $value Quantity granted per collection.
     * @return int The new drop ID.
     */
    protected function create_drop(
        int $instanceid,
        int $itemid,
        string $code,
        int $maxusage = 1,
        int $respawntime = 0,
        int $value = 1
    ): int {
        global $DB;

        $drop = new \stdClass();
        $drop->blockinstanceid = $instanceid;
        $drop->itemid = $itemid;
        $drop->name = 'Drop ' . $code;
        $drop->maxusage = $maxusage;
        $drop->value = $value;
        $drop->respawntime = $respawntime;
        $drop->code = $code;
        $drop->timecreated = time();
        $drop->timemodified = time();

        return $DB->insert_record('block_playerhud_drops', $drop);
    }

    /**
     * The null provider must return the documented reason string.
     *
     * @covers \filter_playerhud\privacy\provider::get_reason
     */
    public function test_provider_get_reason(): void {
        $this->assertEquals('privacy:metadata', provider::get_reason());
    }

    /**
     * Guests (and the site front page) must never see PlayerHUD shortcodes.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_strips_for_guest(): void {
        $this->resetAfterTest(true);
        $this->setGuestUser();

        $context = \context_system::instance();
        $filter = new text_filter($context, []);
        $inputtext = 'A [PLAYERHUD_WIDGET] and a [PLAYERHUD_DROP code=ABC123] and a '
            . '[PLAYERHUD_TRADE code=XYZ789] here.';
        $filteredtext = $filter->filter($inputtext);

        $this->assertStringNotContainsString('[PLAYERHUD_WIDGET]', $filteredtext);
        $this->assertStringNotContainsString('[PLAYERHUD_DROP', $filteredtext);
        $this->assertStringNotContainsString('[PLAYERHUD_TRADE', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * In a course without a PlayerHUD block instance, shortcodes must be stripped.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_strips_when_no_block(): void {
        global $COURSE;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course;
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = \context_course::instance($course->id);
        $filter = new text_filter($context, []);
        $inputtext = 'Drop here: [PLAYERHUD_DROP code=NOBLOCK] and widget [PLAYERHUD_WIDGET].';
        $filteredtext = $filter->filter($inputtext);

        $this->assertStringNotContainsString('[PLAYERHUD_DROP', $filteredtext);
        $this->assertStringNotContainsString('[PLAYERHUD_WIDGET]', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * The modals fragment must render some HTML for the page assets.
     *
     * @covers \filter_playerhud\output\assets::get_modals_html
     */
    public function test_assets_modals_html(): void {
        $this->resetAfterTest(true);

        $html = (new assets())->get_modals_html();

        $this->assertNotEmpty($html);
        $this->assertStringContainsString('modal', $html);
    }

    /**
     * A secret drop that was never collected must be rendered as a mystery item.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_secret_item(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $secretitem = new \stdClass();
        $secretitem->blockinstanceid = $instanceid;
        $secretitem->name = 'Real Name';
        $secretitem->xp = 50;
        $secretitem->image = '';
        $secretitem->description = '';
        $secretitem->enabled = 1;
        $secretitem->secret = 1;
        $secretitem->timecreated = time();
        $secretitem->timemodified = time();
        $secretitemid = $DB->insert_record('block_playerhud_items', $secretitem);

        $this->create_drop($instanceid, $secretitemid, 'SECRET1');

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Hidden: [PLAYERHUD_DROP code=SECRET1]');

        // The real item name must be hidden; the mystery placeholders must show instead.
        $this->assertStringNotContainsString('Real Name', $filteredtext);
        $this->assertStringContainsString(get_string('mysteryitem', 'filter_playerhud'), $filteredtext);
        $this->assertStringContainsString('data-xp="???"', $filteredtext);
    }

    /**
     * An item whose description column is null (the field is nullable in install.xml, even
     * though every current writer coerces it to a string) must still render the collect
     * card instead of crashing base64_encode() with a TypeError.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_null_description_does_not_crash(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid] = $this->setup_environment();

        $item = new \stdClass();
        $item->blockinstanceid = $instanceid;
        $item->name = 'No Description Item';
        $item->xp = 10;
        $item->image = '';
        $item->description = null;
        $item->enabled = 1;
        $item->secret = 0;
        $item->timecreated = time();
        $item->timemodified = time();
        $itemid = $DB->insert_record('block_playerhud_items', $item);

        $this->create_drop($instanceid, $itemid, 'NULLDESC1');

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=NULLDESC1]');

        $this->assertStringContainsString('ph-action-collect', $filteredtext);
        $this->assertStringContainsString('data-desc-b64=""', $filteredtext);
    }

    /**
     * A drop whose usage limit is reached must render disabled, with no collect action.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_limit_reached(): void {
        global $DB, $USER;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $dropid = $this->create_drop($instanceid, $itemid, 'LIMIT1', 1, 0);

        // Record one collection so count (1) reaches maxusage (1).
        $inv = new \stdClass();
        $inv->userid = $USER->id;
        $inv->itemid = $itemid;
        $inv->dropid = $dropid;
        $inv->source = 'map';
        $inv->timecreated = time();
        $DB->insert_record('block_playerhud_inventory', $inv);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Done: [PLAYERHUD_DROP code=LIMIT1]');

        $this->assertStringContainsString('ph-owned', $filteredtext);
        $this->assertStringContainsString('aria-disabled="true"', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * A drop collected only through block_playerhud's new-engine stacking storage
     * (block_playerhud_stack_log) must still be recognised as limit-reached, not just a drop
     * collected via the legacy per-unit inventory table. Regression test for a real gap found
     * live: render_drop() only ever summed block_playerhud_inventory, so a drop collected via
     * the item-quantity engine appeared collectable again on every page reload, and the server
     * correctly rejecting the resulting duplicate collection surfaced as a raw error to the
     * student instead of the drop simply showing as already collected.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_limit_reached_via_new_engine_stack_log(): void {
        global $DB, $USER;
        $this->resetAfterTest(true);

        if (!$DB->get_manager()->table_exists('block_playerhud_stack_log')) {
            $this->markTestSkipped('block_playerhud_stack_log does not exist in this environment.');
        }

        [$context, $instanceid, $itemid] = $this->setup_environment();

        $dropid = $this->create_drop($instanceid, $itemid, 'NEWLIM1', 1, 0);

        $DB->insert_record('block_playerhud_stack_log', (object) [
            'userid' => $USER->id,
            'itemid' => $itemid,
            'dropid' => $dropid,
            'delta' => 1,
            'source' => 'map',
            'xpawarded' => 100,
            'timecreated' => time(),
        ]);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Done: [PLAYERHUD_DROP code=NEWLIM1]');

        $this->assertStringContainsString('ph-owned', $filteredtext);
        $this->assertStringContainsString('aria-disabled="true"', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * A drop's maxusage limits collection EVENTS, not units. A single collection worth more
     * than 1 unit (value > 1) must not be mistaken for having reached a higher maxusage — the
     * student is still entitled to further collections. Regression test for a real bug: the
     * card previously reached "collected" state after fewer real clicks than the teacher
     * configured whenever a drop's value-per-collection was greater than 1, because the
     * limit-reached check compared the unit total against maxusage instead of the event count.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_not_limit_reached_when_one_event_grants_multiple_units(): void {
        global $DB, $USER;
        $this->resetAfterTest(true);

        if (!$DB->get_manager()->table_exists('block_playerhud_stack_log')) {
            $this->markTestSkipped('block_playerhud_stack_log does not exist in this environment.');
        }

        [$context, $instanceid, $itemid] = $this->setup_environment();

        // Maxusage=2 (two collection events allowed), value=2 (units per collection), but only
        // one event has happened so far. One event out of two allowed must still be collectable.
        $dropid = $this->create_drop($instanceid, $itemid, 'NEWLIM2', 2, 0, 2);

        $DB->insert_record('block_playerhud_stack_log', (object) [
            'userid' => $USER->id,
            'itemid' => $itemid,
            'dropid' => $dropid,
            'delta' => 2,
            'source' => 'map',
            'xpawarded' => 200,
            'timecreated' => time(),
        ]);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Done: [PLAYERHUD_DROP code=NEWLIM2]');

        $this->assertStringContainsString('ph-action-collect', $filteredtext);
        $this->assertStringNotContainsString('aria-disabled="true"', $filteredtext);
        // Progress data-attribute reports the event count against maxusage — never a running
        // unit total.
        $this->assertStringContainsString(
            \block_playerhud\utils::format_drop_progress_count(1, 2),
            $filteredtext
        );
        // The card badge shows the drop's static per-collection value.
        $this->assertStringContainsString('x2', $filteredtext);
    }

    /**
     * In card mode, an unlimited drop that also grants more than one unit per collection must
     * show the explicit "1 of ∞" progress badge, in normal document flow above the icon, AND
     * fold the quantity into the button text — never a second badge overlaid on the artwork.
     * Regression test for a real UX bug: corner badges absolutely positioned over the icon area
     * covered part of the artwork whenever the drop used a real image instead of a small emoji.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_card_mode_combines_progress_badge_and_button_quantity(): void {
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $this->create_drop($instanceid, $itemid, 'BADGEBOTH1', 0, 0, 2);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=BADGEBOTH1]');

        $this->assertMatchesRegularExpression(
            '/ph-drop-badges-row[^>]*>\s*<span[^>]*>\s*'
                . preg_quote(\block_playerhud\utils::format_drop_progress_badge(0, 0), '/') . '/',
            $filteredtext
        );
        // The row must come before the icon in the markup, so it renders above it, not over it.
        $this->assertLessThan(
            strpos($filteredtext, 'ph-drop-icon-wrapper'),
            strpos($filteredtext, 'ph-drop-badges-row')
        );
        // The quantity is folded into the collect button's own label, not a second badge.
        $this->assertStringContainsString('(x2)', $filteredtext);
        $this->assertStringNotContainsString('ph-badge-value', $filteredtext);
    }

    /**
     * A finite drop collectible more than once (maxusage > 1) must show the explicit collection
     * progress badge, not a bare number. Regression test: before this fix, a card never surfaced
     * its collection limit at all unless the drop was unlimited, and once it did, it showed a
     * bare number with no wording explaining what it counted.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_shows_progress_badge_for_finite_multi_use(): void {
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $this->create_drop($instanceid, $itemid, 'BADGELIMIT1', 3, 0, 1);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=BADGELIMIT1]');

        $this->assertMatchesRegularExpression(
            '/ph-drop-badges-row[^>]*>\s*<span[^>]*>\s*'
                . preg_quote(\block_playerhud\utils::format_drop_progress_badge(0, 3), '/') . '/',
            $filteredtext
        );
        // Value is 1 (trivial), so the button must carry no quantity suffix.
        $this->assertStringNotContainsString('(x', $filteredtext);
    }

    /**
     * A single-use, single-value drop is the trivial case: the progress badge carries no useful
     * information (its only two states, available/collected, are already conveyed by the button
     * itself), so it must not render.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_hides_progress_badge_for_trivial_drop(): void {
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $this->create_drop($instanceid, $itemid, 'BADGENONE1', 1, 0, 1);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=BADGENONE1]');

        $this->assertStringNotContainsString('ph-drop-badges-row', $filteredtext);
    }

    /**
     * Image mode has no button text to fold the quantity into (its collect control is a bare
     * icon overlay), so it must keep a visible quantity badge of its own alongside the progress
     * badge, both sharing the same normal-flow row above the artwork.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_image_mode_keeps_value_badge(): void {
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $this->create_drop($instanceid, $itemid, 'BADGEIMG1', 0, 0, 2);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP mode=image code=BADGEIMG1]');

        $this->assertMatchesRegularExpression('/ph-badge-value[^>]*>\s*x2/', $filteredtext);
        $this->assertMatchesRegularExpression(
            '/ph-drop-badges-row.*'
                . preg_quote(\block_playerhud\utils::format_drop_progress_badge(0, 0), '/') . '/s',
            $filteredtext
        );
        // The row must come before the artwork in the markup, so it renders above it, not over it.
        // (The test drop has no image configured, so the artwork is the emoji fallback span.)
        $this->assertLessThan(
            strpos($filteredtext, 'ph-drop-emoji-lg'),
            strpos($filteredtext, 'ph-drop-badges-row')
        );
    }

    /**
     * Two collection events reach a maxusage of 2 regardless of how many units each one
     * granted — the event count, not the unit total, is what a drop's maxusage limits.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_limit_reached_counts_events_not_units(): void {
        global $DB, $USER;
        $this->resetAfterTest(true);

        if (!$DB->get_manager()->table_exists('block_playerhud_stack_log')) {
            $this->markTestSkipped('block_playerhud_stack_log does not exist in this environment.');
        }

        [$context, $instanceid, $itemid] = $this->setup_environment();

        $dropid = $this->create_drop($instanceid, $itemid, 'NEWLIM2B', 2, 0);

        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('block_playerhud_stack_log', (object) [
                'userid' => $USER->id,
                'itemid' => $itemid,
                'dropid' => $dropid,
                'delta' => 2,
                'source' => 'map',
                'xpawarded' => 200,
                'timecreated' => time(),
            ]);
        }

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Done: [PLAYERHUD_DROP code=NEWLIM2B]');

        $this->assertStringContainsString('aria-disabled="true"', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * preload_data() is idempotent across two filter() calls carrying the same drop code in
     * the same request (e.g. an activity's intro and content each filtered separately, both
     * containing the same shortcode) — the second call must not double-count the one real
     * collection event, which would otherwise report progress twice the actual value and could
     * make limit_reached trip before the drop's real maxusage is reached.
     *
     * @covers \filter_playerhud\output\render::preload_data
     */
    public function test_render_drop_progress_is_not_doubled_by_a_repeated_filter_call(): void {
        global $DB, $USER, $COURSE, $PAGE;
        $this->resetAfterTest(true);

        [$context, $instanceid, $itemid] = $this->setup_environment();

        // Locks $PAGE's course before the first filter() call triggers the lazy $OUTPUT/theme
        // bootstrap — without this, that bootstrap defaults $PAGE to the site course and resets
        // the global $COURSE back to it as a side effect, which only breaks a test (like this
        // one) calling filter() more than once in the same method.
        $PAGE->set_course($COURSE);

        $dropid = $this->create_drop($instanceid, $itemid, 'DUPCALL', 3);

        $DB->insert_record('block_playerhud_inventory', (object) [
            'userid' => $USER->id,
            'itemid' => $itemid,
            'dropid' => $dropid,
            'source' => 'map',
            'timecreated' => time(),
        ]);

        $filter = new text_filter($context, []);
        // Simulates the same shortcode being filtered twice in one request (e.g. an activity's
        // intro filtered separately from its content) — preload_data() runs once per call.
        $filter->filter('Intro: [PLAYERHUD_DROP code=DUPCALL]');
        $filteredtext = $filter->filter('Content: [PLAYERHUD_DROP code=DUPCALL]');

        $this->assertStringContainsString(
            \block_playerhud\utils::format_drop_progress_count(1, 3),
            $filteredtext
        );
        $this->assertStringNotContainsString(
            \block_playerhud\utils::format_drop_progress_count(2, 3),
            $filteredtext
        );
    }

    /**
     * A recently collected drop still within its respawn window must render in cooldown.
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_render_drop_cooldown(): void {
        global $DB, $USER;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        // Unlimited usage with an hour-long respawn, collected just now.
        $dropid = $this->create_drop($instanceid, $itemid, 'COOL1', 0, HOURSECS);

        $inv = new \stdClass();
        $inv->userid = $USER->id;
        $inv->itemid = $itemid;
        $inv->dropid = $dropid;
        $inv->source = 'map';
        $inv->timecreated = time();
        $DB->insert_record('block_playerhud_inventory', $inv);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Wait: [PLAYERHUD_DROP code=COOL1]');

        $this->assertStringContainsString('ph-timer', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * The collect link of a drop carries the drop code, and the block collects the drop through it.
     *
     * @covers \filter_playerhud\output\render
     */
    public function test_render_drop_link_carries_the_code_the_block_asks_for(): void {
        global $USER;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $this->create_drop($instanceid, $itemid, 'K7Q2ZB');

        $filteredtext = (new text_filter($context, []))->filter('Find: [PLAYERHUD_DROP code=K7Q2ZB]');

        $this->assertSame(1, preg_match('#href="([^"]*/blocks/playerhud/collect\.php[^"]*)"#', $filteredtext, $match));
        parse_str((string) parse_url(html_entity_decode($match[1]), PHP_URL_QUERY), $params);
        $this->assertSame('K7Q2ZB', $params['code'] ?? '');
        $result = \block_playerhud\external\collect_item::execute(
            (int) $params['instanceid'],
            (int) $params['dropid'],
            (int) $params['courseid'],
            $params['code']
        );
        $this->assertTrue($result['success'], $result['message']);
        $this->assertTrue(\block_playerhud\game::has_item((int) $USER->id, $itemid));
    }

    /**
     * The link of a trade left out of the shop carries the signature the block asks for, not the code of the shortcode,
     * which for an older trade is derived from its id.
     *
     * @covers \filter_playerhud\output\render
     */
    public function test_render_trade_link_carries_the_code_the_block_asks_for(): void {
        global $DB, $PAGE, $COURSE, $USER;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        $tradeid = $DB->insert_record('block_playerhud_trades', (object) [
            'blockinstanceid' => $instanceid, 'name' => 'Gift', 'groupid' => 0,
            'centralized' => 0, 'onetime' => 0, 'timecreated' => time(),
        ]);
        $DB->insert_record('block_playerhud_trade_rewards', (object) ['tradeid' => $tradeid, 'itemid' => $itemid, 'qty' => 1]);
        $code = \block_playerhud\utils::assign_trade_code((int) $tradeid);

        $filteredtext = (new text_filter($context, []))->filter("Offer: [PLAYERHUD_TRADE code={$code}]");

        $this->assertSame(1, preg_match('#href="([^"]*/blocks/playerhud/process_trade\.php[^"]*)"#', $filteredtext, $match));
        parse_str((string) parse_url(html_entity_decode($match[1]), PHP_URL_QUERY), $params);
        $this->assertSame(\block_playerhud\utils::trade_link_token((int) $tradeid), $params['code'] ?? '');
        $this->assertNotSame(strtoupper($code), strtoupper($params['code']));
        \block_playerhud\trade_manager::execute_trade(
            (int) $params['tradeid'],
            (int) $USER->id,
            (int) $params['instanceid'],
            (int) $params['courseid'],
            $params['code']
        );
        $this->assertTrue(\block_playerhud\game::has_item((int) $USER->id, $itemid));
    }

    /**
     * A valid trade code must resolve and render the trade card with its requirements.
     *
     * @covers \filter_playerhud\output\render::render_trade_by_code
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_by_code_valid(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        $trade = new \stdClass();
        $trade->blockinstanceid = $instanceid;
        $trade->name = 'Magic Trade';
        $trade->groupid = 0;
        $trade->centralized = 1;
        $trade->onetime = 0;
        $trade->timecreated = time();
        $tradeid = $DB->insert_record('block_playerhud_trades', $trade);

        $req = new \stdClass();
        $req->tradeid = $tradeid;
        $req->itemid = $itemid;
        $req->qty = 2;
        $DB->insert_record('block_playerhud_trade_reqs', $req);

        $reward = new \stdClass();
        $reward->tradeid = $tradeid;
        $reward->itemid = $itemid;
        $reward->qty = 1;
        $DB->insert_record('block_playerhud_trade_rewards', $reward);

        $code = \block_playerhud\utils::assign_trade_code((int) $tradeid);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter("Offer: [PLAYERHUD_TRADE code={$code}]");

        $this->assertStringNotContainsString('[PLAYERHUD_TRADE', $filteredtext);
        $this->assertStringContainsString('ph-trade-widget-card', $filteredtext);
        $this->assertStringContainsString('Magic Trade', $filteredtext);
    }

    /**
     * A student whose balance for the required item lives only in block_playerhud's new-engine
     * stacking storage (block_playerhud_stack) must still be able to afford the trade — the
     * requirement check must not only sum the legacy per-unit inventory table. Regression test
     * for a real gap found live alongside the collection-limit one above.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_affordable_via_new_engine_stack_balance(): void {
        global $DB, $PAGE, $COURSE, $USER;
        $this->resetAfterTest(true);

        if (!$DB->get_manager()->table_exists('block_playerhud_stack')) {
            $this->markTestSkipped('block_playerhud_stack does not exist in this environment.');
        }

        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        $trade = new \stdClass();
        $trade->blockinstanceid = $instanceid;
        $trade->name = 'New Engine Trade';
        $trade->groupid = 0;
        $trade->centralized = 1;
        $trade->onetime = 0;
        $trade->timecreated = time();
        $tradeid = $DB->insert_record('block_playerhud_trades', $trade);

        $req = new \stdClass();
        $req->tradeid = $tradeid;
        $req->itemid = $itemid;
        $req->qty = 2;
        $DB->insert_record('block_playerhud_trade_reqs', $req);

        $reward = new \stdClass();
        $reward->tradeid = $tradeid;
        $reward->itemid = $itemid;
        $reward->qty = 1;
        $DB->insert_record('block_playerhud_trade_rewards', $reward);

        // Balance lives only in the new-engine table — nothing in block_playerhud_inventory.
        $DB->insert_record('block_playerhud_stack', (object) [
            'userid' => $USER->id,
            'itemid' => $itemid,
            'qty' => 2,
            'timemodified' => time(),
        ]);

        $code = \block_playerhud\utils::assign_trade_code((int) $tradeid);

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter("Offer: [PLAYERHUD_TRADE code={$code}]");

        $this->assertSame(['perform'], $this->visible_trade_actions($filteredtext));
    }

    /**
     * A trade is found by its stored code, not by a code derived from its id.
     *
     * A restore gives the trade a new id but keeps its code, so the shortcodes restored with the
     * content only keep working if the code is read from the record.
     *
     * @covers \filter_playerhud\output\render::render_trade_by_code
     */
    public function test_render_trade_by_stored_code_after_id_change(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);

        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        $tradeid = $DB->insert_record('block_playerhud_trades', (object) [
            'blockinstanceid' => $instanceid, 'name' => 'Restored Trade', 'groupid' => 0, 'centralized' => 1,
            'onetime' => 0, 'code' => 'RSTR01', 'timecreated' => time(),
        ]);
        $DB->insert_record('block_playerhud_trade_reqs', (object) ['tradeid' => $tradeid, 'itemid' => $itemid, 'qty' => 1]);
        $DB->insert_record('block_playerhud_trade_rewards', (object) ['tradeid' => $tradeid, 'itemid' => $itemid, 'qty' => 1]);

        $filter = new text_filter($context, []);
        $this->assertStringContainsString('Restored Trade', $filter->filter('Offer: [PLAYERHUD_TRADE code=RSTR01]'));

        \filter_playerhud\output\render::reset_caches();
        $timecreated = $DB->get_field('block_playerhud_trades', 'timecreated', ['id' => $tradeid]);
        $derived = \block_playerhud\utils::legacy_trade_code((int) $tradeid, $timecreated);
        $this->assertStringNotContainsString('Restored Trade', $filter->filter("Offer: [PLAYERHUD_TRADE code={$derived}]"));
    }

    /**
     * An unknown trade code must render nothing (guards against ID enumeration).
     *
     * @covers \filter_playerhud\output\render::render_trade_by_code
     */
    public function test_render_trade_by_code_invalid(): void {
        $this->resetAfterTest(true);
        [$context, $instanceid] = $this->setup_environment();

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Offer: [PLAYERHUD_TRADE code=ZZZ999] here.');

        $this->assertStringNotContainsString('[PLAYERHUD_TRADE', $filteredtext);
        $this->assertStringNotContainsString('ph-trade-widget-card', $filteredtext);
        $this->assertEquals('Offer:  here.', $filteredtext);
    }

    /**
     * When gamification is paused, the widget renders an opt-in button, not the HUD.
     *
     * @covers \filter_playerhud\output\widget::export_for_template
     * @covers \filter_playerhud\output\widget::render
     */
    public function test_widget_optin_when_paused(): void {
        global $DB, $PAGE, $COURSE, $USER;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        $player = $DB->get_record('block_playerhud_user', [
            'blockinstanceid' => $instanceid,
            'userid'          => $USER->id,
        ]);
        $player->enable_gamification = 0;
        $DB->update_record('block_playerhud_user', $player);

        $instance = $DB->get_record('block_instances', ['id' => $instanceid]);
        $widget = new widget($instance, $COURSE->id);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data['is_active']);
        $this->assertArrayHasKey('optin_url', $data);

        $html = $widget->render();
        $this->assertStringContainsString('btn-primary', $html);
        $this->assertStringContainsString(get_string('click_to_enable', 'filter_playerhud'), $html);
        $this->assertStringNotContainsString('ph-char-modal', $html);
    }

    /**
     * An active player renders the full HUD widget with their profile data.
     *
     * @covers \filter_playerhud\output\widget::export_for_template
     * @covers \filter_playerhud\output\widget::render
     */
    public function test_widget_renders_active(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        $instance = $DB->get_record('block_instances', ['id' => $instanceid]);
        $widget = new widget($instance, $COURSE->id);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data['is_active']);
        $this->assertFalse($data['is_app']);
        $this->assertEquals(fullname($user), $data['fullname']);
        $this->assertArrayHasKey('level_display', $data);

        $html = $widget->render();
        $this->assertStringContainsString(fullname($user), $html);
    }

    /**
     * Inside the Moodle app, the widget returns a redirect to the backpack view.
     *
     * @covers \filter_playerhud\output\widget::export_for_template
     */
    public function test_widget_app_redirect(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        // Force Moodle app detection through the user agent.
        core_useragent::instance(true, 'Mozilla/5.0 (Linux; Android) MoodleMobile');
        $this->assertTrue(core_useragent::is_moodle_app());

        $instance = $DB->get_record('block_instances', ['id' => $instanceid]);
        $widget = new widget($instance, $COURSE->id);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        core_useragent::instance(true, '');

        $this->assertTrue($data['is_app']);
        $this->assertTrue($data['is_active']);
        $this->assertStringContainsString('/blocks/playerhud/view.php', $data['url_redirect']);
    }

    /**
     * An item description must be cleaned with format_text() before being base64-encoded
     * for the drop's data-desc-b64 attribute, since the block's JS injects that value as
     * live HTML on the client — a raw description here would let an event-handler
     * attribute execute in every student's session.
     */
    public function test_render_drop_description_is_sanitised(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid] = $this->setup_environment();

        $item = new \stdClass();
        $item->blockinstanceid = $instanceid;
        $item->name = 'XSS Item';
        $item->xp = 10;
        $item->image = '';
        $item->description = '<img src=x onerror="x">Texto seguro';
        $item->enabled = 1;
        $item->secret = 0;
        $item->timecreated = time();
        $item->timemodified = time();
        $itemid = $DB->insert_record('block_playerhud_items', $item);

        $this->create_drop($instanceid, $itemid, 'XSS1');

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=XSS1]');

        $this->assertMatchesRegularExpression('/data-desc-b64="([^"]*)"/', $filteredtext);
        preg_match('/data-desc-b64="([^"]*)"/', $filteredtext, $matches);
        $decoded = base64_decode($matches[1]);

        $this->assertStringNotContainsString('onerror', $decoded);
        $this->assertStringNotContainsString('<script', $decoded);
        $this->assertStringContainsString('Texto seguro', $decoded);
    }

    /**
     * A configdata value containing a serialized object of an arbitrary class must never
     * be instantiated as that class. unserialize_object() restricts allowed classes to
     * stdClass, so the probe's __wakeup() must never fire — a bare unserialize() would
     * let it fire.
     */
    public function test_widget_configdata_rejects_arbitrary_class(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);

        filter_playerhud_wakeup_probe::$wakeups = 0;
        $untrusted = base64_encode(serialize(new filter_playerhud_wakeup_probe()));
        $DB->set_field('block_instances', 'configdata', $untrusted, ['id' => $instanceid]);

        $instance = $DB->get_record('block_instances', ['id' => $instanceid]);
        $widget = new widget($instance, $COURSE->id);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(0, filter_playerhud_wakeup_probe::$wakeups);
        $this->assertTrue($data['is_active']);
    }

    /**
     * The drop card's non-image icon/emoji must be HTML-escaped (double-mustache), not
     * injected raw. Renders the template directly against the core Mustache engine, bypassing
     * PHP entirely, so this fails if the template regresses to triple-mustache regardless of
     * what the caller passes in.
     */
    public function test_drop_template_escapes_media_content(): void {
        global $OUTPUT;
        $this->resetAfterTest(true);

        $payload = '<script>x</script>';
        $html = $OUTPUT->render_from_template('filter_playerhud/drop', [
            'is_card' => true,
            'is_image_media' => false,
            'media_content' => $payload,
            'safe_name' => 'Test',
            'display_name' => 'Test',
            'collect_url' => '#',
            'btn_text' => 'Take',
            'btn_emoji' => '<b>x</b>',
        ]);

        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    /**
     * The trade widget's non-image requirement/reward icon must be HTML-escaped, matching
     * the same fix applied to the drop template.
     */
    public function test_trade_template_escapes_content(): void {
        global $OUTPUT;
        $this->resetAfterTest(true);

        $payload = '<script>x</script>';
        $html = $OUTPUT->render_from_template('filter_playerhud/trade', [
            'trade_name' => 'Test Trade',
            'reqs' => [
                ['qty' => 1, 'name' => 'Evil', 'is_image' => false, 'content' => $payload],
            ],
            'rewards' => [],
            'trade_url' => '#',
            'str_trade_btn' => 'Trade',
            'str_you_pay' => 'You pay',
            'str_you_receive' => 'You receive',
        ]);

        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * A user whose block/playerhud:view capability is explicitly prohibited must not see
     * the HUD, drops or trades through the filter, even though the deterministic checks
     * (login, guest, gamification) all pass. view.php, collect.php and process_trade.php
     * already enforced this capability; the filter itself never did.
     */
    public function test_filter_strips_when_view_capability_prohibited(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();

        $this->create_drop($instanceid, $itemid, 'NOVIEW1');

        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $blockcontext = \context_block::instance($instanceid);
        assign_capability('block/playerhud:view', CAP_PROHIBIT, $studentrole->id, $blockcontext->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $filter = new text_filter($context, []);
        // Drop only: the guard is a single early-return check shared by widget/drop/trade,
        // so proving it here proves all three without pulling in the widget renderer's own
        // $PAGE/$OUTPUT setup requirements, which are unrelated to this fix.
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=NOVIEW1].');

        $this->assertStringNotContainsString('[PLAYERHUD_DROP', $filteredtext);
        $this->assertStringNotContainsString('ph-action-collect', $filteredtext);
    }

    /**
     * An item description containing the drop's own shortcode must not be re-expanded.
     * render_drop() passes 'filter' => false to format_text() specifically so a
     * self-referential (or mutually referential) description cannot recurse back into
     * text_filter::filter() from inside itself — core's filter_manager::apply_filter_chain()
     * has no reentrancy guard of its own (verified against filter/classes/filter_manager.php),
     * so an unguarded recursion would exhaust memory and fatal every request that renders it.
     * Deliberately does not revert the fix to prove this one the way the other regression
     * tests do: doing so would trigger the actual unbounded recursion in a live process.
     */
    public function test_render_drop_description_shortcode_is_not_reexpanded(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$context, $instanceid] = $this->setup_environment();

        $item = new \stdClass();
        $item->blockinstanceid = $instanceid;
        $item->name = 'Recursive Item';
        $item->xp = 10;
        $item->image = '';
        $item->description = 'See also: [PLAYERHUD_DROP code=SELF1]';
        $item->enabled = 1;
        $item->secret = 0;
        $item->timecreated = time();
        $item->timemodified = time();
        $itemid = $DB->insert_record('block_playerhud_items', $item);

        $this->create_drop($instanceid, $itemid, 'SELF1');

        $filter = new text_filter($context, []);
        $filteredtext = $filter->filter('Take: [PLAYERHUD_DROP code=SELF1]');

        $this->assertMatchesRegularExpression('/data-desc-b64="([^"]*)"/', $filteredtext);
        preg_match('/data-desc-b64="([^"]*)"/', $filteredtext, $matches);
        $decoded = base64_decode($matches[1]);

        // The shortcode text must survive untouched inside the description: if it had
        // been re-expanded, this would instead contain a second, nested drop card.
        $this->assertStringContainsString('[PLAYERHUD_DROP code=SELF1]', $decoded);
        $this->assertStringNotContainsString('ph-action-collect', $decoded);
    }

    /**
     * Helper to insert a trade that pays one unit of an item for one unit of another.
     *
     * @param int $instanceid The block instance ID.
     * @param int $reqitemid Item the player pays.
     * @param int $rewarditemid Item the player receives.
     * @param int $groupid The trade's groupid (0 = everyone, positive = group, negative = grouping).
     * @return string The trade's shortcode code.
     */
    protected function create_trade(int $instanceid, int $reqitemid, int $rewarditemid, int $groupid = 0): string {
        global $DB;

        $tradeid = $DB->insert_record('block_playerhud_trades', (object) [
            'blockinstanceid' => $instanceid, 'name' => 'Restricted Trade', 'groupid' => $groupid,
            'centralized' => 1, 'onetime' => 0, 'timecreated' => time(),
        ]);
        $DB->insert_record('block_playerhud_trade_reqs', (object) [
            'tradeid' => $tradeid, 'itemid' => $reqitemid, 'qty' => 1,
        ]);
        $DB->insert_record('block_playerhud_trade_rewards', (object) [
            'tradeid' => $tradeid, 'itemid' => $rewarditemid, 'qty' => 1,
        ]);
        return \block_playerhud\utils::assign_trade_code((int) $tradeid);
    }

    /**
     * The trade buttons of the rendered HTML that are not hidden, in document order.
     *
     * A card that is still open renders both the trade link and the locked button, and hides one of
     * them, so filter_collect.js can swap them after a collection without reloading the page.
     *
     * @param string $html Filtered HTML.
     * @return string[] Values of data-ph-trade-action ("perform" or "locked") of the visible buttons.
     */
    protected function visible_trade_actions(string $html): array {
        preg_match_all('/<(?:a|button)\b[^>]*data-ph-trade-action="(perform|locked)"[^>]*>/', $html, $matches, PREG_SET_ORDER);
        $visible = [];
        foreach ($matches as [$tag, $action]) {
            if (!preg_match('/\shidden(?:[\s>=]|$)/', $tag)) {
                $visible[] = $action;
            }
        }
        return $visible;
    }

    /**
     * Helper to insert a second item in the block instance.
     *
     * @param int $instanceid The block instance ID.
     * @param string $requiredclass Value of required_class_id.
     * @param int $enabled Whether the item is enabled.
     * @return int The new item ID.
     */
    protected function create_item(int $instanceid, string $requiredclass = '0', int $enabled = 1): int {
        global $DB;

        return $DB->insert_record('block_playerhud_items', (object) [
            'blockinstanceid' => $instanceid, 'name' => 'Second Item', 'xp' => 0, 'image' => '', 'description' => '',
            'enabled' => $enabled, 'secret' => 0, 'required_class_id' => $requiredclass,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
    }

    /**
     * With the items feature turned off in the block, drop and trade shortcodes disappear, as
     * the server refuses both actions; the widget shortcode is untouched.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_filter_strips_drops_and_trades_when_items_disabled(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        // Keep the lazy $OUTPUT bootstrap from resetting $COURSE between the filter() calls below.
        $PAGE->set_course($COURSE);
        $PAGE->set_course($COURSE);
        $this->create_drop($instanceid, $itemid, 'OFF123');
        $code = $this->create_trade($instanceid, $itemid, $this->create_item($instanceid));

        $text = "A [PLAYERHUD_DROP code=OFF123] B [PLAYERHUD_TRADE code={$code}] C";

        $filter = new text_filter($context, []);
        $this->assertStringContainsString('ph-action-collect', $filter->filter($text));

        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();
        $config = (object) ['enable_items' => 0];
        $DB->set_field('block_instances', 'configdata', base64_encode(serialize($config)), ['id' => $instanceid]);

        $this->assertSame('A  B  C', (new text_filter($context, []))->filter($text));
    }

    /**
     * A trade with a disabled requirement or reward item is hidden, like in the block's shop.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_hidden_when_an_item_is_disabled(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        // Keep the lazy $OUTPUT bootstrap from resetting $COURSE between the filter() calls below.
        $PAGE->set_course($COURSE);
        $rewarditemid = $this->create_item($instanceid);
        $code = $this->create_trade($instanceid, $itemid, $rewarditemid);

        $shortcode = "[PLAYERHUD_TRADE code={$code}]";
        $this->assertStringContainsString('ph-trade-widget-card', (new text_filter($context, []))->filter($shortcode));

        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();
        $DB->set_field('block_playerhud_items', 'enabled', 0, ['id' => $rewarditemid]);

        $this->assertSame('', (new text_filter($context, []))->filter($shortcode));
    }

    /**
     * A trade whose reward is restricted to another RPG class is hidden; it shows for that class.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_hidden_when_reward_is_for_another_class(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        // Keep the lazy $OUTPUT bootstrap from resetting $COURSE between the filter() calls below.
        $PAGE->set_course($COURSE);
        $classid = $DB->insert_record('block_playerhud_classes', (object) [
            'blockinstanceid' => $instanceid, 'name' => 'Knight', 'description' => '', 'base_hp' => 100,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $code = $this->create_trade($instanceid, $itemid, $this->create_item($instanceid, (string) $classid));
        $shortcode = "[PLAYERHUD_TRADE code={$code}]";

        $this->assertSame('', (new text_filter($context, []))->filter($shortcode));

        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();
        $DB->insert_record('block_playerhud_rpg_progress', (object) [
            'blockinstanceid' => $instanceid, 'userid' => $user->id, 'classid' => $classid, 'karma' => 0,
            'current_nodes' => '{}', 'completed_chapters' => '[]', 'timecreated' => time(), 'timemodified' => time(),
        ]);

        $this->assertStringContainsString(
            'ph-trade-widget-card',
            (new text_filter($context, []))->filter($shortcode)
        );
    }

    /**
     * A trade restricted to a group or grouping is hidden from users outside it.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_hidden_outside_its_group_or_grouping(): void {
        global $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        // Keep the lazy $OUTPUT bootstrap from resetting $COURSE between the filter() calls below.
        $PAGE->set_course($COURSE);
        $rewarditemid = $this->create_item($instanceid);
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $COURSE->id]);
        $grouping = $generator->create_grouping(['courseid' => $COURSE->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);

        $forgroup = "[PLAYERHUD_TRADE code=" . $this->create_trade($instanceid, $itemid, $rewarditemid, (int) $group->id) . ']';
        $forgrouping = "[PLAYERHUD_TRADE code=" .
            $this->create_trade($instanceid, $itemid, $rewarditemid, -(int) $grouping->id) . ']';

        $this->assertSame('', (new text_filter($context, []))->filter($forgroup));
        $this->assertSame('', (new text_filter($context, []))->filter($forgrouping));

        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();

        $this->assertStringContainsString('ph-trade-widget-card', (new text_filter($context, []))->filter($forgroup));
        $this->assertStringContainsString('ph-trade-widget-card', (new text_filter($context, []))->filter($forgrouping));
    }

    /**
     * Units the block marks as consumed or revoked no longer count towards what the player can pay.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_balance_ignores_consumed_and_revoked_units(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        $PAGE->set_course($COURSE);
        $code = $this->create_trade($instanceid, $itemid, $this->create_item($instanceid));
        $shortcode = "[PLAYERHUD_TRADE code={$code}]";

        $unitid = $DB->insert_record('block_playerhud_inventory', (object) [
            'userid' => $user->id, 'itemid' => $itemid, 'dropid' => 0, 'source' => 'map', 'timecreated' => time(),
        ]);
        $html = (new text_filter($context, []))->filter($shortcode);
        $this->assertSame(['perform'], $this->visible_trade_actions($html));

        foreach (['consumed', 'revoked'] as $source) {
            \filter_playerhud\output\render::reset_caches();
            \filter_playerhud\text_filter::reset_caches();
            $DB->set_field('block_playerhud_inventory', 'source', $source, ['id' => $unitid]);

            $html = (new text_filter($context, []))->filter($shortcode);
            $this->assertStringContainsString('ph-trade-widget-card', $html);
            $this->assertSame(['locked'], $this->visible_trade_actions($html), "A {$source} unit must not be payable.");
        }
    }

    /**
     * A one-time trade the user already performed stays on the page, as in the block's shop, with a
     * disabled "already redeemed" button, no link to perform it and no owned count under "You pay"
     * (painted red, it read as missing items); a repeatable trade already performed is still offered.
     *
     * @covers \filter_playerhud\output\render::render_trade
     */
    public function test_render_trade_shows_a_done_one_time_trade_as_redeemed(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        $PAGE->set_course($COURSE);
        $rewarditemid = $this->create_item($instanceid);
        $onetime = $this->create_trade($instanceid, $itemid, $rewarditemid);
        $repeatable = $this->create_trade($instanceid, $itemid, $rewarditemid);
        $DB->set_field('block_playerhud_trades', 'onetime', 1, ['code' => $onetime]);
        $DB->set_field('block_playerhud_trades', 'onetime', 0, ['code' => $repeatable]);
        $onetimeid = $DB->get_field('block_playerhud_trades', 'id', ['code' => $onetime]);
        $repeatableid = $DB->get_field('block_playerhud_trades', 'id', ['code' => $repeatable]);
        // Enough units to afford both trades, so each card starts with its trade link.
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('block_playerhud_inventory', (object) [
                'userid' => $user->id, 'itemid' => $itemid, 'dropid' => 0, 'source' => 'map',
                'timecreated' => time(), 'xpawarded' => 0,
            ]);
        }
        $redeemed = get_string('trade_redeemed', 'block_playerhud');
        // The owned count without its number, to count the lines shown under "You pay".
        $owned = strstr(get_string('trade_you_have', 'block_playerhud', '#'), '#', true);
        $text = "[PLAYERHUD_TRADE code={$onetime}][PLAYERHUD_TRADE code={$repeatable}]";

        $html = html_entity_decode((new text_filter($context, []))->filter($text));
        $this->assertSame(2, substr_count($html, 'ph-trade-widget-card'));
        $this->assertStringNotContainsString($redeemed, $html, 'Nothing is redeemed before the first trade.');
        $this->assertStringContainsString('tradeid=' . $onetimeid . '&', $html);
        $this->assertSame(2, substr_count($html, $owned));

        foreach ([$onetimeid, $repeatableid] as $tradeid) {
            $DB->insert_record('block_playerhud_trade_log', (object) [
                'tradeid' => $tradeid, 'userid' => $user->id, 'timecreated' => time(),
            ]);
        }
        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();

        $html = html_entity_decode((new text_filter($context, []))->filter($text));
        $this->assertSame(2, substr_count($html, 'ph-trade-widget-card'), 'The done one-time trade keeps its card.');
        $this->assertSame(1, substr_count($html, '<i class="fa fa-check me-1" aria-hidden="true"></i> ' . $redeemed));
        $this->assertStringNotContainsString('tradeid=' . $onetimeid . '&', $html);
        $this->assertStringContainsString('tradeid=' . $repeatableid . '&', $html, 'A repeatable trade is still offered.');
        $this->assertSame(1, substr_count($html, $owned), 'The done trade no longer shows what the student owns.');
    }

    /**
     * The item modal is named by the heading the script fills with the item name, and every key the
     * template uses is supplied by the class that renders it.
     *
     * @covers \filter_playerhud\output\assets::get_modals_html
     */
    public function test_modal_has_an_accessible_name(): void {
        $this->resetAfterTest(true);

        $html = (new assets())->get_modals_html();

        $this->assertMatchesRegularExpression('/id="phItemModalFilter"[^>]*aria-labelledby="phModalNameF"/', $html);
        preg_match('/<h4 id="phModalNameF"[^>]*>(.*?)<\/h4>/s', $html, $matches);
        $this->assertNotSame('', trim($matches[1] ?? ''), 'The heading that names the dialog must have text.');
        $this->assertDoesNotMatchRegularExpression('/id="phModalTitleF"/', $html);
    }

    /**
     * The cooldown badge of an image drop is a descendant of the image container, and the stylesheet
     * positions it by a selector that matches that markup (it is a div, not a span).
     *
     * @covers \filter_playerhud\output\render::render_drop
     */
    public function test_image_cooldown_badge_matches_its_stylesheet_rule(): void {
        global $OUTPUT;
        $this->resetAfterTest(true);

        $html = $OUTPUT->render_from_template('filter_playerhud/drop', [
            'is_image_mode' => true,
            'is_cooldown' => true,
            'readytime' => time() + 600,
            'safe_name' => 'Test',
            'data_name' => 'Test',
        ]);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        $xpath = new \DOMXPath($dom);
        $badges = $xpath->query(
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' ph-drop-image-container ')]" .
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' ph-badge-bottom-center ')]"
        );
        $this->assertSame(1, $badges->length);

        $css = file_get_contents(__DIR__ . '/../styles.css');
        $this->assertStringContainsString('.ph-drop-image-container .ph-badge-bottom-center {', $css);
        $this->assertDoesNotMatchRegularExpression(
            '/^(span|div)\.ph-badge-bottom-center\b/m',
            $css,
            'A tag-qualified selector would miss the element the template and the script emit.'
        );
    }

    /**
     * Every template of the plugin declares the plugin's own component as its package.
     *
     * @covers \filter_playerhud\output\render
     */
    public function test_templates_declare_their_own_package(): void {
        foreach (glob(__DIR__ . '/../templates/*.mustache') as $file) {
            $this->assertMatchesRegularExpression(
                '/@package\s+filter_playerhud\b/',
                file_get_contents($file),
                basename($file) . ' must declare @package filter_playerhud.'
            );
        }
    }

    /**
     * An open trade card carries what filter_collect.js needs to refresh it after a collection: the
     * item, quantity and balance of each requirement, and the trade link even while it cannot be
     * paid (hidden, with the locked button shown). A done one-time trade carries none of it, so a
     * collection never brings its link back.
     */
    public function test_render_trade_carries_the_live_update_hooks(): void {
        global $DB, $PAGE, $COURSE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid, $user] = $this->setup_environment();
        $PAGE->set_url('/course/view.php', ['id' => $COURSE->id]);
        $PAGE->set_course($COURSE);
        $code = $this->create_trade($instanceid, $itemid, $this->create_item($instanceid));
        $tradeid = $DB->get_field('block_playerhud_trades', 'id', ['code' => $code]);
        $DB->set_field('block_playerhud_trade_reqs', 'qty', 3, ['tradeid' => $tradeid]);
        $shortcode = "[PLAYERHUD_TRADE code={$code}]";

        $html = html_entity_decode((new text_filter($context, []))->filter($shortcode));
        $this->assertStringContainsString('data-ph-trade-open="1"', $html);
        $this->assertStringContainsString(
            "data-ph-req-itemid=\"{$itemid}\" data-ph-req-qty=\"3\" data-ph-req-have=\"0\"",
            $html
        );
        $this->assertStringContainsString('ph-trade-owned', $html);
        $this->assertStringContainsString('tradeid=' . $tradeid . '&', $html, 'The link is there, hidden, to be shown later.');
        $this->assertSame(['locked'], $this->visible_trade_actions($html));

        $DB->set_field('block_playerhud_trades', 'onetime', 1, ['id' => $tradeid]);
        $DB->insert_record('block_playerhud_trade_log', (object) [
            'tradeid' => $tradeid, 'userid' => $user->id, 'timecreated' => time(),
        ]);
        \filter_playerhud\output\render::reset_caches();
        \filter_playerhud\text_filter::reset_caches();

        $html = (new text_filter($context, []))->filter($shortcode);
        $this->assertStringContainsString('ph-trade-widget-card', $html);
        $this->assertStringNotContainsString('data-ph-trade-open', $html);
        $this->assertStringNotContainsString('data-ph-req-itemid', $html);
        $this->assertSame([], $this->visible_trade_actions($html));
    }

    /**
     * The countdowns of the page get the time of the server, so a device whose clock runs fast does not see them expire
     * early and reload the page over and over.
     *
     * @covers \filter_playerhud\text_filter::filter
     */
    public function test_countdowns_get_the_server_time(): void {
        global $PAGE;
        $this->resetAfterTest(true);
        [$context, $instanceid, $itemid] = $this->setup_environment();
        $this->create_drop($instanceid, $itemid, 'NOWCODE');
        $PAGE->set_url('/');
        $before = time();

        (new text_filter($context, []))->filter('[PLAYERHUD_DROP code=NOWCODE]');

        $js = $PAGE->requires->get_end_code();
        $this->assertSame(1, preg_match('/block_playerhud\/timers.*?"now":(\d+)/s', $js, $matches));
        $this->assertGreaterThanOrEqual($before, (int) $matches[1]);
        $this->assertLessThanOrEqual(time(), (int) $matches[1]);
    }
}
