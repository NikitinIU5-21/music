# REG.RU deployment — MyVocalDiary

Актуальный статус: 26.12.2026. Старое установленное Production-состояние намеренно удалено пользователем. Этот документ заменяет исторические baseline/инструкции ниже.

## Clean Production baseline
По командам SSH, выполненным пользователем:
- Public `/var/www/u3753675/data/www/myvocaldiary.ru` пуст.
- Private `/var/www/u3753675/data/myvocaldiary-private` содержит только `app-config.php`.
- Выделенная БД `u3753675_myvocaldiary` существует, таблиц 0 (удалено 27 прежних таблиц).
- Старые резервные копии не создавать: пользователь явно отказался от сохранения старого состояния.
- `app-config.php` сохранить без раскрытия/перегенерации секретов.
- MySportDiary не затрагивать.

## Bootstrap #1 — approved product scope
См. [first-release.md](first-release.md) и [MASTER-PLAN](MASTER-PLAN.md). На успешном Apply должны сразу включиться backend registration, live registration UI и публикация документов. Email/Telegram delivery и фактическое подтверждение контактов остаются отключёнными до следующего релиза. Pending account входит обычной кнопкой «Войти» и получает только состояние аккаунта/подтверждения.

## Existing Bootstrap implementation — blockers to fix before Preview
Текущий код не соответствует clean baseline:
1. Preview требует `index.html`, хотя пользователь очистил public root.
2. Preview/Apply требуют bootstrap backup, против прямого решения пользователя не создавать резервные копии старого состояния.
3. Apply требует `registrationEnabled=false`, а после успешного Bootstrap должны быть включены `registrationEnabled=true`, `liveRegistrationUi=true`, `legalDocumentsPublished=true`.
4. Publisher сравнивает и переносит старый `index.html`, а live UI строится из prototype HTML.
5. UI содержит отдельную кнопку «Продолжить регистрацию» и роль «Педагог и ученик»; обе не соответствуют утверждённому scope.
6. Регистрация должна открываться только после того, как в Consent Registry опубликованы четыре утверждённых документа и все четыре публичных URL проверены.

## Dependency pin
Composer lock and migration manifest currently pin Shared Platform commit `b095cc0d3b7e87dd9ebd2bffb1f0f32724154cc2`. Before release verify this exact commit still matches composer.lock and `scripts/reg-migrations.json`; do not silently change the pin.

## Approved legal documents
Пользователь утвердил четыре документа редакции 1.0 26.12.2026, техническая версия `v1_0`. Старые production файлы удалены по его прямому указанию. Известны только SHA-256:
- terms: `f9ba0fd466de72645f1b5fba60ec860d7f77ec4110fcfc1177d8ba6151cae263`
- privacy: `b0df5d61926010db01e5611d59f4056282c8653c1f923652aded6f8c410be0a7`
- personal_data_consent: `dab293b265ea0a85bd2ecee85352462f0ddac23bc0f9a72729a06c92c583e28e`
- cookies: `919e10164d4bd97d1cb0376476b68ff79e89bd414caacc14592243df5fea1c49e`
Do not publish `docs/legal-drafts/*.txt`; they are explicitly unapproved templates. Restore exact approved bytes and verify hashes before enabling registration.

## Release sequence
1. Align bootstrap preview/apply/publisher/migration scripts with empty public root, empty database and no old-state backup.
2. Align UI with approved role and ordinary-login behavior; pending scope limited to status/confirmation.
3. Add deterministic installation of the four exact approved legal documents and registry records; keep activation fail-closed if hashes/URLs do not match.
4. Verify registration gates are activated within Apply only after legal registry/public route checks.
5. CI green, read-only Preview with baseline `BOOTSTRAP`, user explicitly approves Apply, then manual desktop/mobile acceptance.

Apply is never launched without a separate explicit user approval. Do not touch MySportDiary.
