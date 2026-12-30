# Issue #50 — Profile contact verification

Implementation branch; not approved for production deployment.

Email: session-bound single-use proof, 600-second expiry, existing SMTP transport. Require authenticated subject and password reauthentication before issuing a challenge. Never return the email proof to the browser. Confirm via POST with CSRF protection. The 60-second issuance cooldown persists after consumption; reissuing invalidates the previous challenge. The PHP MySQL smoke workflow runs the session challenge regression test.

Phone: pinned Shared Platform fc2f7b1709f01d26477f2e8ed88b28d15efe8133 supports registration and recovery proof purposes only. Do not repurpose either for contact changes. The dedicated `profile_change` purpose is being implemented in the separately approved Shared Platform PR #173. Do not use the local session proof as Telegram ownership evidence. Upgrade the pin only after the platform regression suite passes.

Contact replacement: current ProfileContactChange is a preliminary adapter, not an atomic transaction. Do not expose it through HTTP until concurrency, primary-contact handling, reset-token invalidation and rollback behavior have been verified. Existing contact must remain usable until the replacement succeeds.

Release gates: authenticated API, delivery and replay tests, cross-account isolation, rate limits, atomic replacement, profile UI and manual acceptance. No production Apply.
