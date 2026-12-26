# REG.RU delivery — MyVocalDiary

> Актуальный установленный релиз: `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`, Installed Apply #51928070511. Регистрация backend включена; публичный UI пока выключен (`liveRegistrationUi` отсутствует). См. [MASTER-PLAN](MASTER-PLAN.md).


MyVocalDiary has an existing installed release. Do not run BOOTSTRAP against it. Keep this app isolated from MySportDiary.

## Current rollout

- Installed baseline: `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`.
- Candidate: the reviewed current `main` HEAD after the installed-preview fix is merged; do not reuse an earlier SHA or Preview artifact.
- The previous read-only installed Preview #51861297425 found 27 tables and zero pending migrations. It was for an earlier candidate and is not approval to deploy a newer SHA.
- Backend registration is enabled for pending/onboarding; public registration UI is not enabled until the UI fix is installed and `liveRegistrationUi=true` is set separately.
- The current registration release does not add database migrations. If a future Preview reports pending migrations, stop and review them separately.

## Release process

1. Review the current main candidate and confirm CI.
2. Run REG.RU Deploy Preview with `reviewed_sha` equal to the exact main SHA and `baseline=37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`.
3. Both preflight and installed inventory accept either boolean backend registration state; preflight reports the three flags without changing them. The current expected states are registration YES, live UI NO, legal publication YES (approved `v1_0` documents).
4. Confirm the installed baseline, six unchanged public entrypoint hashes, 27 tables, and zero pending migrations.
5. Preview success is not Apply authorization. Installed Apply currently still requires `registrationEnabled=false` and a disabled-registration HTTP smoke; a separately reviewed compatibility fix or approved maintenance procedure is required before publication with the active backend. Do not use bootstrap Apply or toggle flags merely to obtain Preview.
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

## Preview incident 26.12.2026

[Run #51935638114](https://github.com/NikitinIU5-21/music/actions/runs/51935638114) passed preflight (PHP 8.4.29, DB OK, 27 tables, flags YES/NO/YES), then failed before installed inventory because `reg-installed-run.php` still required registration disabled. No artifact was uploaded. The installed-preview fix checks the boolean flag type, database identity, exact installed marker and six public hashes, migration journal and table count without writing to production. Legal publication YES is expected: operator-approved `v1_0` documents were previously checked with HTTP OK and SHA-256 OK. See [Issue #19](https://github.com/NikitinIU5-21/music/issues/19). No Apply is authorized by this fix.
