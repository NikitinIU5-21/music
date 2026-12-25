# Целевой стек — 25.12.2026

Решение пользователя: REG.RU, PHP, MySQL, HTML/CSS/JavaScript, PWA; тот же стек, что MySportDiary. Render отменён. Принятый UI сохраняется. Node/PostgreSQL реализация не является целевой; после проверки зависимостей удалить её из рабочей ветки, сохранив историю Git. Не создавать параллельный backend или временные адаптеры.

Shared Platform: аудит PHP-модулей и MySQL persistence, реализация и тестирование недостающих контрактов в общей платформе, без дублирования в приложении и без нарушения существующих потребителей. Версии PHP/MySQL уточнить по хостингу. Отдельная база, конфигурация вне webroot, директория и резервирование MyVocalDiary. Preview/Apply, Apply только после согласования. MySportDiary не изменять.

Dell Debian — целевое файловое хранилище, Runner и вспомогательные задачи; REG.RU хранит метаданные и права доступа. Media Core, защищённый доступ, потоковое чтение, независимые резервные копии; отказ Dell не должен блокировать регистрацию и календарь. MVSEP — внешняя обработка. Медиа вне текущего релиза.

Текущая итерация: аудит, PHP/MySQL Auth Core, серверная регистрация и сессии, тесты, тестовое размещение, ручная приёмка. Только синтетические данные до выполнения security gates. CRM, календарь, биллинг и аудио отложены.


## Integration checkpoint — 2026-12-25

- PHP/MySQL smoke run [51771555632](https://github.com/NikitinIU5-21/music/actions/runs/51771555632) passed at f6ecbde17d8ee278cf2569666a73d716fbfecd21.
- Shared Platform dependency uses HTTPS, pinned to 4124d5d37b3b39847687e2621317ac374f4aa5db.
- Product migration database/mysql/001_registration_profile.sql stores requested roles and versioned explicit legal acceptance. RegistrationConsent validates server-configured document versions; RegistrationProfileStore now requires a caller-owned transaction (4a0ba3a).
- Shared Platform PR #154 adds trusted transactional product persistence; CI #928 pending verification. Do not update the dependency until merged and verified.
- Remaining: wire registration and consent UI, test full atomic rollback, configure approved legal texts and delivery, remove superseded Node/PostgreSQL implementation, deploy isolated REG.RU preview and manually accept. No production deployment or real personal data yet.
