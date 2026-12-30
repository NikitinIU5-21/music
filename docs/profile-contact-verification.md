# Issue #50 — Profile contact verification

Implementation branch; not approved for production deployment.

Email: session-bound single-use proof, 600-second expiry, existing SMTP transport. Require authenticated subject and password reauthentication before issuing a challenge. Never return the email proof to the browser. Confirm via POST with CSRF protection. The 60-second issuance cooldown persists after consumption; reissuing invalidates the previous challenge. The PHP MySQL smoke workflow runs the session challenge regression test.

Phone: Shared Platform cbf254d0232960f71533705101f512db32114c6b (PR #173, seven CI checks passed) provides the dedicated `profile_change` purpose. The Composer pin and lock resolve to this version. Never use registration/recovery purposes or the local session proof as Telegram ownership evidence. The authenticated product integration remains a release gate.

Contact replacement: current ProfileContactChange is a preliminary adapter, not an atomic transaction. Do not expose it through HTTP until concurrency, primary-contact handling, reset-token invalidation and rollback behavior have been verified. Existing contact must remain usable until the replacement succeeds.

Release gates: authenticated API, delivery and replay tests, cross-account isolation, rate limits, atomic replacement, profile UI and manual acceptance. No production Apply.
