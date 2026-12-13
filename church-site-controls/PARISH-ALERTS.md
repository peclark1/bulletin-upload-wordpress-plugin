# Parish Alerts — v0.5.0 development

Status: first implementation increment; NOT a deployable release. Base is CSC v0.4.4, matching the observed production version. No permanent staging site. Do not deploy this branch until the release gates below pass.

## Staff-approved scope

Urgent, non-rotating site-wide notice below navigation and above the page hero, with readable mobile layout. Separate from Parish Promotions. Categories: WEATHER ALERT (amber), CANCELLATION (red), PARISH ALERT (blue); always include text, not color alone. No active alerts means no empty public banner. Provide a link to the current weather policy once the staff-approved document and URL are confirmed; do not assume the archived 2019–2020 PDF is current.

Manual workflow: authorized parish editor can create, preview, explicitly publish and withdraw notices. Require a start and explicit expiry in the parish timezone, display the affected location/service and timing in plain language, retain audit history. Admin-only preview must be visibly labeled and never enter the anonymous feed. Support simultaneous distinct notices. No automatic changes to Mass or bulletin schedule data.

## Flocknote integration

The parish uses the Everyone RSS feed. Store its approved URL in configuration, not in public JS or a public REST response. Restrict outbound fetching to the configured HTTPS Flocknote feed; bound size, timeout, redirects, and parse XML safely. Do not expose raw feed, private records, credentials or staff metadata.

Explicit prefixes at the beginning of the title are the initial proposed opt-in protocol. Ordinary items, including historical cancellations without a prefix, must not auto-publish. First successful fetch records existing GUIDs without publishing. Later polls deduplicate GUIDs and likely duplicate text/email versions within a bounded time window; never use a content hash as a permanent suppression identifier.

RSS may truncate descriptions and does not provide expiry or sender identity reliably. Initial importer is review-only; automated public publication remains disabled until staff-approved syntax, adequate text, explicit expiry and identity/trust controls are validated. Do not infer event time or expiry from publication timestamps. Reject invalid/future-skewed timestamps as appropriate. On failure preserve existing manually published alerts until their explicit expiry; report feed health and last successful poll. No replay of historical items after restarts. Email fallback deferred until RSS viability is tested.

Poll target: every 2–3 minutes; verify actual scheduler cadence on HostGator (WP-Cron is traffic-dependent). No external email or new scheduled job without operator approval.

## Cache and accessibility

Use a cache-safe live endpoint returning only active public alert data, no-store headers and expiry enforcement on every request. Test hosting/CDN behavior, existing open tabs, immediate withdrawal, refresh on visibility change, and client failure behavior. No expired sample or stale cancellation on cache/network failure. Provide a non-JavaScript recovery path or explicitly document limitation before release. Confirm actual Kadence placement and mobile behavior rather than assuming a hook works. No automatic content edits to homepage or theme settings.

## Release gates

- Verify post-cleanup production backup and existing plugin rollback package before installation.
- Test pure rules, WordPress permissions/nonces, concurrent edits, input validation, escaping, scheduling, feed baseline, duplicate handling, malformed XML, outage and expiration.
- Test synthetic messages offline; no test cancellation on the public parish website.
- Run existing CSC and all other plugin regression suites, build versioned ZIP.
- Feature flag defaults off; install only with operator approval. Verify admin-only preview, public endpoint empty, and unchanged promotions/bulletin/forms.
- Explicit operator approval for public enablement and separately for any unattended RSS publication.
- Record rollback steps and staff instructions. No deployment to removed design-demo.

## First increment

Pure rule class and regression cases cover strict opt-in prefixes, valid unambiguous local times (including DST boundaries), half-open visibility window, draft/withdrawn exclusion and duplicate candidate fingerprint. No WordPress hooks or live network requests are installed in this increment. Remaining work: manual record management, audit and preview, front-end banner, feed importer, cache verification, CI and release.

## Second increment (0.5.0-dev1)

Manual admin screen and private live preview are implemented. Records and before/after audit history are stored together in a non-autoloaded option with optimistic revision and binary SQL compare-and-swap. Editors with both edit_pages and publish_pages can manage records on the explicitly authorized canonical production site. Public publication requires both a separate wp-config opt-in and a checked confirmation. Drafts, future, withdrawn and expired records never appear in the active feed. Explicit Central Time expiry is mandatory; the proposed maximum window is seven days.

Public banner uses kadence_after_header, an empty cached shell, an anonymous no-store REST feed, safe text rendering, 30-second refresh and local expiry. On a failed or stale fetch, clear the banner. A severely incorrect device clock may suppress notices. Verify the exact Kadence header placement (including transparent header/mobile), CDN/HostGator cache behavior and real request timing. Non-JavaScript visitors receive a Flocknote reminder when public display is enabled; a staff-approved permanent weather-policy page and better independent fallback remain to be developed.

Flocknote review is intentionally **manual poll only** in this development build. No WP-Cron events, outgoing emails, automatic publication or message expiry inference. Excerpts remain separate from manual alerts and are visible only to authorized staff. First check establishes a baseline; later checks consider explicitly marked new messages and suppress duplicates within six hours. Review candidates age out after two days. Test the actual feed format and credentials before enabling.

Configuration (examples only; do not enable public display during private testing):

```php
define('CSC_PRODUCTION_ALERTS_ENABLED', false);
define('CSC_ALERT_FLOCKNOTE_REVIEW_ENABLED', false);
// Set the approved RSS URL when the review feature is authorized:
// define('CSC_ALERT_FLOCKNOTE_FEED_URL', 'https://rss.flocknote.com/882884');
// Set the current staff-approved HTTPS weather-policy page or PDF URL:
// define('CSC_ALERT_WEATHER_POLICY_URL', 'https://stpeterpr.org/...'); 
```

Existing CSC production site opt-in is still required. No production flag, RSS fetch or database change has been performed by the development branch itself. Keep version suffix dev1 until regression and integration gates are satisfied. Added pure-rule and isolated WordPress-stub tests plus JS syntax checks to the existing Makefile target. The stub tests are not a WordPress deployment test. Real permission/nonces, atomic writes, rendering, scheduler and cache behavior still require testing.

Next: verify CI, harden based on actual test results, add approved current weather policy, test private preview and Flocknote review after explicit installation approval. Scheduled polling and automatic publication remain separate follow-up gates.

## Third increment (0.5.0-dev2)

Production dev1 checks, reported by Peter on December 8: plugin upgraded, existing site functionality checked, draft stored and audit displayed. Public display remained OFF. Flocknote initially failed with http_request_not_executed because WordPress had WP_HTTP_BLOCK_EXTERNAL=true; Peter added rss.flocknote.com to WP_ACCESSIBLE_HOSTS without disabling the block. First successful check shown at 21:49 Central, no historical imports shown.

Dev2 adds private website preview of a saved draft on the homepage via a generic empty shell and authenticated, nonce-bound POST to admin-ajax.php. No private draft text or nonce in the public page HTML. Preview credentials are carried in the browser fragment, not the HTTP URL. Preview is conspicuously marked and cleared on page hide; private response is no-store. Do not share preview links. Actual browser, logged-out and caching checks remain required. Public enable flag remains independent.

New admin layout, confirmed draft deletion with retained audit, and review candidate prefill: the imported excerpt requires explicit expiry and must first be saved as a draft. Source GUID is retained and linked to the corresponding alert. Review candidates age out after two days; imported drafts remain in the alert store.

Scheduled polling is separately opt-in:
```php
define('CSC_ALERT_FLOCKNOTE_SCHEDULE_ENABLED', true);
```
Do not set until the operator authorizes it. Existing review enabled and feed URL settings are required. An administrator visiting wp-admin registers the two-minute WP-Cron event; disabling the flag stops polling and an administrator visit removes the event. Actual execution depends on WordPress Cron and hosting traffic; check last attempt and success and consider a server-side cron if necessary. Manual checks and scheduled checks share an atomic attempt reservation and diagnostic state; the existing RSS baseline is retained. Failed fetches do not alter the queue or published alerts. No automatic public publication or outbound notifications. No new production configuration or installation performed by development itself.

Rollback: keep dev1 ZIP and verified backup; turn schedule flag off before downgrading, clear csc_alert_flocknote_tick if necessary with WP-CLI. Both versions share the same option keys; dev2 adds fields without a migration. Public alert flag remains false during preview tests. Verify production-specific WordPress admin-ajax/nonce security, actual Kadence placement, cache isolation, mobile layout, candidate prefill/deletion and cron cadence before enabling public alerts. No test Flocknote message to parishioners.

## Fourth increment (0.5.0-dev3)

Dev2 live private preview worked on the production homepage, but the transparent Kadence masthead overlapped the alert. Peter approved a dark blue navigation background and a full-width alert with content aligned to the normal site container.

Dev3 toggles an HTML class only while an actual public or authenticated private alert is visible. Scoped CSS puts the outer masthead into normal document flow with a dark blue background (#142d4c), without modifying the saved Kadence settings or positioning of inner sticky rows. Alert content uses the theme global content width and edge padding variables (with fallbacks). Removal, expiry, failed retrieval and hiding a private preview remove the temporary class.

A Node test executes the actual alert script against a minimal simulated DOM and controlled timers, checking empty/disabled state, authorized-preview success, failure, expiry and class cleanup. This is not a geometry or browser-rendering test. Verify real desktop/mobile headers, sticky navigation after scrolling, mega menus, no-alert restoration and anonymous access before enabling public alerts. No automatic polling or publication flags are changed by this increment.

## Automatic publication and staff demonstration — 0.7.0-dev1

Based on Church Site Controls 0.6.0-dev4 (Highlights and Promotions preserved). The December 9 staff review and historical examples cover March 13 all-activity closure, February 18 Ash Wednesday weather advice and partial cancellation update, March 3 daily Mass cancellation, and November 30 advance Friday Mass cancellation. Flocknote remains primary. The website does not send text/email, change the Mass schedule, or post to Flocknote.

### Proposed subject convention (demo, not yet approved for launch)
Use parish-wide Everyone email, only for public messages. Send normal text and body as usual. Because RSS does not reliably distinguish email vs text/sender or prove the body is complete, the full website notice belongs in the subject. The trailing expiry marker also makes an accidentally truncated subject fail validation. No arbitrary excerpt is automatically published.
- CANCELLATION: No Mass, Rosary or Stations at either church today | through today
- WEATHER ALERT: Use caution traveling to Mass at both churches today | through today
- CANCELLATION: No 9 AM Mass at St. Peter's on December 18 | through 2026-12-18
- CANCELLATION: UPDATE: 12:10 PM Mass at St. Peter's; evening Masses canceled | through today | replaces No Mass, Rosary or Stations at either church today

Examples are fictional demo wording derived from historical situations; do not send these to the parish. Date uses the publication's Central calendar day for today, or explicit ISO last affected date, expires at following Central midnight, maximum 7 days. Include all affected activities, date, time and locations in the headline; the parser validates syntax and dates, not the factual or semantic correctness of natural-language text. A correction must identify exactly one earlier active automatic notice by exact headline and replaces it atomically, not unrelated notices. If staff edit a notice manually it no longer qualifies for automatic replacement. Staff can edit/withdraw directly. Ordinary messages ignored; incomplete or invalid marked messages held for review. No historical replay and no automatic reappearance of a withdrawn notice on repeated polling. Public display and automatic publication require separate explicit enable flags.

### Private demo acceptance
Install only Church Site Controls 0.7.0-dev1 from CI. Leave production alerts false, existing Highlights/Promotions flags and Flocknote polling as-is. Open Parish Alerts > Private demonstration — simulate Flocknote. Reset demo, simulate a same-day notice, open Website preview, simulate a duplicate, then an explicit correction, and check the old notice is replaced. Advance demo one day and refresh the preview; it must no longer show the simulated alert. Also test an ordinary message and invalid/missing expiry, an advance cancellation, and an incognito copied preview URL. Demonstration records use a separate non-autoloaded option with atomic revision checks; no actual public alert, email, text or Flocknote network call. Synthetic RSS exercises the same parser and automatic decision logic, but does not test real provider formatting or delivery. Manual draft workflow and public REST feed unchanged.

### Production activation — deferred until staff demo and real-feed verification
Keep CSC_PRODUCTION_ALERTS_ENABLED false for demo. Automatic writes additionally require CSC_ALERT_FLOCKNOTE_AUTO_ENABLED true and CSC_ALERT_FLOCKNOTE_AUTO_START (explicit Central local activation datetime, YYYY-MM-DDTHH:MM). Do not add these settings yet. Use a fresh activation boundary each intentional reactivation, avoiding older candidates. The existing polling importer remains the trusted configured RSS source; use a separate controlled Flocknote group/feed for actual end-to-end testing before authorizing live automatic publication. Verify full subject, punctuation, timestamps, duplicate text/email behavior, and actual RSS truncation. RSS is not sender-authenticated at item level; staff must reserve this convention for authorized public notices. Review-only fallback is retained. WordPress Cron is traffic dependent. Current policy URL remains a separate staff-approved setting. Regression tests cover parsing, deduplication, updates, expiry, public gate, source cutoff and demo isolation; browser and provider acceptance remain required.
