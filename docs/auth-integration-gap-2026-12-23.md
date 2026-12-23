# Auth integration gap — Shared Platform v0.1.0
23.12.2026. Source audit, not implementation or production approval.

## Evidence
packages/auth-core/accounts.js: createAccountRegistration uses evaluateRegistration; login ASCII [a-zA-Z0-9._-], 3–64 chars, password >=15 characters and <=1024 bytes; always creates pending.
password-login.js: createPasswordLogin accepts login only, active accounts only, dummy hash on absent account; activate requires trusted administratorAuthorized; commitSessionIfCurrent atomically rechecks login/password/status.
postgres-account-store.js: scoped transactions, active account check, reset revokes sessions.
profile.js: encrypted contact values, HMAC lookup, email lowercase, phone E.164, findVerifiedContact/getVerifiedContact; setContact rejects existing contact belonging to another subject even if unverified.
contact-verification.js: six-digit challenge, trusted verified session and reauthentication, injected delivery, email/phone.
account-recovery.js: verified contact only, generic response, injected delivery.
Both auth/security packages private, Node >=22, version 0.1.0. No npm registry assumption.

## Required consumer behavior
Open self-registration; contact+password login; delayed email verification; one account, separate workspace roles. Do not fake administrator authorization or verification context. Do not put plaintext contacts into login field. Do not bypass existing password/session primitives.
Proposed limited pre-verification session and opaque internal login. Verified contact resolution must be rechecked atomically with session issuance against contact reassignment, account status and password changes. Unverified contact claims must not permanently reserve another person's identifier, grant recovery, link existing accounts or reveal account existence. Existing setContact uniqueness behavior is a gap; design explicit claim/verification semantics before coding. Safe pre-verification login and duplicate claim handling need a reviewed contract; do not assume an unverified contact can uniquely identify an account. Phone verification delivery provider and cost unresolved. Retain 15-character minimum unless separately reviewed.

## Small next iteration
Pin source release and prepare synthetic import smoke tests independently of unresolved contact flows. Define narrow reusable Auth Core extension only after checking remaining schema/store contracts; preserve backwards compatibility and existing app behavior. No production changes.
Acceptance: concurrent claims, verified owner priority without takeover, generic errors/rate limits, expired/replayed verification, no reset for unverified contact, atomic session issuance with changed contact/password/status, app isolation, real PostgreSQL integration, no PII in logs. Review before enabling open registration.
