# MyVocalDiary — мастер-план

Актуальность: 26.12.2026. Этот документ — источник текущего статуса; датированные записи профильных документов сохраняются как история.

## Архитектура
PHP 8.4 / MySQL на REG.RU, HTML/CSS/JS, PWA. Shared Platform через Composer, закреплённый коммит `b095cc0d3b7e87dd9ebd2bffb1f0f32724154cc2` (перед Bootstrap сверить актуальный утверждённый pin и lock-файл). Медиа на домашнем Dell/Debian — план, не введено в эксплуатацию. Render исключён. MySportDiary не изменяем.

## Bootstrap №1 — регистрация и вход

**Статус: согласованный объём; чистая Production-площадка подготовлена вручную пользователем 26.12.2026; новый Bootstrap ещё не собран, Preview/Apply и приёмка не выполнены.**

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
Current code alignment is in progress on `main` (see current GitHub commit/checks). Implemented in code, not yet deployed:
- Production page source moved to `public/registration.html`; `public/index.php` now serves this page only when all three private gates are enabled, and no longer renders the prototype file.
- Removed the separate «Продолжить регистрацию» UI; pending account returns through the ordinary login form and existing pending-login Auth Core path.
- Pending screen is limited to account/contact status and a contact-confirmation information screen; delivery controls are hidden while email/Telegram delivery is disabled.
- Initial role is restricted to `teacher` or `student` in UI, application service and new database enum.
- Bootstrap preflight no longer requires a pre-existing `index.html`; it requires an empty public directory and empty dedicated database.
- Bootstrap Apply/migration/publisher path no longer creates or requires an old-state backup. It installs a private runtime config overlay after publishing and verifying the approved legal documents; that overlay enables registration backend, live UI and legal documents together.
- Preview checks the four exact approved v1_0 legal-document SHA-256 values before mutation; Apply publishes them to Consent Registry and checks all four public HTTP routes.

Not yet verified: CI after the latest code changes is still running; no Bootstrap Preview or Apply has been run. The four approved legal text files are not currently present on REG.RU because the user intentionally removed the old private legal directory; only their previously verified SHA-256 values are known. They must be restored byte-for-byte before Preview can pass. Do not substitute GitHub draft templates.
