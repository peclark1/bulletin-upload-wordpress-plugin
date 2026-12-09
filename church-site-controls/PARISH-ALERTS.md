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
