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
