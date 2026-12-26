# Pending registration continuation and retention

> Актуальный статус: PR #12 и #10 объединены, код установлен через Apply #51869084479. Регистрация выключена, ручная приёмка впереди, Cron не активирован. См. [MASTER-PLAN](MASTER-PLAN.md). Старые контрольные точки ниже исторические.


Status: implementation prepared against merged Shared Platform commit `7ad69a47f80a7757040b93b2673864a6773f3d9a`. Installed Preview #51865062011 passed for candidate `f58d26190f35c7d1a912f6b9f37aa391d79206f0`: 27 tables, zero pending migrations, registration disabled. Follow-up workflow/documentation commit `629714e4729c0641995e117b82928587e1abb7c9` has all three CI workflows green. Remaining gates: manual registration/legal acceptance, review/merge of PR #12, then separately approved publication. No production activation implied.

## User behavior
- A pending account is created through the existing `DeferredRegistration` flow. No second registration service, website or pending-contact uniqueness index is introduced.
- The ordinary onboarding session is short-lived (1 hour).
- A separate continuation credential is issued for at most 7 days. Store it only in a dedicated `__Host-mvd-resume` cookie with `Secure; HttpOnly; SameSite=Strict; Path=/`, no Domain, and an absolute expiry no later than the server-issued TTL. Never put it in a URL, response body, browser storage, logs or analytics.
- Returning with the cookie requires the original account password. A successful continuation rotates both credentials and retains the original absolute 7-day deadline; it does not extend the lifetime.
- The continuation credential is not an authenticated or onboarding bearer token. Only the server-side `OnboardingResume` operation may exchange it plus the password for a new restricted onboarding session.
- The restricted cabinet and role/consent data remain bound to the same subject. Existing email/Telegram proof and activation remain unchanged.
- On activation or an explicit logout from a valid onboarding session, revoke all onboarding credentials and clear the continuation cookie.
- If the user clears cookies, loses the device, or the 7-day credential expires, do not recover an account by unverified email/phone plus password. The user starts registration again. Generic errors must not reveal whether an unverified pending account exists.
- Multiple pending registrations may reference the same unverified destination. They do not reserve contact ownership. The first valid proof/activation wins the verified contact; subsequent attempts cannot displace that owner.

## Retention
- Delete abandoned, unverified pending accounts after 30 days from account creation.
- Cleanup is application-scoped, bounded, transactional, and runs only from a trusted CLI/maintenance job.
- Delete application-owned registration profile data in the same transaction. Shared Auth Core cascades its account-owned profile/contact/consent rows and explicitly removes onboarding credentials.
- Never delete active accounts or accounts with a verified contact. Activation and cleanup serialize on the account row.
- Expired one-time claims and expired onboarding credentials are purged by the existing registration cleanup.
- The cleanup script defaults to Preview. Applying deletion requires explicit `--apply`. Do not configure production Cron in this registration rollout.

## Delivery scope
- Registration creates a pending, unverified account. Email delivery and Telegram notifications are intentionally not configured in this release; contact confirmation is a later task.
- No new DB migrations are expected for the current release. If Preview reports pending migrations, stop and review separately.
- Do not build an app-specific backup system. Shared Platform Backup/Recovery integration is a later task and is not a blocker for this registration release.

## Security and HTTP integration
- Resume endpoint is POST-only, same-origin, CSRF protected, rate limited by trusted source and credential digest, and returns generic failures.
- Rotate PHP session ID on success. Keep onboarding and active session scopes separate.
- Cookie is host-only, HttpOnly, Secure, SameSite=Strict. Clear it on activation, logout, and successful ordinary login if a pending continuation is no longer being resumed.
- No contact-based password login or password recovery before verification.
- Existing approved UI is extended in-place with a small "Continue registration" state; no duplicate site or registration flow.

## Acceptance
- Browser close and short-session expiry: valid cookie + correct password returns to the same pending subject.
- Cookie deletion, invalid password, expired credential, replay, cross-application credential, and rate-limit exhaustion fail safely.
- Rotation invalidates old short and continuation credentials; activation/logout invalidate continuation.
- Multiple pending accounts can request proof for the same unverified destination; verified ownership is never displaced.
- 30-day cleanup removes pending account, role profile and onboarding credentials, while preserving active and verified accounts.
- All existing email/Telegram verification, active login, password recovery, consent history and UI behavior remain unchanged.


## Superseding user decision — 2026-12-26

The earlier continuation-cookie-only login and separate «Продолжить регистрацию» UI described above are superseded for Bootstrap #1:
- A pending user logs in through the ordinary «Войти» form using the same email/phone and password.
- The server issues only an onboarding-scoped session; no normal authenticated scope is granted before contact verification.
- No separate continuation button, form or screen is shown.
- Contact/password login for a pending account is explicitly allowed, but only to reach the restricted status/confirmation area. This supersedes the earlier sentence prohibiting contact-based password login before verification.
- The 7-day continuation cookie is not a prerequisite for pending login and must not be presented as a separate user flow. Existing cookie internals may be retained only if they do not interfere with ordinary login; no UI exposes them.
- For Bootstrap #1, the pending screen is limited to account/contact status and confirmation information. Profile editing, consent history, export, deletion and notification controls are not available in this scope.
- Email/Telegram delivery and actual proof/activation are deferred to the next release.
See [Issue #11](https://github.com/NikitinIU5-21/music/issues/11) and [first-release.md](first-release.md).
