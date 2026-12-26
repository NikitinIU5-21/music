# REG.RU delivery — MyVocalDiary

> Актуальный установленный релиз: `30d9aef85a9a9f6aaddf060f6275bc98ae057be1`, Apply #51869084479. Для установленного приложения использовать только installed code-only workflow; регистрация выключена. См. [MASTER-PLAN](MASTER-PLAN.md).


MyVocalDiary has an existing installed release. Do not run BOOTSTRAP against it. Keep this app isolated from MySportDiary.

## Current rollout

- Installed baseline: `655421611d8a1bb2af6fdc6b6da48ae9ff976c77`.
- Candidate: see the current head of PR #12; rerun installed Preview for that exact SHA before publication.
- The previous read-only installed Preview #51861297425 found 27 tables and zero pending migrations. It was for an earlier candidate and is not approval to deploy a newer SHA.
- Registration remains disabled in production until the registration release passes manual acceptance and is explicitly approved.
- The current registration release does not add database migrations. If a future Preview reports pending migrations, stop and review them separately.

## Release process

1. Review PR #12 and confirm CI on its current head.
2. Run REG.RU Deploy Preview from the feature branch with:
   - `reviewed_sha`: exact current PR head SHA;
   - `baseline`: `655421611d8a1bb2af6fdc6b6da48ae9ff976c77`.
3. Confirm Preview reports the same installed baseline, six unchanged public entrypoint hashes, 27 tables, and zero pending migrations.
4. Manually accept the registration flow and legal documents.
5. Publish the exact reviewed Preview artifact only after separate explicit approval. Do not use the bootstrap Apply workflow against this installed release.
6. Keep registration flags disabled until publication is verified. Then enable registration separately, after the manual checks.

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
