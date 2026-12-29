# REG.RU deployment — MyVocalDiary

## Актуальный порядок — 29.12.2026

Для релиза «Ученики» предусмотрен явный флажок `apply_migration_004` в существующем Installed Apply. При включении — только миграция 004 после проверенной копии БД и под существующей блокировкой; при выключении — прежний кодовый режим. См. [порядок и ограничения](reg-installed-apply.md#миграция-004--кандидат-29122026).

Для **кодовых релизов без новых миграций** используется [REG.RU Deploy Apply (one click, code only)](https://github.com/NikitinIU5-21/music/actions/workflows/reg-deploy-installed-apply.yml): открыть Actions, выбрать `main`, нажать **Run workflow**. Поля SHA, ID Preview и контрольных сумм заполнять не нужно.

Workflow сам читает установленную версию с REG.RU, проверяет SSH, PHP и MySQL, сравнивает журнал миграций, собирает и проверяет пакет, сохраняет rollback-копию публичных файлов, публикует код и сверяет установленный SHA. Если версия уже установлена — завершает работу без публикации. При новых миграциях без явного согласования 004 или несоответствии 29 таблиц — останавливается, не меняя базу данных. Доступ `mvd-production` и блокировки остаются обязательными.

Отдельный [REG.RU Deploy Preview](https://github.com/NikitinIU5-21/music/actions/workflows/reg-deploy-preview.yml) остаётся инструментом диагностики. В запуске [#52280010331](https://github.com/NikitinIU5-21/music/actions/runs/52280010331) SSH прошёл, но проверка не нашла `MyVocalDiary\\Database`, так как в изолированное окружение был скопирован лишь `vendor/`. Теперь оно получает также `src/php/`; установленная система правильно требует `backup_required=true`.

Остальная информация ниже описывает исторический Bootstrap и прежний ручной процесс и не является текущей инструкцией.

---

Актуальный статус: 26.12.2026. Production очищен пользователем; Bootstrap ещё не установлен.

## Clean Production baseline
- Public `/var/www/u3753675/data/www/myvocaldiary.ru` пуст.
- Private `/var/www/u3753675/data/myvocaldiary-private` содержит сохранённый `app-config.php`.
- БД `u3753675_myvocaldiary` существует и пуста (удалено 27 прежних таблиц).
- Старые резервные копии не создавать.
- MySportDiary не затрагивать.

## Юридические документы — единый источник
Четыре готовых документа с реквизитами оператора хранятся непосредственно в `docs/legal-published/`. Bootstrap проверяет их точные SHA-256, копирует в `myvocaldiary-private/legal/{type}/v1_0.txt`, публикует в Consent Registry и проверяет все четыре публичных URL. Никаких генераторов, шаблонов, JSON с реквизитами или ручного переноса файлов на сервер нет.

При изменении документа редактируется готовый файл в репозитории, меняется версия, пересчитываются SHA-256 и обновляются константы `scripts/reg-bootstrap-legal.php`. CI блокирует публикацию при несовпадении содержимого и хешей.

## Bootstrap #1
- Регистрация по email или телефону, достаточно одного контакта.
- Роль: педагог или ученик.
- Повторный вход неподтверждённого аккаунта — обычной кнопкой «Войти».
- Pending account видит только статус аккаунта и подтверждения.
- Email/Telegram доставка кодов отключена.
- После успешного Apply включаются backend registration, live UI и публикация документов.

## Релизная последовательность
1. CI всех workflow зелёный.
2. Read-only Bootstrap Preview на пустой БД и пустом public root.
3. Проверка миграций, четырёх юридических документов, release digest и целевых файлов.
4. Отдельное подтверждение пользователя на Apply.
5. Apply один раз по проверенному SHA.
6. Проверка трёх runtime-флагов, четырёх публичных URL и сценариев регистрации/повторного входа.

Apply не запускается без отдельного подтверждения пользователя. Не затрагивать MySportDiary.


## Isolated Preview runtime preparation

The Preview workflow prepares only `myvocaldiary-private/preview/` before the read-only inventory:
- packages the exact Composer `vendor/` tree built from the reviewed checkout;
- uploads it to a temporary path and installs it under the private Preview directory;
- verifies the private root and rejects symlinks for Preview paths;
- does not modify `app-config.php`, runtime flags, public web root, database, installed marker, releases or backups;
- removes the temporary upload after extraction.

This preparation is infrastructure-only. It does not install the application or apply migrations. The subsequent remote inventory remains read-only and must confirm the empty Bootstrap baseline.


## Preview archive validation fix — 26.12.2026

The previous Preview run failed with exit code 141 because `tar -tzf ... | grep -q ...` caused SIGPIPE under `set -o pipefail`. The archive check now writes the complete `tar -tzf` listing to a temporary file and uses `grep -Fqx` against that file. A remote EXIT trap removes both the uploaded archive and listing. The extraction and isolated Preview target remain unchanged.


## Preview SSH variable-scope correction — 26.12.2026

Preview run `51966010155` reached the remote preparation step and failed because the uploaded archive path variable was defined only in the GitHub runner shell, but referenced inside the remote SSH shell under `set -u`. The SSH command now initializes the same SHA-scoped `/tmp/mvd-preview-vendor-$GITHUB_SHA.tar.gz` path in the remote shell before validating and extracting it. No production config, public files, database or runtime flags are touched by this change.


## Safe diagnostics for read-only preflight — 26.12.2026

The read-only `scripts/reg-preflight.php` now tracks a fixed stage identifier and prints only `PREFLIGHT_FAILED stage=<identifier>` on failure. It does not expose exception messages, stack traces, config values, database credentials, or personal data. Stages distinguish filesystem roots, PHP runtime/extensions, config permissions/loading, Composer autoload, feature flag types, database connection/identity, and database inventory. Successful output remains unchanged. This is diagnostic-only; the preflight remains read-only.


## Safe preflight exception diagnostics — 27.12.2026

The read-only `scripts/reg-preflight.php` failure line now includes the exception class. For `PDOException` during `database_connection`, it additionally includes SQLSTATE only when it matches the five-character SQLSTATE format. Exception messages, stack traces, DSNs, usernames, passwords and configuration values remain suppressed. This makes database connection failures diagnosable without exposing credentials or personal data. The check remains read-only; it does not change configuration, database contents, runtime flags or deployment state.
