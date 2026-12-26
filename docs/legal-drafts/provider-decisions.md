# Provider and operator decisions — MyVocalDiary

## Operator
The user explicitly confirmed on 26 December 2026 that MyVocalDiary uses the same operator and public-disclosure details as the approved MySportDiary legal documents:
- Никитин Кирилл Игоревич;
- physical person applying НПД, without individual-entrepreneur status;
- use the same approved postal/correspondence address and contact email;
- omit INN and personal telephone from public documents.

The generator obtains exact operator details from `~/www/mysportdairy.ru/legal/terms.html` on REG.RU. Do not put private operator details into the public repository.

## First-release infrastructure
- REG.RU hosts the MyVocalDiary application and database. Provider-stated Russian data-centre location must be checked against the current contract and actual service configuration before publication.
- Dell home-server media storage is part of the planned architecture but must not be described as an active processor until enabled and its physical location/access controls are confirmed.
- Email and Telegram verification-code delivery are disabled in Bootstrap #1.
- Google/Apple authentication, Telegram Bot API, MVSEP API and external audio processing are not active in Bootstrap #1.
- No user data should be sent to a planned integration merely because it is named in a policy.

## Privacy and retention decisions
- Account data remains while the account is in use, subject to deletion requests and statutory retention duties.
- Pending/unconfirmed accounts have a 30-calendar-day retention target; cleanup is currently manual and the automatic schedule is not active.
- Pending session lifetime is up to one hour; ordinary session lifetime is up to 24 hours. Session expiration does not itself delete an account.
- Security-log retention must be matched to the deployed configuration before publication; do not claim a precise period that has not been configured and verified.
- Cross-border transfer to foreign processors is not part of Bootstrap #1. Before enabling any foreign recipient, determine recipient, country, data categories, purpose and legal basis and complete the applicable Russian-law procedure.

## Advertising
Ordinary in-app advertising/informational placements may be displayed. This does not constitute consent to direct advertising by email, SMS or messengers, or optional personalized advertising profiling. Direct marketing messages are not part of Bootstrap #1.

## Publication
These decisions support preparation of new drafts; they do not prove legal compliance or infrastructure facts. Final texts must be reviewed against actual deployed configuration and current law. No document is published and no registration flag is changed by the draft generator.


## Production-side checks reported on 26.12.2026
- The user's REG.RU shell check found no crontab entry for `reg-pending-cleanup.php` (0 matches). Therefore the 30-day pending-account cleanup is not scheduled; the policy must describe this as a manual/unscheduled operation until a separately approved maintenance schedule is installed and tested.
- PHP CLI reported `session.cookie_secure=0`, `session.cookie_httponly=0`, empty `session.cookie_samesite`, `session.cookie_lifetime=0`, and `session.gc_maxlifetime=1440`. These CLI defaults do not prove the web application's effective cookie settings.
- Reviewed application source `public/register.php` explicitly calls `session_set_cookie_params` for `__Host-mvd` with `Secure`, `HttpOnly`, `SameSite=Strict`, `Path=/`, no Domain and lifetime 0. It also contains a separate `__Host-mvd-resume` cookie setter with the same security attributes and a maximum seven-day expiry.
- The effective deployed web behavior still requires HTTP response verification after Bootstrap is installed. Do not claim runtime verification based only on source inspection or PHP CLI output.
- Session token TTLs in Shared Platform are separate from PHP cookie lifetime: pending/onboarding up to 1 hour; authenticated session default up to 24 hours. PHP garbage-collection lifetime (CLI default 1440 seconds) is not a guaranteed account or session retention period.
