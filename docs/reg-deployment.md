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

## Bootstrap implementation state
Items 1–5 from the earlier blocker list have been addressed in current main:
- Preview accepts the empty public root and empty dedicated database; no old `index.html` is required.
- Bootstrap Apply does not create or require old-state backups.
- Apply creates a private runtime config overlay with all three release gates enabled only after legal-document publication.
- Production homepage is `public/registration.html`, not the prototype directory.
- Separate «Продолжить регистрацию» UI and the combined role were removed; ordinary pending login and the two approved roles are used.
- Remaining gate: exact approved legal files must be restored and their four public URLs verified before Apply can succeed.

The code baseline and green CI runs are recorded below. No Preview or Apply has yet been run against REG.RU.

## Dependency pin
Composer lock and migration manifest currently pin Shared Platform commit `b095cc0d3b7e87dd9ebd2bffb1f0f32724154cc2`. Before release verify this exact commit still matches composer.lock and `scripts/reg-migrations.json`; do not silently change the pin.

## New approved legal drafts
On 26.12.2026 the user approved reusing the operator details from MySportDiary and agreed to the four new MyVocalDiary draft documents in `docs/legal-drafts/`. Operator identity: Никитин Кирилл Игоревич, individual applying НПД without IP status. The exact previously approved address and contact email are read privately from `~/www/mysportdairy.ru/legal/terms.html` on REG.RU; INN and personal telephone remain excluded from public documents.

The new source texts are still marked `НЕ ДЛЯ ПУБЛИКАЦИИ`. Legal Draft CI passed [#51958689493](https://github.com/NikitinIU5-21/music/actions/runs/51958689493). Before publication: generate private copies on REG.RU, verify actual processor/location and Dell storage state, verify pending-account cleanup and cookie/session configuration, finalize the text/version, calculate new SHA-256 values and update `scripts/reg-bootstrap-legal.php`. The previous v1_0 hashes refer to deleted texts and must not be reused.

No legal document has been published and no registration flag has been enabled by this draft update.
 
## Release sequence
1. Restore the exact four approved legal v1_0 files and verify their recorded SHA-256 values.
2. Run read-only Preview with baseline `BOOTSTRAP`; verify empty DB/public root, migration plan, legal digests and release manifest.
3. Obtain explicit user approval, then Apply once using the matching reviewed SHA and successful Preview.
4. Verify all three registration/UI/legal gates are enabled as part of Apply and all four legal URLs return the approved bytes.
5. Complete manual desktop/mobile acceptance for registration, ordinary pending login and restricted onboarding.

Apply is never launched without a separate explicit user approval. Do not touch MySportDiary.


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
