# 🧪 Automated Tests

The filter ships with unit/integration (PHPUnit) and browser acceptance (Behat) tests, executed
on every CI push against the full matrix (Moodle 4.5 → 5.3, PostgreSQL & MariaDB).

### PHPUnit — Unit & Integration Tests

| Test file | Cases | What is covered |
|-----------|------:|----------------|
| `filter_test.php` | 45 | Shortcode parsing into the collect button; zero N+1 queries across 5 simultaneous drop shortcodes on one page; drop visibility when gamification is paused; the privacy null provider's reason string; shortcodes stripped for guests/site front page and for a course without a block instance; the assets modals fragment renders real HTML; a secret item renders as a mystery placeholder until collected; a null item description does not crash `base64_encode()`; limit-reached and cooldown drop states render disabled with no collect action; a valid trade code resolves and renders the trade card, an unknown code renders nothing (guards against ID enumeration); the widget shows an opt-in button when paused and the full HUD when active; the Moodle app redirects to the block's Backpack view instead of rendering AJAX triggers; an item description containing an XSS payload is sanitised with `format_text()` before being base64-encoded into `data-desc-b64`; a crafted `configdata` payload is deserialised with `unserialize_object()`, so an arbitrary class's `__wakeup()` never fires; the drop and trade Mustache templates escape non-image icon/emoji content (double-mustache); a user with `block/playerhud:view` explicitly prohibited never sees rendered shortcodes; a description containing the filter's own `[PLAYERHUD_DROP ...]` shortcode is not re-expanded, proving the reentrancy guard without triggering the real unbounded recursion it prevents; a drop's collection limit is reached by counting *events* against the new engine's `stack_log`, not units granted, and a `value > 1` drop still shows as available after a single event that granted several units at once; render_trade() recognises an affordable balance held only in the new engine's `stack` table, not just the legacy inventory rows; calling `filter()` twice for the same drop in one request does not double-count its collection progress; a drop's item media, bulk-loaded by an earlier `preload_data()` batch, survives an unrelated later batch in the same request instead of being discarded, so re-rendering it queries the file storage exactly once (the unrelated batch's own load) rather than twice; in card mode an unlimited multi-unit drop shows the "1 of ∞" progress badge above the icon and folds the quantity into the button text, a finite drop collectible more than once shows its progress badge, a single-use single-value drop shows none, and image mode keeps its own quantity badge beside the progress badge; the cooldown badge of an image drop matches the stylesheet rule that positions it; the collect link of a drop carries the drop code and the link of a trade left out of the shop carries the signature the block asks for (not the shortcode code, derived from the id for older trades), and the block collects or trades through them; a trade is found by its stored code, so restored shortcodes keep working after the trade gets a new id; with the items feature turned off, drop and trade shortcodes disappear while the widget stays; a trade is hidden when one of its items is disabled, when its reward is for another RPG class, or outside its group or grouping; units marked as consumed or revoked no longer count towards what the player can pay; a one-time trade already done stays on the page as "already redeemed", with no link, while a repeatable one is still offered; an open trade card carries the data `filter_collect.js` needs to refresh it after a collection, and a done one-time trade carries none of it; the item modal has an accessible name; every template declares the plugin as its package |
| `escaping_test.php` | 6 | An item, trade or class named with an ampersand and quotes reaches the drop, the trade card and the widget escaped exactly once, with the site setting `formatstringstriptags` both on and off |
| `install_test.php` | 1 | A fresh install leaves the filter enabled, not in Moodle's default "Off, but available" state, so shortcodes do not stay as literal text |
| **Total** | **52** | |

```bash
vendor/bin/phpunit --testsuite filter_playerhud
```

**Line coverage by class** (PHPUnit + Xdebug):

| Class | Line coverage |
|-------|:-------------:|
| `output\assets` | 100% |
| `privacy\provider` | 100% |
| `db/install.php` | 100% |
| `text_filter` | 96% |
| `output\widget` | 93% |
| `output\render` | 88% |
| **Overall** | **91%** |

Every function and method is executed by at least one test; the uncovered lines are branches inside them.

### Behat — Acceptance Tests

| Feature file | Scenarios | What is covered |
|--------------|----------:|----------------|
| `filter_playerhud_badges.feature` | 1 | Collecting a drop updates the card's visible progress badge ("1 of 3") without a page reload |
| `filter_playerhud_modals.feature` | 6 | Collecting a drop via the shortcode's AJAX action does not redirect the page; opening item details from the widget stash after collecting; the description modal does not render raw HTML tags as visible text; an XSS payload in an item description does not leak into the modal's actual HTML (`onerror`, `<script`) — the HTML-level regression for the finding fixed in `render_drop()`; the modal never shows raw `[[...]]` string placeholders; clicking the item trigger multiple times never duplicates the modal in the DOM |
| **Total** | **7** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@filter_playerhud --profile=chrome
```
