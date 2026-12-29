# REG.RU: installed Apply

## Миграция 004 — кандидат 29.12.2026

Используется прежний [workflow Installed Apply](https://github.com/NikitinIU5-21/music/actions/workflows/reg-deploy-installed-apply.yml), ветка `main`, защищённое окружение `mvd-production`. Для обычного выпуска флажок `apply_migration_004` оставляем выключенным; все прежние проверки code-only сохранены. Для первого выпуска блока «Ученики» после отдельного согласования включаем только этот флажок.

Workflow сверяет установленную версию, 29 таблиц, существующий журнал и точный добавленный шаг `mvd/004_student_connections`, проверяет хеши пакета и старых миграций, получает прежнюю блокировку деплоя. Перед DDL создаётся полный логический снимок 29 таблиц InnoDB с использованием `mysqldump` (консистентный snapshot), проверяется состав таблиц, завершение дампа и SHA-256. Файлы остаются в приватном `backups/database-<target>-<random>/`; пароль передаётся только временным закрытым файлом конфигурации и удаляется. Дамп не передаётся в GitHub. Если клиент, доступ, дисковое место или проверка дампа не позволяют создать копию, выполнение прекращается до изменения БД.

Затем выполняется одна утверждённая SQL-миграция, изменяющая существующую таблицу, с записью `running/applied/failed` в журнал. Повторно проверяются 29 таблиц и нулевой pending, применяются прежняя публикация и проверка HTTPS, контроль SHA и конфигурации. Shared Platform, регистрационные флаги и прочие таблицы не изменяются.

**Отказ:** DDL MySQL не откатывается транзакцией. При сбое после миграции файл публикации может быть возвращён прежней версией; схема останется расширенной. Не запускать повторный Apply вслепую: отдельно сверить журнал, установленный SHA и резервную копию. Автоматический rollback всей БД запрещён (может затереть новые пользовательские данные). Дамп проверяется по содержимому и хешу; пробное восстановление production не выполняется.

## Предыдущая инструкция (28.12.2026)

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
