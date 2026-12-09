# Parish Highlights & Promotions v0.6.0

## First increment: Highlights (dev1)

Based on the installed Parish Alerts 0.5.0-dev3 branch, not main. No changes to alert publication, Flocknote polling, existing promotions, home page content, or production configuration. Automatic Flocknote publication remains pending staff feedback.

- Separate Parish Highlights admin menu: create/edit drafts, preview, publish only on an authorized and enabled installation, withdraw to draft.
- Plain text schedule/description, title, optional HTTPS full-schedule link, inclusive Central Time first and last display days.
- Multiple highlights can overlap; they render as stacked text cards in a single warm navy/gold section. No flyer required.
- Non-autoloaded storage and optimistic compare-and-swap prevent stale staff edits.
- Production defaults off; public feed contains active published records only. Private draft preview uses a session-bound nonce in the URL fragment and authenticated AJAX, no draft content in cached page HTML.
- Cache-safe REST fetch on each visit, refresh every minute while visible, and local expiration at Central midnight. JavaScript is required.
- Explicit placement: insert a WordPress Shortcode block containing [parish_highlights] immediately before the Weekend Mass section of Home (page ID 3498), outside the promotions wrapper. No automatic post content writes. The shortcode is empty when disabled outside preview. Purge page cache after placement, upgrade/activation, or removal.
- Version 0.6.0-dev1 is a test increment, not a release; only install Church Site Controls from the CI bundle.

## Acceptance (before public enable)

1. Confirm current production plugin 0.5.0-dev3, fresh backup, public alerts disabled; leave all Flocknote settings unchanged.
2. Install 0.6.0-dev1 as replacement; verify existing promotions, navigation, Mass schedule, Parish Alerts preview and scheduled polling.
3. Add shortcode to Home at approved placement, check normal logged-out homepage unchanged.
4. Save a draft using clearly fictional test text, date range and an actual non-sensitive full-schedule URL. Check private desktop and mobile website preview, normal homepage, and copied preview URL in incognito (must not show the draft).
5. Confirm date boundary, overlapping cards, withdrawal and expiration with automated tests and authorized controlled preview. No test content publicly published. Keep production gate off until explicit approval.
6. Before production activation, remove or retain drafts only, publish real staff-approved content, and confirm cache purge and page layout. Enable with CSC_PRODUCTION_HIGHLIGHTS_ENABLED true only after approval.

## Next increment: readable promotions

Keep the current uncropped artwork and Weekly Events / More Information workflow. Add optional readable event date/time, location and description separate from display dates; existing promotions remain valid without new fields. Preserve both existing links, ordering, scheduled dates, staff and MCP workflows. Use static cards for 1–3 managed items, retain carousel with manual controls and reduced-motion behavior for 4+, and preserve archived design samples as staging only. Gate layout changes separately for acceptance. Test one, two, three and four or more promotions on desktop and mobile, including old records and mixed image dimensions.

## Second increment: structured seasonal layout (dev2)

Dev1 live private preview confirmed placement above Weekend Mass but the small text-only card did not match the approved staff mock-up. Dev2 replaces it with a viewport-wide cream seasonal band, optional gold introductory heading, prominent navy main headline, optional introduction, white rounded schedule card, gold date headings and large times with church names beneath, and a navy full-schedule button.

Each schedule entry has a Central Time service date and time, location, and optional occasion label. Staff add/remove entries as needed (up to 30); services are sorted by date/time and grouped by date. Occasion text is shared within a date; inconsistent labels, duplicate services, malformed or partial entries are rejected. Dates and 12-hour times are formatted automatically. Empty schedule entries are ignored; a text-only highlight remains valid without a schedule. Existing dev1 drafts remain intact; edit the draft to add the new fields. No migration, no example Mass times seeded, no changes to publication gates or promotions.

Acceptance:
- Upgrade only Church Site Controls to dev2; leave existing shortcode in place, clear page cache.
- Edit the test draft, set introductory heading, main title, intro, schedule heading, add three test services across two days, optionally set a real safe link and custom button label. Save draft and use Website preview. The mock-up schedule was illustrative; confirm actual service times with staff before any publication.
- Compare desktop screenshot to the proposal. The full-width band should reach the page edges without horizontal scrolling; white inner card should align with site content. Two services on one date share a row on desktop, one service is centered; narrow phone displays stack.
- Verify existing text-only highlight, hidden section with public display off, copied preview in incognito, and alerts/promotions behavior. Confirm no extra whitespace or horizontal scrolling when hidden.
- Public enable remains a separate explicit approval. Subsequent increment improves promotions; weather policy strip remains part of the separate Parish Alerts work.

Automated tests cover schedule validation, sorting, grouping, date/time labels, text-only backward compatibility, existing date and authorization gates, and actual JS renderer behavior with mocked DOM/fetch. Actual Kadence page geometry and mobile layout still need production private preview acceptance.

## Third increment: hero transition (dev3)

Desktop and mobile-sized private previews of dev2 showed the staff-approved seasonal layout, with a small white gap above Highlights. Production Home (3498) was inspected read-only: the full-width Cover block is immediately followed by the [parish_highlights] shortcode. Dev3 removes only the adjacent cover's bottom margin when the Highlights section is visible, supporting a bare shortcode result or shortcode wrapper. No post content writes or global spacing changes. The rule is inactive when Highlights is hidden.

The existing Parish Weekly Events page (3636) already includes an Advent & Christmas Schedule section with anchor advent-christmas-2026 and the complete graphic and printable PDF. For the draft use:
- Button text: View Full Advent & Christmas Schedule
- Full schedule link: https://stpeterpr.org/?page_id=3636#advent-christmas-2026

Acceptance: install dev3 only; edit the draft link, save, clear cache, confirm the cream section joins the hero without a white strip, confirm the navy button leads to the intended section, and confirm mobile and incognito/no-highlight layout. Actual browser geometry remains to be verified. Public enable remains off. Existing Parish Alerts, polling and promotions remain unchanged.

## Fourth increment: adaptive Parish Promotions (dev4)

Dev3 Christmas highlight was published after comparison with the staff schedule; keep its existing gate, record and shortcode intact. The first promotions increment adds optional When, Where, and short description fields to existing records, shared by staff UI and MCP abilities. These are display text, not the existing inclusive publication dates; old records require no migration. Partial MCP edits retain metadata, and existing artwork and More Information / Sign Up URLs are preserved.

New display is separately gated by CSC_PROMOTIONS_CARDS_ENABLED (false/unset by default). The public feed selects legacy unless that gate and existing managed mode are enabled. One to three active published promotions use static equal-height cards; four or more use a carousel with readable titles/details, the existing keyboard/swipe/pause controls and reduced-motion support. No active records hides the section. All artwork is contained, never cropped. Mobile cards stack.

Acceptance:
- Install dev4 only, keep production highlights enabled and alerts disabled. Do not add CSC_PROMOTIONS_CARDS_ENABLED yet.
- Go to Parish Promotions > Preview new homepage layout. Private preview uses only current active published promotions, authenticated AJAX with a session-bound nonce; anonymous copied URLs fall back to the old public layout. No drafts or fabricated events in the preview. Normal visitors retain the current carousel.
- Test 1/2/3 and 4+ cards in renderer regressions; actual live preview reflects active record count, so visual verification of other counts requires a suitable future set of real records or a separate private fixture.
- Verify text details, artwork, existing links, scrolling, mobile, and the existing Christmas highlight. Existing records may have only a title and artwork until staff enter verified details.
- Only after acceptance, explicitly enable CSC_PROMOTIONS_CARDS_ENABLED and clear caches. To roll back presentation, set it false and purge cache. No changes to Parish Alerts or Flocknote.
