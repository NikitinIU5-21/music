# Verified registration finalizer
The pinned Auth Core account/profile methods acquire their own connections and transactions. Do not call them from claim-store.finalize expecting atomicity.
Required reusable Auth Core extension: accept a trusted transaction context for pending account creation/activation and verified contact assignment, preserving existing lookup rotation locks, encryption context, unique ownership and account status checks. Never fake administratorAuthorized or verificationAuthorized.
The claim credential, destination proof, account creation, role assignment and proof consumption must be bound to the same registration intent. On failure roll back all writes. Existing verified ownership must not be overwritten. No public endpoint until actual finalizer, login by contact and PostgreSQL race tests pass.
Deferred confirmation remains an unresolved limited-session design; this finalizer does not implement unverified contact login.


## Architecture correction (2026-12-26)

The earlier description of the missing Auth Core transaction/finalizer is superseded. The pinned Shared Platform already provides DeferredRegistration, RegistrationClaimIssuer, VerifiedRegistration::activate()/activateTelegram(), and transaction-bound pending-account activation. Do not add a second finalizer or contact claim store. This repository's remaining integration is the secure browser continuation cookie and application-specific 30-day cleanup adapter described in registration-continuation-retention.md. The dependency change is gated on review/merge of Shared Platform PR #164.
