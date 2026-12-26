# Registration contact ownership contract (MVP)

Status: proposed implementation contract, not production-ready.

Shared Platform's existing profile store reserves even unverified contacts and its verification service requires an authenticated, reauthenticated subject. Do not fake those flags or activate pending accounts merely to send codes.

## Required behavior
- Normalize email/phone; never use plaintext contacts as internal login.
- Pending registration claims must not reserve a globally unique contact. Store encrypted destination and keyed lookup, with expiration and bounded attempts. A claim is scoped to an opaque, server-issued registration credential, not an arbitrary subject ID.
- Prove contact ownership using a short-lived single-use code bound to claim, application and destination. Delivery is injected; no actual SMS provider selected.
- Atomically consume proof and claim the verified contact for exactly one account. Existing verified ownership must never be reassigned by registration; direct the owner to sign-in/recovery using generic responses.
- Keep unverified email confirmation deferrable as agreed. A limited pending experience is possible, but safe password login by unverified contact is unresolved; do not expose an ambiguous login or grant ordinary sessions.
- Persist requested roles only through trusted application logic. No client-supplied authorization flags.
- Before public exposure: rate limits, common-password screening, expiry cleanup, generic responses, CSRF/origin policy and real PostgreSQL concurrency tests.

## Acceptance
Two concurrent claims of one destination cannot steal verified ownership. Wrong, expired and replayed codes fail. No plaintext contact/code/password in logs. No password recovery via unverified destination. No cross-application or cross-claim access. No public registration endpoint until these gates pass.


## Implementation status (2026-12-26)

Implemented in MyVocalDiary PR #26 and Shared Platform PRs #167/#168:
- Registration requires email or E.164 phone and stores it encrypted as a pending contact inside the same Auth Core transaction as account, role, consents and onboarding sessions.
- Ordinary login checks verified-contact credentials first, then checks pending contact/password. A pending account receives only onboarding scope; it cannot receive ordinary authenticated access.
- When the user proves the same contact, Auth Core promotes the pending contact to verified atomically rather than inserting a duplicate lookup digest.
- The seven-day host-only resume-cookie/original-password continuation remains unchanged.
- Synthetic MySQL and HTTPS lifecycle checks cover email and phone login, wrong passwords, activation, and restricted onboarding behavior. Production deployment and delivery activation remain separate steps.

## Architecture correction (2026-12-26)

The earlier statements above that the pinned Shared Platform lacks deferred onboarding/activation are superseded by Shared Platform's existing `DeferredRegistration`, `RegistrationClaimIssuer`, `VerifiedRegistration`, and onboarding-session store. Do not build a parallel pending-contact claim service or a unique index for unverified destinations. The approved continuation and 30-day retention behavior is specified in `registration-continuation-retention.md` and is implemented through the existing Auth Core flow after PR #164 is reviewed and merged.
