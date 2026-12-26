# Bootstrap №1 — регистрация и вход

Статус: scope согласован пользователем 26.12.2026. Production очищен вручную; новый Bootstrap не собран и не установлен. Этот документ описывает актуальные требования Bootstrap №1. Исторические контрольные точки ниже не являются подтверждением текущего состояния.

## Цель
Развернуть на REG.RU с чистой БД полноценный публичный старт MyVocalDiary: реальный интерфейс регистрации и входа, доступные юридические документы, создание предварительных аккаунтов и повторный вход через обычную форму авторизации. При успешном завершении релиза публичная регистрация и документы должны быть включены сразу — без отдельного последующего ручного переключения.

## Входит в Bootstrap №1
- Публичная главная с реальным live UI, не прототипом.
- Регистрация по email или телефону; достаточно одного контакта.
- Пользователь выбирает одну роль: «Педагог» или «Ученик».
- Один аккаунт может иметь email и телефон; второй контакт можно добавить позднее.
- Пароль и обычная форма «Войти».
- Предварительный неподтверждённый аккаунт может выйти и затем войти через обычную кнопку «Войти» с тем же контактом и паролем. Отдельную кнопку «Продолжить регистрацию» не создавать.
- После входа pending account получает только просмотр состояния аккаунта и состояние/раздел подтверждения контактов. Никакие остальные функции или полномочия недоступны.
- Четыре утверждённых документа доступны публично: terms, privacy, personal_data_consent, cookies. До отправки формы пользователь может открыть документы; применимые согласия и версии фиксируются.
- При отключённой доставке интерфейс честно показывает, что отправка и подтверждение контакта пока недоступны. Не имитировать отправку кода, не показывать «код отправлен» и «контакт подтверждён».
- Backend registration, live UI и legal publication включаются в рамках успешного Apply/релиза одновременно. После релиза ожидаются `registrationEnabled=true`, `liveRegistrationUi=true`, `legalDocumentsPublished=true`.

## Не входит
- Реальная отправка кодов на email.
- Telegram Bot API и реальная отправка/проверка телефонных кодов.
- Фактическое подтверждение контактов и полноценная активация аккаунта.
- Восстановление доступа по неподтверждённому контакту; не обходить проверку владения.
- Календарь, ученики/связи, домашние задания, абонементы, платежи, CRM, MVSEP, хранение медиа на Dell, Google/Apple OAuth.
- Любые дополнительные кнопки, роли, экраны и функциональность без отдельного согласования.

## Приёмочные сценарии
1. Гость открывает главную и видит реальную форму регистрации/входа.
2. Гость открывает каждый из четырёх юридических документов; все URL отвечают успешно и отдают правильную утверждённую версию.
3. Регистрация по email создаёт pending account с выбранной ролью.
4. Регистрация по телефону создаёт pending account с выбранной ролью.
5. Ошибочные данные/пароль обрабатываются безопасно; лимиты и CSRF работают.
6. Pending account выходит и снова входит через стандартную кнопку «Войти» с исходным контактом и паролем.
7. Pending login получает только экран состояния аккаунта и подтверждения; API не выдаёт обычную authenticated scope.
8. Email/Telegram код не отправляется и интерфейс не утверждает обратное.
9. После успешного релиза UI, backend-регистрация и публикация документов включены сразу; это проверяется автоматическими health checks и браузером.
10. Проверить на desktop и mobile.

## Чистое Production-состояние перед Bootstrap
Пользователь подтвердил 26.12.2026:
- публичный каталог очищен;
- приватный каталог содержит только `app-config.php`;
- выделенная БД `u3753675_myvocaldiary` пуста (удалено 27 таблиц);
- старые резервные копии не создавались и не требуются;
- MySportDiary не затрагивать.
Это подготовка площадки, а не установленный релиз.

## Релизный процесс
Сверить актуальный main и закреплённый Shared Platform commit; собрать детерминированный Composer lock; прогнать CI; выполнить read-only Preview на пустой БД; проверить миграции, документы и UI; запросить отдельное подтверждение Apply; после Apply проверить флаги, URL и полный сценарий в браузере. Apply не выполнять без отдельного подтверждения.

## Исторические контрольные точки
Ниже — журнал прежней реализации. После полной очистки Production результаты старых установок и SHA являются историческими и не задают новый baseline.



## Новая редакция юридических документов — 26.12.2026
Пользователь подтвердил использование тех же публичных реквизитов оператора, что и в утверждённых документах MySportDiary, и согласовал четыре проекта документов MyVocalDiary:
- Пользовательское соглашение;
- Политика обработки персональных данных;
- отдельное Согласие на обработку персональных данных;
- Политика Cookie.

Оператор: Никитин Кирилл Игоревич, физическое лицо на НПД без статуса ИП. Точный утверждённый адрес и email генератор получает непосредственно на REG.RU из `~/www/mysportdairy.ru/legal/terms.html`. ИНН и личный телефон в публичные документы не включаются. Не копировать эти реквизиты в публичный репозиторий.

Новые тексты подготовлены в `docs/legal-drafts/`; все четыре файла остаются помеченными «НЕ ДЛЯ ПУБЛИКАЦИИ». CI Legal Draft Checks прошёл: [#51958689493](https://github.com/NikitinIU5-21/music/actions/runs/51958689493).

До публикации необходимо:
- сгенерировать приватные тексты на REG.RU из утверждённых операторских реквизитов;
- проверить фактические условия REG.RU и местонахождение обработки;
- подтвердить, что Dell-хранилище не используется в первом релизе;
- проверить фактические сроки хранения, очистку pending-аккаунтов и cookie/session конфигурацию;
- присвоить новой редакции версию и вычислить новые SHA-256;
- заменить старые digest-константы Bootstrap на новые точные хеши.

Старые v1_0 SHA-256 не относятся к новым текстам и не должны использоваться. Новые документы пока не опубликованы; флаги регистрации не менялись.
## Bootstrap implementation progress — 26.12.2026
Current code baseline: `6fdb74d62f60bc7b96d70802c71d7d10c06d063f`. Shared Platform is pinned consistently in `composer.lock` and `scripts/reg-migrations.json` to `b095cc0d3b7e87dd9ebd2bffb1f0f32724154cc2`.

Implemented in code, not deployed:
- Production page source moved to `public/registration.html`; `public/index.php` serves it only when all three private gates are enabled, and no longer renders the prototype file.
- Removed the separate «Продолжить регистрацию» UI; pending account returns through ordinary login and the existing pending-login Auth Core path.
- Pending screen is limited to account/contact status and confirmation information; delivery controls are hidden while email/Telegram delivery is disabled.
- Initial role is restricted to `teacher` or `student` in UI, application service and new database enum.
- Bootstrap preflight requires empty public directory and empty dedicated database; no pre-existing `index.html` is required.
- Bootstrap Apply/migration/publisher no longer creates or requires an old-state backup. It installs a private runtime config overlay after publishing and verifying the approved legal documents; that overlay enables registration backend, live UI and legal documents together.
- Preview checks the four exact approved v1_0 legal-document SHA-256 values before mutation; Apply publishes them to Consent Registry and checks all four public HTTP routes.
- Added clean Bootstrap tests; updated installed inventory tests for `public/registration.html`.

CI for the current code baseline is green:
- PHP MySQL smoke: [51955155853](https://github.com/NikitinIU5-21/music/actions/runs/51955155853)
- REG migration integration: [51955155857](https://github.com/NikitinIU5-21/music/actions/runs/51955155857)
- REG deployment checks: [51955155939](https://github.com/NikitinIU5-21/music/actions/runs/51955155939)

Not yet completed: clean REG.RU Preview, Apply and manual browser acceptance. The four approved legal text files are not currently present on REG.RU because the user intentionally removed the old private legal directory; only their previously verified SHA-256 values remain. They must be restored byte-for-byte before Preview can pass. Do not substitute GitHub draft templates.
