# Issue #50 — Profile contact verification

Implementation branch; not approved for production deployment.

Email: session-bound single-use proof, 600-second expiry, existing SMTP transport. Require authenticated subject and password reauthentication before issuing a challenge. Never return the email proof to the browser. Confirm via POST with CSRF protection. The 60-second issuance cooldown persists after consumption; reissuing invalidates the previous challenge. The PHP MySQL smoke workflow runs the session challenge regression test.

Phone: Shared Platform cbf254d0232960f71533705101f512db32114c6b (PR #173, seven CI checks passed) provides the dedicated `profile_change` purpose. The Composer pin and lock resolve to this version. Never use registration/recovery purposes or the local session proof as Telegram ownership evidence. The authenticated product integration is implemented.

Contact replacement: `ProfileContactChange` runs in the caller's ownership-proof transaction, locks the account and checks the exact channel snapshot before inserting a verified contact. It retires only the previously displayed contact, preserves other contacts, and revokes existing recovery tokens. A conflict or stale snapshot rolls back all writes and Telegram consumption. Active lookup-key campaigns block replacement.

Release gates: authenticated API, delivery and replay tests, cross-account isolation, rate limits, atomic replacement, profile UI and manual acceptance. No production Apply.

## Existing student contacts

The student cabinet can now verify the existing primary email or phone (or first stored contact when there is no primary). Issuance requires password reauthentication for the same account and durable source/subject limits. Email proofs are single-use, session-bound, expire after 10 minutes and are delivered through existing SMTP; the email fragment is removed before POST. Telegram uses the dedicated `profile_change` proof and consumes it in the same transaction that verifies the exact existing contact ID and digest. No contact rows, primary flags, passwords or account roles are replaced. Opening an email link in a different browser/session requires reissuing. This existing-only verification path remains independent of the add/change path. MySQL regression tests run in PHP smoke CI.

The synthetic HTTPS lifecycle checks the actual endpoint, CSRF, password reauthentication, unauthorized and replay attempts, stored contact status and the complete email/Telegram confirmation flow. Fixtures use only the disposable CI database and synthetic addresses; no real delivery.

## Add or change a contact

The student cabinet uses the same password reauthentication and ownership confirmation dialog with an optional new contact field. The primary existing contact is displayed until confirmation succeeds. No unverified new contact is written to the database. After confirming, the old displayed row is retired, the newly verified contact becomes primary, and other contacts remain intact. Adding a missing channel uses the same transaction. The new contact may be used for login/recovery only after verification. Both email and phone remain rate-limited per subject, source and destination. Lookup maintenance and concurrent contact edits fail closed. No schema change, Shared Platform change or production Apply. Manual browser acceptance remains required.
