# MyVocalDiary pending registration integration

Shared Platform implementation contract: https://github.com/NikitinIU5-21/shared-platform/blob/feature/pending-contact-login/docs/pending-contact-password-login.md
Tracking: https://github.com/NikitinIU5-21/shared-platform/issues/163

MyVocalDiary requirements:
- Keep registration by email or phone and password.
- Email and Telegram delivery remain disabled until a later release.
- Preserve confirmation screens and pending/unverified status; never show sent or verified when delivery is disabled.
- A pending account may re-enter only through the dedicated onboarding login and receives onboarding scope, never normal authenticated scope.
- Do not use unverified contacts for account recovery or verified-contact login.
- The onboarding cabinet must be capability-allowlisted and deny export/deletion, notifications, recovery and privileged operations until proof.
- On later contact proof, use Shared Platform atomic activation; do not implement a local bypass.

Do not enable registration in production until Shared Platform code, migration, MyVocalDiary integration, legal documents, CI and staging acceptance are complete. Production configuration remains unchanged.
