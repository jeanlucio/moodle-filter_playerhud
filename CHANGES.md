# Changes

## [v1.11.0] — 2026-12-19

- Changed: the collect link of a drop carries the code of its shortcode, and the link of a trade
  carries a signature made with a secret of the site. block_playerhud v1.18.0 checks them, so
  students can no longer collect drops or make trades by trying ids. Requires block_playerhud
  v1.18.0 or later.

## [v1.10.0] — 2026-12-08

- New: a trade card refreshes after the user collects one of its items in the same page: the owned
  count and the trade button update without reloading. Requires block_playerhud v1.15.0 or later;
  with an older block the card updates on the next page load, as before.
- Fix: the initials shown in the widget for a user without a profile picture are as large as a
  picture.
- Fix: a long name in the widget wraps onto a second line before it is cut, instead of showing
  little more than the first name.

## [v1.9.0] — 2026-12-05

- New: a one-time trade the user already made stays in the content with a disabled "Already
  redeemed" button, as in the block's shop, instead of disappearing. The owned count under "You
  pay" is not shown on it.
- Fix: the player widget keeps its layout in a narrow content column on a wide window (a course
  format with a narrow column, a side panel, browser zoom): when its three columns no longer fit,
  the actions move to a full-width row below.
- Fix: the cooldown badge under a drop shown as an image no longer covers the next line of text.
- Fix: item, character, group and trade names containing an ampersand showed `&amp;amp;` in the
  drop, the trade card and the widget.
- Changed: new activity icon, an original drawing for the Player plugins.

## [v1.8.0] — 2026-10-15

- Fix: `[PLAYERHUD_TRADE]` shortcodes are resolved by the trade code that block_playerhud now
  stores, so they keep working after a course backup and restore. Requires block_playerhud
  v1.11.0 or later.
- Fix: drop and trade shortcodes are removed when the Items feature is turned off in the block,
  instead of showing cards whose button the server always refuses.
- Fix: a trade card is no longer shown when the block would refuse the trade: an item of the
  trade is disabled, a reward is restricted to another RPG class, the user is outside the group
  or grouping the trade is limited to, or a one-time trade was already performed.
- Fix: the balance on a trade card ignores units already consumed or revoked, using the same
  rule the server applies when the trade is made, so the card no longer offers a trade the user
  cannot pay for.
- Fix: the item details dialog has an accessible name for screen readers.
- Fix: the cooldown badge of a drop shown as an image is positioned over the image again; its
  style rule never matched the element.
- Fix: the emoji on the drop button is escaped by the template instead of being built as HTML in
  PHP.

## [v1.7.2] — 2026-09-25

- Confirmed: tested and confirmed compatible with Moodle 5.3.

## [v1.7.1] — 2026-09-04

- Fix: drop card `data-*` attributes are now escaped individually by the Mustache template
  instead of being assembled by hand into a single string, closing a latent risk that a
  future attribute could be added without escaping.
- Update: added the MDL Shield security-review badge to the README and documentation site.

## [v1.7.0] — 2026-09-03

- New: the filter is now enabled automatically on a fresh install, so drop shortcodes
  render without a separate "enable the filter" step.
- New: drop cards and the drop modal show how many units each collection grants, matching
  block_playerhud's item-quantity feature; collection count and per-collection quantity
  are shown as separate badges.
- Change: the drop card's info badges (progress, cooldown, unlimited) were clarified and
  repositioned; the unlimited-badge contrast was fixed.
- Fix: drop limits and trade affordability now sum both block_playerhud's legacy per-unit
  storage and its new quantity balance, so a drop is no longer locked prematurely and
  trades are priced correctly.
- Fix: `preload_data()` no longer double-counts a drop's collection events or overwrites
  its own media cache.
- Fix: the client-side collect error path no longer fails for lack of its own status
  strings.
- Requires block_playerhud 2026090301 (v1.9.0) or later.

## [v1.6.4] — 2026-08-03

- Update: renamed an internal test fixture and softened wording in the security
  regression test suite; no functional change, same assertions and code paths covered.

## [v1.6.3] — 2026-08-03

- Update: the PlayerGames Ecosystem badge in the README and documentation now links to
  the ecosystem site (`jeanlucio.github.io/playergames`) instead of the old Plugins
  Directory contributor listing.

## [v1.6.2] — 2026-08-03

- Fix: `docs/` and `.github/` are now excluded from the release archive via
  `.gitattributes` (`export-ignore`), so the Plugin Directory zip no longer ships the
  GitHub Pages source and CI workflow files.

## [v1.6.1] — 2026-08-03

- Fix: item descriptions are now sanitised with `format_text()` before reaching the
  client, closing a stored XSS where a teacher-authored `<img onerror=...>` in a drop
  or trade description could execute in the session of any student opening its modal.
- Fix: the filter now enforces `block/playerhud:view` before rendering the HUD, drops
  and trades from shortcodes, matching the capability check already applied to the
  block's own actions (collecting, trading).
- Fix: descriptions cleaned with `format_text()` no longer re-expand shortcodes, which
  previously caused unbounded recursion (and a fatal request) when a description
  contained the same `[PLAYERHUD_DROP ...]` shortcode as its own item.
- Fix: `render_drop()` no longer crashes on a `null` item description.
- Fix: the block's `configdata` is now deserialised with `unserialize_object()` instead
  of a bare `unserialize()`.
- Add: PHPUnit and Behat coverage for the fixes above (22 PHPUnit cases, 6 Behat
  scenarios in total).
- Update: full documentation (features, shortcode syntax, security details, test
  breakdown) moved to a GitHub Pages site; README is now a short entry point linking
  to it.

## [v1.6.0] — 2026-06-24

- Add: collecting an item through the in-text widget now triggers the milestone
  celebration popups (level-up, the first PlayerCoin and beating the game) with the
  Huddy mascot, matching the block. Mascot art is served as WebP.

## [v1.5.0] — 2026-06-04

- Add: filter widget avatar now displays the equipped item image (or emoji) instead
  of the Moodle user profile picture.
- Add: +N overflow badge in the widget stash now opens a popover listing the hidden items.

## [v1.4.1] — 2026-05-19

- Fix: `aria-label` misuse warnings in widget.mustache — added `role="img"` to
  the inline karma `<span>` (label differs from visible text); removed redundant
  `aria-label` from the karma `<div>` in the modal body (visible text is identical).

## [v1.4.0] — 2026-05-15

- Add: declare supported Moodle versions [405, 502] in version.php.

## [v1.3.5] — 2026-05-13

- Add: widget stash limited to 5 unique items; +N overflow badge appears when
  inventory exceeds the limit, consistent with the block sidebar.
- Add: Behat acceptance test suite covering collect redirect, modal from widget
  stash, HTML tag leakage, string placeholders and DOM duplication.
- Fix: char modal now uses `theme_boost/bootstrap/modal` with `getInstance`
  fallback chain for BS4/BS5 cross-version compatibility; modal hoisted to body
  before `show()`; description rendered with triple braces to preserve HTML.
- Fix: Bootstrap 4/5 compatibility — calendar icon changed to `fa-calendar`;
  gap fallback for badge row; `ph-help-trigger` spacing via CSS.
- Fix: `sr-only` removed from templates; `.visually-hidden` CSS fallback added
  for Moodle 4.5 (Bootstrap 4 does not define this utility).
- Update: plugin icon.

## [v1.3.4] — 2026-05-06

- Fix: item modal no longer fails to open in forum posts — modal HTML is now
  appended to `$text` so it is present in the DOM when `filter_collect.js`
  runs, regardless of rendering context (forum nested v2, etc.).
- Fix: `js_call_amd` argument exceeded Moodle 4.5's 1024-character limit;
  strings are now registered via `strings_for_js` and read in JS via
  `M.util.get_string()`, and the modal is no longer passed as an AMD argument.
- Fix: filter DB query count reduced from 7 to 5 — player record is shared
  from `text_filter` to `render` via `populate_player_cache()` (eliminates a
  duplicate query), and the RPG class lookup is skipped for items with no
  class restriction (`required_class_id = '0'`).

## [v1.3.3] — 2026-05-05

- Fix: custom text in secret item drops is now shown correctly instead of "Mystery Item"

## [v1.3.2] — 2026-04-28

- Add dynamic CI and release badges to README
- Show player group widget in filter widget (soft dependency on mod_playergroup)

## [v1.3.1] — 2026-04-23

- Initial stable release
