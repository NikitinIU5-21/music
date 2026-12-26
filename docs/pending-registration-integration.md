# MyVocalDiary pending registration integration

Shared Platform implementation contract: https://github.com/NikitinIU5-21/shared-platform/pull/164
Tracking: https://github.com/NikitinIU5-21/shared-platform/issues/163

MyVocalDiary requirements:
- Keep registration by email or phone and password.
- Email and Telegram delivery remain disabled until a later release.
- Preserve confirmation screens and pending/unverified status; never show sent or verified when delivery is disabled.
- A pending account may re-enter only through the dedicated onboarding login and receives onboarding scope, never normal authenticated scope.
- Do not use unverified contacts for account recovery or verified-contact login.
- The onboarding cabinet must be capability-allowlisted and deny export/deletion, notifications, recovery and privileged operations until proof.
- On later contact proof, use Shared Platform atomic activation; do not implement a local bypass.

Do not enable registration in production until Shared Platform code, migration, MyVocalDiary integration, legal documents, CI and staging acceptance are complete. Installed code: `30d9aef85a9a9f6aaddf060f6275bc98ae057be1`; Apply #51869084479 succeeded. Registration remains disabled. See [MASTER-PLAN](MASTER-PLAN.md).

Update 2026-12-26: Shared Platform PR #164 is merged at `7ad69a47f80a7757040b93b2673864a6773f3d9a`; implementation in MyVocalDiary PR #12 is merged. The separate seven-day host-only resume cookie and original password are required; a pending account receives only onboarding scope. This is not a general pending-contact login from a new device. Delivery defaults off unless explicitly enabled; the draft generator does not publish or activate anything.


Update 2026-12-26 — pending contact password login:
- MyVocalDiary PR #26 merged. The registration contact is persisted encrypted in the account-creation transaction.
- The ordinary login form accepts verified contacts as before; if the contact belongs to a pending account, successful password verification creates only an onboarding session and opens the restricted cabinet.
- Shared Platform PR #167 makes pending-contact persistence transaction-aware; PR #168 promotes the matching pending contact on activation.
- The seven-day resume cookie remains a separate fallback. Email/Telegram delivery and production UI activation remain disabled pending a separate release and manual acceptance.
