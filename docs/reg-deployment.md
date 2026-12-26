# REG.RU delivery — MyVocalDiary

> Актуальный установленный релиз: `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`, Installed Apply #51928070511. Регистрация backend включена; публичный UI пока выключен (`liveRegistrationUi` отсутствует). См. [MASTER-PLAN](MASTER-PLAN.md).


MyVocalDiary has an existing installed release. Do not run BOOTSTRAP against it. Keep this app isolated from MySportDiary.

## Current rollout

- Installed baseline: `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`.
- Candidate: see the current head of PR #12; rerun installed Preview for that exact SHA before publication.
- The previous read-only installed Preview #51861297425 found 27 tables and zero pending migrations. It was for an earlier candidate and is not approval to deploy a newer SHA.
- Backend registration is enabled for pending/onboarding; public registration UI is not enabled until the UI fix is installed and `liveRegistrationUi=true` is set separately.
- The current registration release does not add database migrations. If a future Preview reports pending migrations, stop and review them separately.

## Release process

1. Review the current main candidate and confirm CI.
2. Run REG.RU Deploy Preview with `reviewed_sha` equal to the exact main SHA and `baseline=37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`.
3. Read-only preflight must accept the live backend registration flag and report all three flag states without changing them.
4. Confirm the installed baseline, six unchanged public entrypoint hashes, 27 tables, and zero pending migrations.
5. Publish the exact reviewed Preview artifact only after separate explicit approval. Do not use the bootstrap Apply workflow against this installed release.
6. After Installed Apply, enable `liveRegistrationUi=true` separately and manually accept the public UI and all four legal links.

## Registration rollout behavior

- New users can create a pending, unverified account and enter the restricted onboarding area.
- Email delivery and Telegram notifications are not configured in this release. Users remain unverified until the contact-confirmation delivery task is implemented.
- The 7-day continuation cookie allows the same pending user to resume after closing the browser, with the original password.
- Abandoned pending accounts have a 30-day cleanup command. It defaults to Preview; do not enable Cron or run destructive cleanup as part of this release.

## Backup and recovery

Do not implement a second backup system inside MyVocalDiary. Integrate the existing Shared Platform Backup/Recovery module in a later, separate task. Backup integration is not a prerequisite for the current registration code review or its zero-migration Preview.

## Server layout

- Home: `/var/www/u3753675/data`.
- Public: `~/www/myvocaldiary.ru`.
- Private: `~/myvocaldiary-private` (0700); `app-config.php` (0600).
- Installed release: `~/myvocaldiary-private/releases/<sha>`.
- Preview checkout: `~/myvocaldiary-private/preview`.
- PHP CLI: `/opt/php/8.4/bin/php`; observed PHP 8.4.29.
- Database: `u3753675_myvocaldiary`.

Never publish private configuration, application secrets, or database credentials. Do not touch MySportDiary paths.
