# REG.RU: installed code-only Apply

## Текущая инструкция (28.12.2026)

Запуск через [одну кнопку GitHub Actions](https://github.com/NikitinIU5-21/music/actions/workflows/reg-deploy-installed-apply.yml) на ветке `main`, без ручных SHA/digest/Preview ID. Существующий SSH и защищённое окружение `mvd-production` сохранены. Перед публикацией проверяются установленный маркер, 29 таблиц, завершённый журнал миграций, публичные файлы и целостность пакета. Rollback-копия публичных файлов создаётся существующим механизмом на REG.RU. Новые миграции эта команда не применяет: она аварийно останавливается без изменений при несоответствии схемы.

Ниже — исторические сведения о старом варианте Apply для Bootstrap с 27 таблицами; они не описывают текущий процесс.

---

## Current failure and correction

Apply run [#51938502730](https://github.com/NikitinIU5-21/music/actions/runs/51938502730) reached remote phase `CONFIGURATION` and stopped before database connection, deployment lock, staging, or publication. No code was applied by that run.

The root cause is a compatibility defect in `validateInstalledApplyConfig()`: it required `liveRegistrationUi` to exist as a boolean. The installed configuration predates this optional UI gate. The production renderer already treats a missing key as `false` (`$config['liveRegistrationUi'] ?? false`), so rejecting it during a code-only deployment is inconsistent. The corrected validator requires boolean `registrationEnabled` and `legalDocumentsPublished`; if `liveRegistrationUi` exists it must be boolean, and if absent it remains safely false.

The exact `app-config.php` SHA-256 is still captured and checked throughout publication. Apply never edits the config or any flag. This patch does not turn on the live UI.

## Reviewed state

Latest read-only Preview: [#51937566279](https://github.com/NikitinIU5-21/music/actions/runs/51937566279), candidate `f7d518e3653c174ed6d6038eef9679c77214de9e`, installed baseline `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`. It reported 27 tables, zero pending migrations, backend registration enabled, live UI disabled, and four legal documents published. Apply must use a fresh Preview after this correction is merged; do not reuse the previous artifact.

## Safety boundary

Installed code-only Apply must authenticate the same-repository Preview, exact candidate and installed baseline, artifact ID and SHA-256 digest; validate the manifest, strict archive allowlist and every file hash; recheck the installed marker, six public hashes, database identity, 27 tables and fully applied migration journal; retain existing locks, backups, rollback, HTTPS checks and exact config hash guard. No database schema/data changes, config writes, flag changes, legal-document republishing, email/Telegram activation, account-deletion activation, or MySportDiary changes are in scope.

The production registration API is already enabled. The live UI remains disabled unless the separate `liveRegistrationUi` config flag is explicitly enabled after code installation and public-page verification. Do not silently enable it as part of Apply.

## Regression tests

The Installed Apply fixture accepts configurations with the optional UI key absent, present false, or present true; it rejects a non-boolean value when present, malformed required flags, and a wrong application ID. Existing publication, rollback, drift, and configuration-hash guards remain unchanged.
