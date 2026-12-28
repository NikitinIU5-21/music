# MyVocalDiary — мастер-план

Актуальность: 28.12.2026. Production: релиз `5b1c3c00eb5ece7254a881c9a0f65d3e35cacf3e` (PR #35, первый календарь), ручная приёмка подтверждена. Предыдущие записи ниже исторические; не повторять Bootstrap или очистку БД.

## Архитектура
PHP 8.4 / MySQL на REG.RU, HTML/CSS/JS, PWA. Shared Platform через Composer; закреплённый коммит `b095cc0d3b7e87dd9ebd2bffb1f0f32724154cc2` проверен и совпадает с `composer.lock` и `scripts/reg-migrations.json`. Медиа на домашнем Dell/Debian — план, не введено в эксплуатацию. Render исключён. MySportDiary не изменяем.

## Bootstrap №1 — регистрация и вход

**Статус: объём согласован, Bootstrap-код подготовлен в main, все три CI workflow зелёные (26.12.2026). Production очищен вручную пользователем. Preview пока заблокирован отсутствием четырёх утверждённых файлов документов; Apply и ручная приёмка не выполнялись.**

### Обязательная функциональность релиза
- Публичная главная страница с реальным интерфейсом регистрации и входа (не макет/прототип).
- Регистрация по email ИЛИ телефону; для создания аккаунта достаточно одного контакта.
- Выбор ровно одной стартовой роли при регистрации: «Педагог» или «Ученик».
- Email и телефон могут быть добавлены к одному аккаунту; второй контакт можно добавить позднее.
- Пароль и обычная форма «Войти». Предварительный аккаунт после выхода повторно входит через ту же обычную кнопку «Войти», используя исходный контакт и пароль. Отдельной кнопки «Продолжить регистрацию» не добавлять.
- До подтверждения контакта аккаунт остаётся предварительным и получает только экран просмотра состояния аккаунта и состояние/раздел подтверждения контактов. Остальные функции и обычные полномочия недоступны.
- В этом релизе отправка кодов и фактическое подтверждение email/телефона отключены. Нельзя показывать, что код отправлен или контакт подтверждён. Реальная доставка email и Telegram Bot API, проверка кодов и активация переносятся в следующий релиз.
- Публично доступны четыре утверждённых юридических документа: terms, privacy, personal_data_consent, cookies. Ссылки должны открываться и отдавать опубликованные версии; согласия фиксируются с версиями и временем.
- При успешном завершении Bootstrap публичный интерфейс регистрации, доступность документов и возможность регистрации должны быть включены сразу, без дополнительного ручного переключения флагов после релиза. До этого момента они остаются закрытыми.
- Регистрация и вход используют Shared Platform Auth Core; не создавать параллельную систему авторизации.
- Безопасность: Argon2id, CSRF/origin policy, безопасные сессии, лимиты попыток, generic ошибки, шифрование контактов, аудит, tenant/application scoping.

### Явно вне Bootstrap №1
- Реальная отправка email-кодов и Telegram-кодов/запросов контакта.
- Фактическое подтверждение контактов и перевод предварительного аккаунта в полностью активный.
- Восстановление пароля через неподтверждённый контакт (не реализовывать обход подтверждения).
- Календарь, связи педагог–ученик, домашние задания, абонементы, платежи, CRM, аудио/MVSEP, медиа-хранилище Dell, Google/Apple OAuth.
- Не добавлять дополнительные кнопки, экраны, роли или функции без отдельного согласования.

### Приёмка и критерий включения
- Чистый Bootstrap проходит CI и read-only Preview на пустой БД.
- Миграции применяются с нуля; итоговая схема и manifest проверены.
- Все четыре юридических URL доступны и содержимое соответствует утверждённым версиям.
- Публичная главная показывает рабочие формы, а не макет.
- Регистрация по email и по телефону создаёт предварительные аккаунты с выбранной ролью.
- Неподтверждённый аккаунт после выхода повторно входит через обычную кнопку «Войти» и получает только ограниченный экран состояния/подтверждения.
- Не отправляются фиктивные коды; UI честно сообщает, что подтверждение будет доступно в следующем обновлении.
- После успешного Apply релиз сразу активен: `registrationEnabled=true`, `liveRegistrationUi=true`, `legalDocumentsPublished=true`; значения проверяются в рамках Apply/health checks, отдельный последующий ручной шаг не требуется.
- Email/Telegram delivery и фактическая активация остаются выключенными.
- Production Apply выполняется только после успешного Preview и отдельного явного подтверждения пользователя. После Apply проводится ручная проверка в браузере.

## Текущее состояние Production после очистки 26.12.2026
По результатам команд, выполненных пользователем по SSH:
- `www/myvocaldiary.ru` очищен; публичный каталог пуст.
- `myvocaldiary-private` очищен от прежних файлов; сохранён только `app-config.php`.
- База `u3753675_myvocaldiary` оставлена, все 27 прежних таблиц удалены; `SHOW TABLES` показал 0 таблиц.
- Резервные копии старого состояния не создавались по прямому решению пользователя.
- Это подтверждает очистку старого состояния, но не означает, что новый Bootstrap установлен. Не затрагивать MySportDiary.

## Исторические результаты предыдущей реализации
Предыдущая реализация pending-contact login, onboarding scope, семидневного resume-cookie и юридических документов описана в датированных разделах профильных документов и коммитах истории. Старые production SHA, результаты Preview/Apply и состояние старых файлов не считать актуальным baseline после полной очистки. Для нового Bootstrap определить новый baseline от текущего main и пустой базы.

## Следующие этапы
1. Сверить текущий main, Shared Platform pin, Composer lock и все миграции; обновить Bootstrap под согласованный scope и требование включения регистрации/документов сразу при успешном релизе.
2. Обновить тесты: две формы регистрации, выбор роли, оба варианта входа, обычная кнопка повторного входа pending account, ограниченный доступ, отсутствие ложной доставки, доступность четырёх документов и включённые UI/backend/legal gates после Apply.
3. Пройти CI и чистый REG.RU Preview.
4. После явного подтверждения выполнить Apply и проверить включённые флаги, URL документов и браузерные сценарии.
5. Следующий релиз: реальная доставка/подтверждение email и телефона через Telegram Bot API, проверка кодов и безопасная активация аккаунта.

## Правила ведения
После каждого релиза обновлять этот реестр, профильные документы и связанные Issue/PR. Различать разработано, протестировано, установлено, активировано и принято пользователем. Не утверждать, что релиз завершён, пока нет CI, Preview, Apply и ручной приёмки. Не выполнять не согласованные изменения.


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



## Ближайший продуктовый релиз — «Ученики» (прототип v12, 27.12.2026)

Эталон: пользовательский HTML `myvocaldiary_teacher_schedule_prototype_v12(1).html`.
Приоритет: рабочий интерфейс дневника; Shared Platform и Composer pin не изменяются.
Первый вертикальный блок: создание карточки без аккаунта, сохранение в MySQL, список,
поиск, три счётчика как в прототипе, фильтр, просмотр, отключение и восстановление.
Вход через существующий кабинет подтверждённого педагога; чужие карточки и
предварительные аккаунты недоступны. Календарь, заявки, типовая неделя, исключения и
связывание аккаунтов остаются следующими функциональными блоками; их данные не имитируются.

Статус: PR #30 объединён, CI пройден, production установлен вручную через авторизованный Shell-клиент REG.RU по явному согласованию владельца. Релиз `c8163abae530d6541345a4326f50eccb8842506e`, предыдущий `20871cf1822c69efc08c186b422be7229aca5105`. Проверены исходный SHA, неизменность Composer pin, 27 исходных таблиц и 7 публичных файлов. Создана локальная приватная резервная копия БД (49 939 байт, 27 таблиц, SHA-256 `bb7bfaa652c93b2a7440d05576469c23503d1e276cf95967b6e1a04f0ab6dbdf`) и файлов. Под существующими deployment locks применена одна миграция `mvd/002_teacher_students`, журнал проверен: 28 таблиц, pending=0. Публикация через существующий `publishInstalled`, HTTP-smoke и сверка marker/hash успешны. Конфигурация, Shared Platform и MySportDiary не изменялись. Не использовался Bootstrap или code-only workflow Apply. PR #29 остаётся техдолгом.

Ручная приёмка педагогом ожидается: на момент проверки в БД были два профиля ученика и ни одного профиля педагога. Гостевой переход на `/?view=students` возвращает к форме входа. Для приёмки необходим подтверждённый аккаунт педагога; ограничения onboarding не обходить. Сценарии: [Ученики](teacher-students.md). Следующий продуктовый блок — календарь после приёмки.

## Календарь — 28.12.2026
Релиз 1 установлен после согласования (29 таблиц, 0 ожидающих миграций) и принят владельцем по пяти сценариям. Следующий кандидат: карточка занятия, изменение даты, времени и длительности, перенос мышью, отмена. Без новой миграции, без изменения Shared Platform; публикация после отдельного согласования. Месяц календаря, серии и отметка проведения не описаны интерфейсом v12, остаются на отдельное согласование. См. [календарь](teacher-calendar.md).
