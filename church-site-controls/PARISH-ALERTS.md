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
